<?php
/**
 * Block: Polls block PHP template.
 *
 * @package kosher
 */

$display_mode = function_exists( 'get_field' ) ? (string) get_field( 'display_mode' ) : 'collection';
$display_mode = $display_mode ? $display_mode : 'collection';

if ( 'single' === $display_mode ) {
	$poll_id = absint( get_field( 'selected_poll' ) );
	$poll    = $poll_id ? get_post( $poll_id ) : null;

	if ( $poll instanceof WP_Post && 'polls' === $poll->post_type ) {
		echo kosher_get_single_poll_markup( $poll_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	} elseif ( is_admin() ) {
		?>
		<div class="kosher-polls-block-placeholder">
			<?php esc_html_e( 'Choose a poll in the block settings to preview it here.', 'kosher' ); ?>
		</div>
		<?php
	}

	return;
}

$title = function_exists( 'get_field' ) ? (string) get_field( 'title' ) : '';

echo kosher_get_polls_collection_markup(
	array(
		'title' => $title ? $title : __( 'Community Polls', 'kosher' ),
		'limit' => 6,
	)
);
