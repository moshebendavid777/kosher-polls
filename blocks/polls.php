<?php
/**
 * Block: Polls block PHP template.
 *
 * @package kosher
 */

$title = function_exists( 'get_field' ) ? (string) get_field( 'title' ) : '';

echo kosher_get_polls_collection_markup(
	array(
		'title' => $title ? $title : __( 'Community Polls', 'kosher' ),
		'limit' => 6,
	)
);
