<?php
/**
 * Live preview in the poll editor: the real card, with the site's own styles.
 *
 * The editor loads an empty front-end page in an iframe, so the theme's styles and the media
 * queries apply as they do for visitors. The card is rendered on the server from unsaved values.
 *
 * @package kosher
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Address of the empty page that holds the preview.
 *
 * @return string
 */
function kosher_get_poll_preview_url() {
	return add_query_arg( 'kosher_poll_preview', '1', home_url( '/' ) );
}

/**
 * Print the empty preview page. It has the site's styles but no scripts, so no ads or tracking run.
 *
 * @return void
 */
function kosher_render_poll_preview_page() {
	if ( empty( $_GET['kosher_poll_preview'] ) || ! current_user_can( 'edit_posts' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return;
	}

	nocache_headers();
	show_admin_bar( false );
	do_action( 'wp_enqueue_scripts' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
	?>
	<!doctype html>
	<html <?php language_attributes(); ?>>
	<head>
		<meta charset="<?php bloginfo( 'charset' ); ?>">
		<meta name="viewport" content="width=device-width, initial-scale=1">
		<meta name="robots" content="noindex">
		<title><?php esc_html_e( 'Poll preview', 'kosher' ); ?></title>
		<?php
		wp_print_styles();
		wp_custom_css_cb();
		?>
		<style>
			html, body { margin: 0 !important; padding: 0 !important; min-height: 0 !important; height: auto !important; overflow: hidden !important; background: #fff; }
			#kosher-poll-preview { display: flow-root; }
			.kosher-polls { margin: 16px 0 !important; }
			/* The column width of the polls on the homepage. */
			.kosher-polls__grid--single { grid-template-columns: minmax(0, 384px) !important; }
		</style>
	</head>
	<body <?php body_class(); ?>><div id="kosher-poll-preview"></div></body>
	</html>
	<?php
	exit;
}
add_action( 'template_redirect', 'kosher_render_poll_preview_page', 0 );

/**
 * Card data for unsaved values, as a logged-in visitor who has not voted would see it.
 *
 * @param int                  $poll_id Poll ID.
 * @param array<string, mixed> $draft   Unsaved values.
 * @return array<string, mixed>
 */
function kosher_get_poll_preview_payload( $poll_id, $draft ) {
	$payload      = kosher_get_poll_public_payload( $poll_id );
	$saved        = array_column( $payload['options'], null, 'id' );
	$context_post = $draft['context_post_id'] ? get_post( $draft['context_post_id'] ) : null;
	$has_context  = $context_post instanceof WP_Post && 'custom' !== $draft['context_type'] && $context_post->post_type === $draft['context_type'];
	$state        = 'active';
	$options      = array();
	$total        = 0;

	if ( $draft['is_closed'] ) {
		$state = 'closed';
	} elseif ( $draft['start'] && strtotime( $draft['start'] ) > current_time( 'timestamp' ) ) {
		$state = 'scheduled';
	}

	foreach ( $draft['options'] as $option ) {
		$total += isset( $saved[ $option['id'] ] ) ? $saved[ $option['id'] ]['count'] : 0;
	}

	foreach ( $draft['options'] as $option ) {
		$count   = isset( $saved[ $option['id'] ] ) ? $saved[ $option['id'] ]['count'] : 0;
		$percent = $count ? max( 1, (int) round( ( $count / $total ) * 100 ) ) : 0;

		$options[] = array_merge(
			$option,
			array(
				'count'       => $count,
				'countLabel'  => sprintf( _n( '%s vote', '%s votes', $count, 'kosher' ), number_format_i18n( $count ) ),
				'percent'     => $percent,
				'isUserVote'  => false,
				'avatarStack' => isset( $saved[ $option['id'] ] ) ? $saved[ $option['id'] ]['avatarStack'] : array(),
			)
		);
	}

	return array_merge(
		$payload,
		array(
			'title'             => '' !== $draft['title'] ? apply_filters( 'the_title', $draft['title'], $poll_id ) : __( 'Your question appears here', 'kosher' ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
			'description'       => $draft['description'],
			'hideMetaLeft'      => $draft['hide_meta_left'],
			'hideResultsOnLoad' => $draft['hide_results_on_load'] && 'closed' !== $state,
			'totalVotes'        => $total,
			'canVote'           => 'active' === $state,
			'userVote'          => '',
			'hasVoted'          => false,
			'state'             => $state,
			'stateLabel'        => kosher_get_poll_state_label( $state ),
			'startLabel'        => $draft['start'] ? mysql2date( 'M j, Y g:i a', $draft['start'] ) : '',
			'contextPost'       => $has_context ? array(
				'id'    => $context_post->ID,
				'title' => get_the_title( $context_post ),
				'link'  => get_permalink( $context_post ),
			) : null,
			'options'           => $options,
		)
	);
}

/**
 * Say what happens to votes when answers that have them are reworded or removed.
 *
 * @param int                               $poll_id Poll ID.
 * @param array<int, array<string, string>> $options Unsaved options.
 * @return string[]
 */
function kosher_get_poll_vote_notes( $poll_id, $options ) {
	$counts = kosher_get_poll_results_bundle( $poll_id, false )['counts'];
	$labels = array_column( $options, 'label', 'id' );
	$notes  = array();

	foreach ( kosher_get_poll_settings( $poll_id )['options'] as $option ) {
		$count = isset( $counts[ $option['id'] ] ) ? (int) $counts[ $option['id'] ] : 0;
		$votes = sprintf( _n( '%s vote', '%s votes', $count, 'kosher' ), number_format_i18n( $count ) );
		$label = wp_specialchars_decode( $option['label'] );

		if ( ! $count ) {
			continue;
		}

		if ( ! isset( $labels[ $option['id'] ] ) ) {
			/* translators: 1: answer, 2: number of votes. */
			$notes[] = sprintf( __( 'Removing “%1$s” drops its %2$s from the results.', 'kosher' ), $label, $votes );
		} elseif ( $labels[ $option['id'] ] !== $option['label'] ) {
			/* translators: 1: old answer, 2: number of votes, 3: new answer. */
			$notes[] = sprintf( __( '“%1$s” has %2$s. They will count for “%3$s”.', 'kosher' ), $label, $votes, wp_specialchars_decode( $labels[ $option['id'] ] ) );
		}
	}

	return $notes;
}

/**
 * Render the preview for the values in the editor.
 *
 * @return void
 */
function kosher_ajax_preview_poll() {
	check_ajax_referer( 'kosher_poll_admin', 'nonce' );

	$poll_id = isset( $_POST['poll_id'] ) ? absint( $_POST['poll_id'] ) : 0;

	if ( 'polls' !== get_post_type( $poll_id ) || ! current_user_can( 'edit_post', $poll_id ) ) {
		wp_send_json_error( array(), 403 );
	}

	$text = static function ( $key ) {
		return isset( $_POST[ $key ] ) && is_string( $_POST[ $key ] ) ? wp_unslash( $_POST[ $key ] ) : ''; // phpcs:ignore WordPress.Security
	};

	$options = kosher_get_poll_options_from_text( $text( 'answers' ), kosher_get_poll_settings( $poll_id )['options'] );

	if ( $text( 'clear_descriptions' ) ) {
		$options = kosher_clear_poll_option_descriptions( $options );
	}

	$payload = kosher_get_poll_preview_payload(
		$poll_id,
		array(
			'title'                => trim( $text( 'title' ) ),
			'description'          => sanitize_textarea_field( $text( 'description' ) ),
			'options'              => $options,
			'start'                => kosher_normalize_poll_datetime_value( $text( 'start' ) ),
			'is_closed'            => 'closed' === $text( 'voting' ),
			'context_type'         => sanitize_key( $text( 'context_type' ) ),
			'context_post_id'      => absint( $text( 'context_post_id' ) ),
			'hide_meta_left'       => (bool) $text( 'hide_meta_left' ),
			'hide_results_on_load' => (bool) $text( 'hide_results_on_load' ),
		)
	);

	wp_send_json_success(
		array(
			'html'  => kosher_wrap_single_poll_card( kosher_render_poll_card( $payload ) ),
			'notes' => kosher_get_poll_vote_notes( $poll_id, $options ),
		)
	);
}
add_action( 'wp_ajax_kosher_preview_poll', 'kosher_ajax_preview_poll' );
