<?php
/**
 * Plugin Name: Kosher Polls
 * Description: Poll post type, voting, analytics, admin builder, shortcode, and Gutenberg block for Kosher.com.
 * Version: 1.1.0
 * Author: Kosher.com
 * Text Domain: kosher
 *
 * @package kosher-polls
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'KOSHER_POLLS_PLUGIN_FILE', __FILE__ );
define( 'KOSHER_POLLS_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'KOSHER_POLLS_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

/**
 * Register the Polls custom post type.
 *
 * @return void
 */
function kosher_polls_register_post_type() {
	register_post_type(
		'polls',
		array(
			'labels'        => array(
				'name'          => __( 'Polls', 'kosher' ),
				'singular_name' => __( 'Poll', 'kosher' ),
				'add_new'       => __( 'Add Poll', 'kosher' ),
				'add_new_item'  => __( 'Add Poll', 'kosher' ),
				'edit_item'     => __( 'Edit Poll', 'kosher' ),
				'new_item'      => __( 'New Poll', 'kosher' ),
				'view_item'     => __( 'View Poll', 'kosher' ),
				'search_items'  => __( 'Search Polls', 'kosher' ),
				'not_found'     => __( 'No polls found.', 'kosher' ),
			),
			'public'        => true,
			'supports'      => array( 'title' ),
			'menu_icon'     => 'dashicons-chart-bar',
			'menu_position' => 20,
			'show_in_rest'  => true,
		)
	);
}
add_action( 'init', 'kosher_polls_register_post_type' );

/**
 * Create the poll vote table.
 *
 * @return void
 */
function kosher_create_poll_votes_table() {
	global $wpdb;

	$table_name      = $wpdb->prefix . 'poll_votes';
	$charset_collate = $wpdb->get_charset_collate();

	require_once ABSPATH . 'wp-admin/includes/upgrade.php';

	$sql = "CREATE TABLE $table_name (
		id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
		poll_id BIGINT(20) UNSIGNED NOT NULL,
		user_id BIGINT(20) UNSIGNED NOT NULL,
		option_value VARCHAR(255) NOT NULL,
		created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
		PRIMARY KEY (id),
		KEY poll_id (poll_id),
		KEY user_id (user_id),
		KEY option_value (option_value),
		KEY poll_option (poll_id, option_value),
		KEY poll_user (poll_id, user_id)
	) $charset_collate;";

	dbDelta( $sql );
}

/**
 * Ensure the poll table exists.
 *
 * @return void
 */
function kosher_polls_maybe_create_vote_table() {
	if ( get_option( 'kosher_poll_table_created' ) ) {
		return;
	}

	kosher_create_poll_votes_table();
	update_option( 'kosher_poll_table_created', true );
}
add_action( 'init', 'kosher_polls_maybe_create_vote_table' );
register_activation_hook( __FILE__, 'kosher_create_poll_votes_table' );

/**
 * Migrate legacy usermeta votes to the poll vote table.
 *
 * @return void
 */
function kosher_migrate_poll_votes_once() {
	global $wpdb;

	if ( get_option( 'kosher_poll_votes_migrated' ) ) {
		return;
	}

	$table = $wpdb->prefix . 'poll_votes';

	$meta_keys = $wpdb->get_col(
		"SELECT DISTINCT meta_key
		FROM {$wpdb->usermeta}
		WHERE meta_key LIKE 'poll_vote_%'"
	);

	if ( empty( $meta_keys ) ) {
		update_option( 'kosher_poll_votes_migrated', true );
		return;
	}

	foreach ( $meta_keys as $meta_key ) {
		$poll_id = (int) str_replace( 'poll_vote_', '', $meta_key );
		$votes   = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT user_id, meta_value
				FROM {$wpdb->usermeta}
				WHERE meta_key = %s",
				$meta_key
			)
		);

		foreach ( $votes as $vote ) {
			$user_id      = (int) $vote->user_id;
			$option_value = sanitize_title( $vote->meta_value );
			$exists       = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT id FROM $table
					WHERE poll_id = %d AND user_id = %d
					LIMIT 1",
					$poll_id,
					$user_id
				)
			);

			if ( $exists ) {
				continue;
			}

			$wpdb->insert(
				$table,
				array(
					'poll_id'      => $poll_id,
					'user_id'      => $user_id,
					'option_value' => $option_value,
					'created_at'   => current_time( 'mysql' ),
				),
				array( '%d', '%d', '%s', '%s' )
			);
		}
	}

	update_option( 'kosher_poll_votes_migrated', true );
}
add_action( 'init', 'kosher_migrate_poll_votes_once' );

require_once KOSHER_POLLS_PLUGIN_DIR . 'includes/core.php';
require_once KOSHER_POLLS_PLUGIN_DIR . 'includes/analytics.php';
require_once KOSHER_POLLS_PLUGIN_DIR . 'includes/admin.php';
require_once KOSHER_POLLS_PLUGIN_DIR . 'includes/preview.php';

/**
 * Backward-compatible helper for legacy templates.
 *
 * @param int $user_id User ID.
 * @param int $poll_id Poll ID.
 * @return string
 */
function get_user_poll_vote( $user_id, $poll_id ) {
	return function_exists( 'kosher_get_poll_user_vote' )
		? kosher_get_poll_user_vote( $user_id, $poll_id )
		: get_user_meta( $user_id, 'poll_vote_' . $poll_id, true );
}

/**
 * Backward-compatible helper for legacy templates.
 *
 * @param int    $user_id         User ID.
 * @param int    $poll_id         Poll ID.
 * @param string $selected_option Selected option.
 * @return bool
 */
function save_user_poll_vote( $user_id, $poll_id, $selected_option ) {
	if ( function_exists( 'kosher_save_poll_vote' ) ) {
		return kosher_save_poll_vote( $user_id, $poll_id, $selected_option );
	}

	update_user_meta( $user_id, 'poll_vote_' . $poll_id, $selected_option );

	return true;
}

/**
 * Backward-compatible render helper.
 *
 * @param int $poll_id Poll ID.
 * @return void
 */
function render_poll( $poll_id ) {
	if ( function_exists( 'kosher_get_single_poll_markup' ) ) {
		echo kosher_get_single_poll_markup( $poll_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}
}

/**
 * Backward-compatible results helper.
 *
 * @param int        $poll_id Poll ID.
 * @param array|null $options Poll options.
 * @return array<string, mixed>
 */
function get_poll_results_data( $poll_id, $options = null ) {
	if ( function_exists( 'kosher_get_poll_results_bundle' ) ) {
		$results     = kosher_get_poll_results_bundle( $poll_id );
		$last_voters = array();

		foreach ( $results['voters'] as $option_id => $voters ) {
			$last_voters[ $option_id ] = array_map(
				static function ( $voter ) {
					return (int) $voter['id'];
				},
				array_slice( $voters, 0, 2 )
			);
		}

		return array(
			'counts'      => $results['counts'],
			'total'       => $results['total'],
			'last_voters' => $last_voters,
		);
	}

	return array(
		'counts'      => array(),
		'total'       => 0,
		'last_voters' => array(),
	);
}

/**
 * Backward-compatible results HTML helper.
 *
 * @param int        $poll_id Poll ID.
 * @param array|null $options Poll options.
 * @return string
 */
function get_poll_results_html( $poll_id, $options = null ) {
	return function_exists( 'kosher_get_single_poll_markup' ) ? kosher_get_single_poll_markup( $poll_id ) : '';
}

/**
 * Register the Polls ACF block from the plugin.
 *
 * @return void
 */
function kosher_polls_register_block() {
	if ( ! function_exists( 'acf_register_block' ) ) {
		return;
	}

	acf_register_block(
		array(
			'name'            => 'polls',
			'title'           => __( 'Block: Polls', 'kosher' ),
			'description'     => __( 'Render active community polls.', 'kosher' ),
			'category'        => 'kosher-blocks',
			'keywords'        => array( 'polls', 'panel' ),
			'render_template' => KOSHER_POLLS_PLUGIN_DIR . 'blocks/polls.php',
			'mode'            => 'preview',
			'supports'        => array(
				'mode' => true,
			),
			'nowrap'          => true,
			'icon'            => array(
				'background' => '#7a137a',
				'foreground' => '#ffffff',
				'src'        => '<svg viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"><path d="M5 18V9m7 9V6m7 12v-4" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/><circle cx="5" cy="7" r="2" fill="currentColor"/><circle cx="12" cy="4" r="2" fill="currentColor"/><circle cx="19" cy="12" r="2" fill="currentColor"/></svg>',
			),
		)
	);
}
add_action( 'acf/init', 'kosher_polls_register_block' );

/**
 * Register the Polls ACF block fields from the plugin.
 *
 * @return void
 */
function kosher_polls_register_block_fields() {
	if ( ! function_exists( 'acf_add_local_field_group' ) ) {
		return;
	}

	acf_add_local_field_group(
		array(
			'key'                   => 'group_681cb27acb430',
			'title'                 => __( 'Block: Polls', 'kosher' ),
			'fields'                => array(
				array(
					'key'           => 'field_kosher_polls_display_mode',
					'label'         => __( 'Display', 'kosher' ),
					'name'          => 'display_mode',
					'type'          => 'radio',
					'instructions'  => __( 'Show the live poll collection or choose one specific poll.', 'kosher' ),
					'choices'       => array(
						'collection' => __( 'All live polls', 'kosher' ),
						'single'     => __( 'A specific poll', 'kosher' ),
					),
					'default_value' => 'collection',
					'layout'        => 'horizontal',
					'return_format' => 'value',
				),
				array(
					'key'               => 'field_kosher_polls_selected_poll',
					'label'             => __( 'Choose Poll', 'kosher' ),
					'name'              => 'selected_poll',
					'type'              => 'post_object',
					'instructions'      => __( 'Search by poll question and select the poll to embed.', 'kosher' ),
					'required'          => 1,
					'conditional_logic' => array(
						array(
							array(
								'field'    => 'field_kosher_polls_display_mode',
								'operator' => '==',
								'value'    => 'single',
							),
						),
					),
					'post_type'         => array( 'polls' ),
					'allow_null'        => 0,
					'multiple'          => 0,
					'return_format'     => 'id',
					'ui'                => 1,
				),
				array(
					'key'               => 'field_681cb27bb1264',
					'label'             => __( 'Title', 'kosher' ),
					'name'              => 'title',
					'type'              => 'text',
					'instructions'      => '',
					'required'          => 0,
					'conditional_logic' => array(
						array(
							array(
								'field'    => 'field_kosher_polls_display_mode',
								'operator' => '==',
								'value'    => 'collection',
							),
						),
					),
					'wrapper'           => array(
						'width' => '',
						'class' => '',
						'id'    => '',
					),
					'default_value'     => '',
					'maxlength'         => '',
					'placeholder'       => '',
					'prepend'           => '',
					'append'            => '',
				),
			),
			'location'              => array(
				array(
					array(
						'param'    => 'block',
						'operator' => '==',
						'value'    => 'acf/polls',
					),
				),
			),
			'menu_order'            => 0,
			'position'              => 'normal',
			'style'                 => 'default',
			'label_placement'       => 'top',
			'instruction_placement' => 'label',
			'hide_on_screen'        => '',
			'active'                => true,
			'description'           => '',
			'show_in_rest'          => 0,
		)
	);
}
add_action( 'acf/init', 'kosher_polls_register_block_fields' );
