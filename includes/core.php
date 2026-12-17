<?php
/**
 * Poll frontend helpers, data access, and shared rendering.
 *
 * @package kosher
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Return poll meta keys.
 *
 * @return array<string, string>
 */
function kosher_get_poll_meta_keys() {
	return array(
		'description'          => '_kosher_poll_description',
		'start'                => '_kosher_poll_start',
		'end'                  => '_kosher_poll_end',
		'options'              => '_kosher_poll_options',
		'context_type'         => '_kosher_poll_context_type',
		'context_post_id'      => '_kosher_poll_context_post_id',
		'hide_meta_left'       => '_kosher_poll_hide_meta_left',
		'hide_results_on_load' => '_kosher_poll_hide_results_on_load',
	);
}

/**
 * Return supported related content types for polls.
 *
 * @return array<string, string>
 */
function kosher_get_poll_context_types() {
	return array(
		'custom'   => __( 'Custom Question', 'kosher' ),
		'recipes'  => __( 'Recipe', 'kosher' ),
		'episodes' => __( 'Episode', 'kosher' ),
		'articles' => __( 'Article', 'kosher' ),
	);
}

/**
 * Return the polls vote table name.
 *
 * @return string
 */
function kosher_get_poll_vote_table_name() {
	global $wpdb;

	return $wpdb->prefix . 'poll_votes';
}

/**
 * Build a stable option identifier.
 *
 * @param string $label Option label.
 * @param int    $index Array index.
 * @return string
 */
function kosher_get_poll_option_identifier( $label, $index ) {
	$slug = sanitize_title( (string) $label );

	if ( '' === $slug ) {
		$slug = 'option-' . ( $index + 1 );
	}

	return $slug . '-' . ( $index + 1 );
}

/**
 * Resolve a stored vote value back to the current option ID.
 *
 * This keeps older votes readable even when legacy data only stored a label
 * slug or when an option was originally saved without the stable suffix.
 *
 * @param string                     $value   Stored vote value.
 * @param array<int, array<string,string>> $options Poll options.
 * @return string
 */
function kosher_resolve_poll_option_id( $value, $options ) {
	$value = sanitize_title( (string) $value );

	if ( '' === $value || empty( $options ) ) {
		return '';
	}

	foreach ( $options as $option ) {
		$option_id    = isset( $option['id'] ) ? sanitize_title( (string) $option['id'] ) : '';
		$label_slug   = isset( $option['label'] ) ? sanitize_title( (string) $option['label'] ) : '';

		if ( '' === $option_id ) {
			continue;
		}

		if ( $value === $option_id || ( $label_slug && $value === $label_slug ) ) {
			return $option_id;
		}

		if ( $label_slug && 0 === strpos( $option_id, $label_slug . '-' ) && ( 0 === strpos( $value, $label_slug . '-' ) || $value === $label_slug ) ) {
			return $option_id;
		}

		if ( 0 === strpos( $option_id, $value . '-' ) ) {
			return $option_id;
		}
	}

	return '';
}

/**
 * Normalize datetime values into MySQL format.
 *
 * @param mixed $value Raw value.
 * @return string
 */
function kosher_normalize_poll_datetime_value( $value ) {
	$value = is_scalar( $value ) ? trim( (string) $value ) : '';

	if ( '' === $value ) {
		return '';
	}

	if ( preg_match( '/^\d{12}$/', $value ) ) {
		$datetime = DateTime::createFromFormat( 'YmdHi', $value, wp_timezone() );
	} else {
		$value    = str_replace( 'T', ' ', $value );
		$datetime = date_create( $value, wp_timezone() );
	}

	if ( ! $datetime instanceof DateTime ) {
		return '';
	}

	return $datetime->format( 'Y-m-d H:i:s' );
}

/**
 * Format a stored datetime for datetime-local inputs.
 *
 * @param string $value Stored datetime.
 * @return string
 */
function kosher_get_poll_datetime_input_value( $value ) {
	$normalized = kosher_normalize_poll_datetime_value( $value );

	if ( '' === $normalized ) {
		return '';
	}

	$timestamp = strtotime( $normalized );

	return $timestamp ? wp_date( 'Y-m-d\TH:i', $timestamp, wp_timezone() ) : '';
}

/**
 * Sanitize poll options.
 *
 * @param mixed $raw_options Raw option rows.
 * @return array<int, array<string, string>>
 */
function kosher_sanitize_poll_options( $raw_options ) {
	if ( is_string( $raw_options ) ) {
		$decoded = json_decode( wp_unslash( $raw_options ), true );
		$raw_options = is_array( $decoded ) ? $decoded : array();
	}

	if ( ! is_array( $raw_options ) ) {
		return array();
	}

	$options = array();

	foreach ( array_values( $raw_options ) as $index => $option ) {
		if ( is_scalar( $option ) ) {
			$option = array(
				'label' => (string) $option,
			);
		}

		if ( ! is_array( $option ) ) {
			continue;
		}

		$label       = isset( $option['label'] ) ? sanitize_text_field( $option['label'] ) : '';
		$description = isset( $option['description'] ) ? sanitize_textarea_field( $option['description'] ) : '';
		$id          = isset( $option['id'] ) ? sanitize_title( $option['id'] ) : '';

		if ( '' === $label ) {
			continue;
		}

		if ( '' === $id ) {
			$id = kosher_get_poll_option_identifier( $label, $index );
		}

		$options[] = array(
			'id'          => $id,
			'label'       => $label,
			'description' => $description,
		);
	}

	return array_values( $options );
}

/**
 * Turn the answers text box into poll options: one answer per nonempty line.
 *
 * Votes are stored by option ID, so an answer that was already saved keeps its ID when its line
 * is moved or reworded. A line is matched to a saved answer by the same text, then by similar
 * text, then, in a list of the same length, by the same position. Any other line becomes a new answer.
 *
 * @param string                            $text    Text box value, unslashed.
 * @param array<int, array<string, string>> $current Options saved now.
 * @return array<int, array<string, string>>
 */
function kosher_get_poll_options_from_text( $text, $current = array() ) {
	$labels = array();

	foreach ( preg_split( '/\r\n|\r|\n/', (string) $text ) as $line ) {
		// Lines copied from documents can look blank but hold invisible spaces.
		$line = preg_replace( '/^[\s\x{00A0}\x{200B}\x{FEFF}]+|[\s\x{00A0}\x{200B}\x{FEFF}]+$/u', '', wp_check_invalid_utf8( $line ) );
		$line = sanitize_text_field( (string) $line );

		if ( '' !== $line ) {
			$labels[] = $line;
		}
	}

	$current = array_values( $current );
	$matches = array();
	$find    = static function ( $index, $is_match ) use ( &$matches, $current ) {
		foreach ( $current as $key => $option ) {
			if ( ! isset( $matches[ $index ] ) && ! in_array( $key, $matches, true ) && $is_match( $key, $option ) ) {
				$matches[ $index ] = $key;
			}
		}
	};

	foreach ( $labels as $index => $label ) {
		$find(
			$index,
			static function ( $key, $option ) use ( $label ) {
				return $option['label'] === $label;
			}
		);
	}

	foreach ( $labels as $index => $label ) {
		$find(
			$index,
			static function ( $key, $option ) use ( $label ) {
				similar_text( strtolower( $option['label'] ), strtolower( $label ), $percent );

				return $percent >= 70;
			}
		);
	}

	foreach ( $labels as $index => $label ) {
		$find(
			$index,
			static function ( $key ) use ( $index, $labels, $current ) {
				return $key === $index && count( $labels ) === count( $current );
			}
		);
	}

	$options = array();

	foreach ( $labels as $index => $label ) {
		$saved     = isset( $matches[ $index ] ) ? $current[ $matches[ $index ] ] : array();
		$options[] = array(
			// No hyphen: kosher_resolve_poll_option_id() reads the part before one as a label.
			'id'          => isset( $saved['id'] ) ? $saved['id'] : 'a' . strtolower( wp_generate_password( 12, false ) ),
			'label'       => $label,
			'description' => isset( $saved['description'] ) ? $saved['description'] : '',
		);
	}

	return $options;
}

/**
 * Return poll options as text for the answers text box.
 *
 * @param array<int, array<string, string>> $options Poll options.
 * @return string
 */
function kosher_get_poll_options_text( $options ) {
	return implode( "\n", array_map( 'wp_specialchars_decode', wp_list_pluck( $options, 'label' ) ) );
}

/**
 * Return poll settings, with a fallback to legacy ACF values.
 *
 * @param int $poll_id Poll post ID.
 * @return array<string, mixed>
 */
function kosher_get_poll_settings( $poll_id ) {
	$keys = kosher_get_poll_meta_keys();

	$options = get_post_meta( $poll_id, $keys['options'], true );
	$options = kosher_sanitize_poll_options( $options );

	if ( empty( $options ) && function_exists( 'get_field' ) ) {
		$legacy_options = get_field( 'options', $poll_id );

		if ( is_array( $legacy_options ) ) {
			$options = kosher_sanitize_poll_options(
				array_map(
					static function ( $option ) {
						return array(
							'label' => isset( $option['option'] ) ? $option['option'] : '',
						);
					},
					$legacy_options
				)
			);
		}
	}

	$start = get_post_meta( $poll_id, $keys['start'], true );
	$end   = get_post_meta( $poll_id, $keys['end'], true );

	if ( '' === $start && function_exists( 'get_field' ) ) {
		$start = get_field( 'start', $poll_id );
	}

	if ( '' === $end && function_exists( 'get_field' ) ) {
		$end = get_field( 'end', $poll_id );
	}

	$context_type    = sanitize_key( (string) get_post_meta( $poll_id, $keys['context_type'], true ) );
	$context_post_id = absint( get_post_meta( $poll_id, $keys['context_post_id'], true ) );

	if ( ! isset( kosher_get_poll_context_types()[ $context_type ] ) ) {
		$context_type = 'custom';
	}

	return array(
		'description'          => sanitize_textarea_field( (string) get_post_meta( $poll_id, $keys['description'], true ) ),
		'start'                => kosher_normalize_poll_datetime_value( $start ),
		'end'                  => kosher_normalize_poll_datetime_value( $end ),
		'options'              => $options,
		'context_type'         => $context_type,
		'context_post_id'      => $context_post_id,
		'hide_meta_left'       => in_array( (string) get_post_meta( $poll_id, $keys['hide_meta_left'], true ), array( '1', 'true', 'yes', 'on' ), true ),
		'hide_results_on_load' => ! metadata_exists( 'post', $poll_id, $keys['hide_results_on_load'] ) || in_array( (string) get_post_meta( $poll_id, $keys['hide_results_on_load'], true ), array( '1', 'true', 'yes', 'on' ), true ),
	);
}

/**
 * Migrate legacy poll ACF fields into native post meta once.
 *
 * @return void
 */
function kosher_migrate_poll_meta_once() {
	if ( get_option( 'kosher_poll_meta_migrated' ) || ! function_exists( 'get_field' ) ) {
		return;
	}

	$keys     = kosher_get_poll_meta_keys();
	$poll_ids = get_posts(
		array(
			'post_type'      => 'polls',
			'post_status'    => array( 'publish', 'draft', 'pending', 'future', 'private' ),
			'posts_per_page' => -1,
			'fields'         => 'ids',
		)
	);

	foreach ( $poll_ids as $poll_id ) {
		$poll_id = absint( $poll_id );

		if ( ! $poll_id ) {
			continue;
		}

		$current_options = kosher_sanitize_poll_options( get_post_meta( $poll_id, $keys['options'], true ) );

		if ( empty( $current_options ) ) {
			$legacy_options = get_field( 'options', $poll_id );

			if ( is_array( $legacy_options ) ) {
				update_post_meta(
					$poll_id,
					$keys['options'],
					kosher_sanitize_poll_options(
						array_map(
							static function ( $option ) {
								return array(
									'label' => isset( $option['option'] ) ? $option['option'] : '',
								);
							},
							$legacy_options
						)
					)
				);
			}
		}

		if ( '' === (string) get_post_meta( $poll_id, $keys['start'], true ) ) {
			update_post_meta( $poll_id, $keys['start'], kosher_normalize_poll_datetime_value( get_field( 'start', $poll_id ) ) );
		}

		if ( '' === (string) get_post_meta( $poll_id, $keys['end'], true ) ) {
			update_post_meta( $poll_id, $keys['end'], kosher_normalize_poll_datetime_value( get_field( 'end', $poll_id ) ) );
		}
	}

	update_option( 'kosher_poll_meta_migrated', '1' );
}
add_action( 'init', 'kosher_migrate_poll_meta_once', 25 );

/**
 * Return the related post for a poll when configured.
 *
 * @param int $poll_id Poll post ID.
 * @return WP_Post|null
 */
function kosher_get_poll_context_post( $poll_id ) {
	$settings = kosher_get_poll_settings( $poll_id );

	if ( 'custom' === $settings['context_type'] || empty( $settings['context_post_id'] ) ) {
		return null;
	}

	$post = get_post( (int) $settings['context_post_id'] );

	if ( ! $post instanceof WP_Post || $post->post_type !== $settings['context_type'] ) {
		return null;
	}

	return $post;
}

/**
 * Whether an editor closed this poll. Votes and results stay.
 *
 * @param int $poll_id Poll post ID.
 * @return bool
 */
function kosher_is_poll_closed_by_hand( $poll_id ) {
	return '' !== (string) get_post_meta( $poll_id, '_kosher_poll_closed_at', true );
}

/**
 * Close a poll for voting. It stays published, so pages that contain it show the final results.
 *
 * @param int $poll_id Poll post ID.
 * @return void
 */
function kosher_close_poll( $poll_id ) {
	if ( ! kosher_is_poll_closed_by_hand( $poll_id ) ) {
		update_post_meta( $poll_id, '_kosher_poll_closed_at', current_time( 'mysql' ) );
		kosher_refresh_pages_with_poll( $poll_id );
	}
}

/**
 * Open a closed poll again. An end date that has passed is removed, or the poll would stay closed.
 *
 * @param int $poll_id Poll post ID.
 * @return void
 */
function kosher_reopen_poll( $poll_id ) {
	$keys = kosher_get_poll_meta_keys();
	$end  = (string) get_post_meta( $poll_id, $keys['end'], true );

	delete_post_meta( $poll_id, '_kosher_poll_closed_at' );

	if ( '' !== $end && strtotime( $end ) < current_time( 'timestamp' ) ) {
		update_post_meta( $poll_id, $keys['end'], '' );
	}

	kosher_refresh_pages_with_poll( $poll_id );
}

/**
 * Let caches know that the poll changed.
 *
 * @param int $poll_id Poll post ID.
 * @return void
 */
function kosher_refresh_pages_with_poll( $poll_id ) {
	clean_post_cache( $poll_id );

	$front_page = (int) get_option( 'page_on_front' );

	if ( $front_page ) {
		clean_post_cache( $front_page );
	}

	/**
	 * Fires when voting on a poll was closed or opened.
	 *
	 * @param int $poll_id Poll post ID.
	 */
	do_action( 'kosher_poll_voting_changed', $poll_id );
}

/**
 * Return the current poll state.
 *
 * @param int $poll_id Poll post ID.
 * @return string
 */
function kosher_get_poll_state( $poll_id ) {
	$settings = kosher_get_poll_settings( $poll_id );
	$post     = get_post( $poll_id );

	if ( ! $post instanceof WP_Post || 'publish' !== $post->post_status ) {
		return 'draft';
	}

	if ( kosher_is_poll_closed_by_hand( $poll_id ) ) {
		return 'closed';
	}

	$now = current_time( 'timestamp' );

	if ( ! empty( $settings['start'] ) && strtotime( $settings['start'] ) > $now ) {
		return 'scheduled';
	}

	if ( ! empty( $settings['end'] ) && strtotime( $settings['end'] ) < $now ) {
		return 'closed';
	}

	return 'active';
}

/**
 * Return a user-facing poll state label.
 *
 * @param string $state Poll state.
 * @return string
 */
function kosher_get_poll_state_label( $state ) {
	switch ( $state ) {
		case 'scheduled':
			return __( 'Scheduled', 'kosher' );
		case 'closed':
			return __( 'Closed', 'kosher' );
		case 'draft':
			return __( 'Draft', 'kosher' );
		default:
			return __( 'Live now', 'kosher' );
	}
}

/**
 * Return the saved vote for a user and poll from the table.
 *
 * @param int $user_id User ID.
 * @param int $poll_id Poll ID.
 * @return string
 */
function kosher_get_poll_user_vote( $user_id, $poll_id ) {
	global $wpdb;

	$user_id = absint( $user_id );
	$poll_id = absint( $poll_id );
	$options = kosher_get_poll_settings( $poll_id )['options'];

	if ( ! $user_id || ! $poll_id ) {
		return '';
	}

	$vote = $wpdb->get_var(
		$wpdb->prepare(
			'SELECT option_value FROM ' . kosher_get_poll_vote_table_name() . ' WHERE poll_id = %d AND user_id = %d ORDER BY id DESC LIMIT 1',
			$poll_id,
			$user_id
		)
	);

	if ( is_string( $vote ) && '' !== $vote ) {
		$resolved_vote = kosher_resolve_poll_option_id( $vote, $options );

		if ( '' !== $resolved_vote ) {
			return $resolved_vote;
		}
	}

	$legacy_vote = get_user_meta( $user_id, 'poll_vote_' . $poll_id, true );
	return is_string( $legacy_vote ) ? kosher_resolve_poll_option_id( $legacy_vote, $options ) : '';
}

/**
 * Return legacy usermeta poll votes when the SQL vote table has no results.
 *
 * @param int  $poll_id        Poll ID.
 * @param bool $include_voters Whether voter rows are needed.
 * @return array<int, array<string, mixed>>
 */
function kosher_get_poll_legacy_vote_rows( $poll_id, $include_voters = true ) {
	global $wpdb;

	$poll_id = absint( $poll_id );

	if ( ! $poll_id ) {
		return array();
	}

	$query = 'SELECT um.user_id, um.meta_value AS option_value';

	if ( $include_voters ) {
		$query .= ', users.display_name, users.user_email';
	}

	$query .= " FROM {$wpdb->usermeta} um";

	if ( $include_voters ) {
		$query .= " LEFT JOIN {$wpdb->users} users ON users.ID = um.user_id";
	}

	$query .= ' WHERE um.meta_key = %s ORDER BY um.umeta_id DESC';

	return $wpdb->get_results(
		$wpdb->prepare( $query, 'poll_vote_' . $poll_id ),
		ARRAY_A
	);
}

/**
 * Save a poll vote.
 *
 * @param int    $user_id      User ID.
 * @param int    $poll_id      Poll ID.
 * @param string $option_value Option ID.
 * @return bool
 */
function kosher_save_poll_vote( $user_id, $poll_id, $option_value ) {
	global $wpdb;

	$user_id      = absint( $user_id );
	$poll_id      = absint( $poll_id );
	$option_value = sanitize_title( $option_value );

	if ( ! $user_id || ! $poll_id || '' === $option_value ) {
		return false;
	}

	$wpdb->delete(
		kosher_get_poll_vote_table_name(),
		array(
			'poll_id' => $poll_id,
			'user_id' => $user_id,
		),
		array( '%d', '%d' )
	);

	$inserted = $wpdb->insert(
		kosher_get_poll_vote_table_name(),
		array(
			'poll_id'      => $poll_id,
			'user_id'      => $user_id,
			'option_value' => $option_value,
			'created_at'   => current_time( 'mysql' ),
		),
		array( '%d', '%d', '%s', '%s' )
	);

	if ( false === $inserted ) {
		return false;
	}

	update_user_meta( $user_id, 'poll_vote_' . $poll_id, $option_value );

	return true;
}

/**
 * Return a poll results bundle.
 *
 * @param int  $poll_id         Poll ID.
 * @param bool $include_voters  Whether to include voter lists.
 * @return array<string, mixed>
 */
function kosher_get_poll_results_bundle( $poll_id, $include_voters = true ) {
	global $wpdb;

	$poll_id  = absint( $poll_id );
	$settings = kosher_get_poll_settings( $poll_id );
	$options  = $settings['options'];
	$counts   = array();
	$voters   = array();

	foreach ( $options as $option ) {
		$counts[ $option['id'] ] = 0;
		$voters[ $option['id'] ] = array();
	}

	if ( empty( $options ) ) {
		return array(
			'counts' => $counts,
			'total'  => 0,
			'voters' => $voters,
		);
	}

	$query = 'SELECT votes.option_value, votes.user_id, votes.created_at';

	if ( $include_voters ) {
		$query .= ', users.display_name, users.user_email';
	}

	$query .= ' FROM ' . kosher_get_poll_vote_table_name() . ' votes';

	if ( $include_voters ) {
		$query .= " LEFT JOIN {$wpdb->users} users ON users.ID = votes.user_id";
	}

	$query .= ' WHERE votes.poll_id = %d ORDER BY votes.created_at DESC';

	$rows  = $wpdb->get_results( $wpdb->prepare( $query, $poll_id ), ARRAY_A );
	$total = 0;

	if ( empty( $rows ) ) {
		$rows = kosher_get_poll_legacy_vote_rows( $poll_id, $include_voters );
	}

	if ( $include_voters && $rows ) {
		$voter_user_ids = array_values(
			array_unique(
				array_filter( array_map( 'absint', wp_list_pluck( $rows, 'user_id' ) ) )
			)
		);

		if ( $voter_user_ids ) {
			cache_users( $voter_user_ids );
		}
	}

	foreach ( $rows as $row ) {
		$option_id = kosher_resolve_poll_option_id( (string) $row['option_value'], $options );

		if ( '' === $option_id || ! array_key_exists( $option_id, $counts ) ) {
			continue;
		}

		$counts[ $option_id ]++;
		$total++;

		if ( ! $include_voters ) {
			continue;
		}

		$user_id = absint( $row['user_id'] );

		if ( ! $user_id ) {
			continue;
		}

		$voters[ $option_id ][] = array(
			'id'        => $user_id,
			'name'      => ! empty( $row['display_name'] ) ? sanitize_text_field( $row['display_name'] ) : __( 'Unknown user', 'kosher' ),
			'email'     => ! empty( $row['user_email'] ) ? sanitize_email( $row['user_email'] ) : '',
			'avatar'    => get_avatar_url( $user_id, array( 'size' => 48 ) ),
			'voted_at'  => ! empty( $row['created_at'] ) ? mysql2date( 'M j, Y g:i a', $row['created_at'] ) : '',
			'raw_date'  => ! empty( $row['created_at'] ) ? (string) $row['created_at'] : '',
			'profile'   => function_exists( 'kosher_get_public_profile_url' ) ? kosher_get_public_profile_url( $user_id ) : '',
		);
	}

	return array(
		'counts' => $counts,
		'total'  => $total,
		'voters' => $voters,
	);
}

/**
 * Return what visitors may see of a voter: the picture and the name next to it.
 *
 * Anyone can request a poll's public data, so emails and user IDs must never be in it.
 *
 * @param array<string, mixed> $voter Voter row.
 * @return array<string, string>
 */
function kosher_get_poll_public_voter( $voter ) {
	return array(
		'name'   => isset( $voter['name'] ) ? (string) $voter['name'] : '',
		'avatar' => isset( $voter['avatar'] ) ? (string) $voter['avatar'] : '',
	);
}

/**
 * Return data used by frontend rendering and AJAX updates.
 *
 * @param int $poll_id Poll ID.
 * @return array<string, mixed>
 */
function kosher_get_poll_public_payload( $poll_id ) {
	$poll_id     = absint( $poll_id );
	$settings    = kosher_get_poll_settings( $poll_id );
	$results     = kosher_get_poll_results_bundle( $poll_id );
	$state       = kosher_get_poll_state( $poll_id );
	$user_id     = get_current_user_id();
	$can_vote    = is_user_logged_in() && 'active' === $state && ! empty( $settings['options'] );
	$cannot_vote_reason = '';
	$user_vote   = $user_id ? kosher_get_poll_user_vote( $user_id, $poll_id ) : '';
	$context_post = kosher_get_poll_context_post( $poll_id );
	$options     = array();

	if ( ! $can_vote ) {
		if ( ! is_user_logged_in() ) {
			$cannot_vote_reason = 'not_logged_in';
		} elseif ( 'active' !== $state ) {
			$cannot_vote_reason = 'poll_' . $state;
		} elseif ( empty( $settings['options'] ) ) {
			$cannot_vote_reason = 'missing_options';
		}
	}

	foreach ( $settings['options'] as $option ) {
		$count         = isset( $results['counts'][ $option['id'] ] ) ? (int) $results['counts'][ $option['id'] ] : 0;
		$exact_percent = ! empty( $results['total'] ) ? ( $count / $results['total'] ) * 100 : 0;
		$percent       = 0 === $count ? 0 : ( $exact_percent < 1 ? 1 : (int) round( $exact_percent ) );
		$voters        = isset( $results['voters'][ $option['id'] ] ) ? $results['voters'][ $option['id'] ] : array();

		$options[] = array(
			'id'          => $option['id'],
			'label'       => $option['label'],
			'description' => $option['description'],
			'count'       => $count,
			'countLabel'  => sprintf( _n( '%s vote', '%s votes', $count, 'kosher' ), number_format_i18n( $count ) ),
			'percent'     => $percent,
			'isUserVote'  => $user_vote === $option['id'],
			'avatarStack' => array_map( 'kosher_get_poll_public_voter', array_slice( $voters, 0, 3 ) ),
		);
	}

	return array(
		'pollId'            => $poll_id,
		'title'             => get_the_title( $poll_id ),
		'description'       => $settings['description'],
		'hideMetaLeft'      => ! empty( $settings['hide_meta_left'] ),
		// The final results of a closed poll are always shown.
		'hideResultsOnLoad' => ! empty( $settings['hide_results_on_load'] ) && 'closed' !== $state,
		'totalVotes'        => (int) $results['total'],
		'canVote'           => $can_vote,
		'cannotVoteReason' => $cannot_vote_reason,
		'userVote'          => $user_vote,
		'hasVoted'          => '' !== $user_vote,
		'state'             => $state,
		'stateLabel'        => kosher_get_poll_state_label( $state ),
		'contextType'       => $settings['context_type'],
		'contextLabel'      => kosher_get_poll_context_types()[ $settings['context_type'] ],
		'contextPost'       => $context_post instanceof WP_Post ? array(
			'id'    => $context_post->ID,
			'title' => get_the_title( $context_post ),
			'link'  => get_permalink( $context_post ),
		) : null,
		'startLabel'        => ! empty( $settings['start'] ) ? mysql2date( 'M j, Y g:i a', $settings['start'] ) : '',
		'endLabel'          => ! empty( $settings['end'] ) ? mysql2date( 'M j, Y g:i a', $settings['end'] ) : '',
		'options'           => $options,
	);
}

/**
 * Render a single poll card.
 *
 * @param int $poll_id Poll ID.
 * @return string
 */
function kosher_get_poll_markup( $poll_id ) {
	kosher_enqueue_poll_assets();

	return kosher_render_poll_card( kosher_get_poll_public_payload( $poll_id ) );
}

/**
 * Render the poll card from its data. The editor preview uses this too, so both always match.
 *
 * @param array<string, mixed> $payload Data from kosher_get_poll_public_payload().
 * @return string
 */
function kosher_render_poll_card( $payload ) {
	$can_vote             = ! empty( $payload['canVote'] );
	// Back to the page the visitor is on. In a list of posts get_permalink() is some other post.
	$return_url           = wp_doing_ajax() ? (string) wp_get_referer() : home_url( add_query_arg( array() ) );
	$login_url            = wp_login_url( $return_url ? $return_url : home_url( '/' ) );
	$hide_results_on_load = ! empty( $payload['hideResultsOnLoad'] );

	ob_start();
	?>
	<article
		class="kosher-polls-plugin kosher-poll-card<?php echo $payload['hasVoted'] ? ' has-voted' : ''; ?><?php echo 'active' === $payload['state'] ? ' is-active' : ' is-inactive'; ?><?php echo $hide_results_on_load ? ' is-results-hidden' : ''; ?>"
		data-poll-id="<?php echo esc_attr( $payload['pollId'] ); ?>"
		data-user-vote="<?php echo esc_attr( $payload['userVote'] ); ?>"
		data-has-voted="<?php echo $payload['hasVoted'] ? 'true' : 'false'; ?>"
		data-can-vote="<?php echo $payload['canVote'] ? 'true' : 'false'; ?>"
		data-hide-results-on-load="<?php echo $hide_results_on_load ? 'true' : 'false'; ?>"
		data-results-visible="<?php echo $hide_results_on_load ? 'false' : 'true'; ?>"
		<?php echo is_user_logged_in() || 'active' !== $payload['state'] ? '' : 'data-login-url="' . esc_url( $login_url ) . '"'; ?>
	>
		<div class="kosher-poll-card__surface">
			<div class="kosher-poll-card__header">
				<div class="kosher-poll-card__intro">
					<h3 class="kosher-poll-card__title"><?php echo esc_html( $payload['title'] ); ?></h3>
					<?php if ( ! empty( $payload['description'] ) ) : ?>
						<p class="kosher-poll-card__description"><?php echo esc_html( $payload['description'] ); ?></p>
					<?php endif; ?>
					<p class="kosher-poll-card__notification js-kosher-poll-message">
						<?php
						if ( $payload['hasVoted'] ) {
							echo esc_html( $can_vote ? __( 'Your vote is saved. Pick another option anytime before the poll closes to update it.', 'kosher' ) : __( 'You voted!', 'kosher' ) );
						} elseif ( $can_vote ) {
							esc_html_e( 'Please select one', 'kosher' );
						} else {
							echo esc_html( $payload['stateLabel'] );
						}
						?>
					</p>
					<?php if ( ! empty( $payload['contextPost'] ) && ! $payload['hasVoted'] ) : ?>
						<a class="kosher-poll-card__context-link" href="<?php echo esc_url( $payload['contextPost']['link'] ); ?>">
							<span><?php esc_html_e( 'Linked to', 'kosher' ); ?></span>
							<strong><?php echo esc_html( $payload['contextPost']['title'] ); ?></strong>
						</a>
					<?php endif; ?>
				</div>
			</div>
			<div class="kosher-poll-card__alert js-kosher-poll-alert" role="status" aria-live="polite" hidden></div>

			<?php if ( 'closed' === $payload['state'] ) : ?>
				<div class="kosher-poll-card__empty">
					<p><?php esc_html_e( 'This poll is closed, but the final results are still visible below.', 'kosher' ); ?></p>
				</div>
			<?php elseif ( ! is_user_logged_in() ) : ?>
				<div class="kosher-poll-card__signin">
					<span class="kosher-poll-card__signin-icon" aria-hidden="true">
						<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></svg>
					</span>
					<span class="kosher-poll-card__signin-text">
						<strong><?php esc_html_e( 'Want to vote?', 'kosher' ); ?></strong>
						<span><?php esc_html_e( 'Log in to choose an answer.', 'kosher' ); ?></span>
					</span>
					<a class="kosher-poll-card__signin-button" href="<?php echo esc_url( $login_url ); ?>"><?php esc_html_e( 'Log in', 'kosher' ); ?></a>
				</div>
			<?php elseif ( 'scheduled' === $payload['state'] ) : ?>
				<div class="kosher-poll-card__empty">
					<p><?php echo esc_html( sprintf( __( 'Voting opens %s.', 'kosher' ), $payload['startLabel'] ? $payload['startLabel'] : __( 'soon', 'kosher' ) ) ); ?></p>
				</div>
			<?php endif; ?>

			<form class="kosher-poll-card__form js-kosher-poll-form" novalidate>
				<div class="kosher-poll-card__options">
					<?php foreach ( $payload['options'] as $option ) : ?>
						<label
							class="kosher-poll-option<?php echo $option['isUserVote'] ? ' is-selected' : ''; ?>"
							data-option-id="<?php echo esc_attr( $option['id'] ); ?>"
							data-is-user-vote="<?php echo $option['isUserVote'] ? 'true' : 'false'; ?>"
						>
							<input
								type="radio"
								name="poll_option_<?php echo esc_attr( $payload['pollId'] ); ?>"
								value="<?php echo esc_attr( $option['id'] ); ?>"
								<?php checked( $option['isUserVote'] ); ?>
								<?php disabled( ! $can_vote ); ?>
							/>
							<div class="kosher-poll-option__head">
								<div class="kosher-poll-option__copy">
									<div class="kosher-poll-option__label-row">
										<span class="kosher-poll-option__icon" aria-hidden="true"></span>
										<strong class="kosher-poll-option__label"><?php echo esc_html( $option['label'] ); ?></strong>
										<span class="kosher-poll-option__status js-kosher-poll-user-status" aria-label="<?php esc_attr_e( 'Your vote', 'kosher' ); ?>"<?php echo $option['isUserVote'] ? '' : ' hidden'; ?>><i class="bi bi-check-lg" aria-hidden="true"></i></span>
									</div>
									<?php if ( ! empty( $option['description'] ) ) : ?>
										<span class="kosher-poll-option__description"><?php echo esc_html( $option['description'] ); ?></span>
									<?php endif; ?>
								</div>
							</div>
							<div class="kosher-poll-option__bar">
								<span class="js-kosher-poll-bar" style="width: <?php echo esc_attr( $option['percent'] ); ?>%;"></span>
							</div>
							<div class="kosher-poll-option__meta">
								<?php if ( empty( $payload['hideMetaLeft'] ) ) : ?>
									<div class="kosher-poll-option__meta-left">
										<div class="kosher-poll-option__avatars">
											<?php foreach ( $option['avatarStack'] as $voter ) : ?>
												<?php if ( ! empty( $voter['avatar'] ) ) : ?>
													<img src="<?php echo esc_url( $voter['avatar'] ); ?>" alt="<?php echo esc_attr( $voter['name'] ); ?>" loading="lazy" />
												<?php endif; ?>
											<?php endforeach; ?>
										</div>
										<span class="kosher-poll-option__vote-label js-kosher-poll-count-label"><?php echo esc_html( $option['countLabel'] ); ?></span>
									</div>
								<?php endif; ?>
								<span class="kosher-poll-option__percent js-kosher-poll-percent"><?php echo esc_html( $option['percent'] ); ?>%</span>
							</div>
						</label>
					<?php endforeach; ?>
				</div>
			</form>
			<?php if ( $hide_results_on_load ) : ?>
				<button
					type="button"
					class="kosher-poll-card__results-toggle js-kosher-poll-show-results"
					data-show-label="<?php esc_attr_e( 'See results', 'kosher' ); ?>"
					data-hide-label="<?php esc_attr_e( 'Hide results', 'kosher' ); ?>"
					aria-expanded="false"
				>
					<?php esc_html_e( 'See results', 'kosher' ); ?>
				</button>
			<?php endif; ?>
		</div>
	</article>
	<?php

	return (string) ob_get_clean();
}

/**
 * Render one poll at the same card width used in poll collections.
 *
 * @param int $poll_id Poll ID.
 * @return string
 */
function kosher_get_single_poll_markup( $poll_id ) {
	$poll_id = absint( $poll_id );
	$poll    = $poll_id ? get_post( $poll_id ) : null;

	if ( ! $poll instanceof WP_Post || 'polls' !== $poll->post_type ) {
		return '';
	}

	// A closed poll leaves the homepage. In articles it stays, with its final results.
	if ( is_front_page() && 'closed' === kosher_get_poll_state( $poll_id ) ) {
		return '';
	}

	return kosher_wrap_single_poll_card( kosher_get_poll_markup( $poll_id ) );
}

/**
 * Put one poll card in the single-poll layout.
 *
 * @param string $card Card markup.
 * @return string
 */
function kosher_wrap_single_poll_card( $card ) {
	ob_start();
	?>
	<section class="kosher-polls-plugin kosher-polls kosher-polls--single">
		<div class="kosher-polls-plugin__container">
			<div class="kosher-polls__grid kosher-polls__grid--single">
				<?php echo $card; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			</div>
		</div>
	</section>
	<?php

	return (string) ob_get_clean();
}

/**
 * Return active poll IDs.
 *
 * @param int $limit Max number of polls. -1 for no limit.
 * @return array<int>
 */
function kosher_get_active_poll_ids( $limit = -1 ) {
	$poll_ids = get_posts(
		array(
			'post_type'              => 'polls',
			'post_status'            => 'publish',
			'posts_per_page'         => -1,
			'orderby'                => 'date',
			'order'                  => 'DESC',
			'fields'                 => 'ids',
			'ignore_sticky_posts'    => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		)
	);

	$poll_ids = array_values(
		array_filter(
			array_map( 'absint', $poll_ids ),
			static function ( $poll_id ) {
				return 'active' === kosher_get_poll_state( $poll_id );
			}
		)
	);

	if ( $limit > -1 ) {
		$poll_ids = array_slice( $poll_ids, 0, $limit );
	}

	return $poll_ids;
}

/**
 * Render a poll collection.
 *
 * @param array<string, mixed> $args Render arguments.
 * @return string
 */
function kosher_get_polls_collection_markup( $args = array() ) {
	kosher_enqueue_poll_assets();

	$args = wp_parse_args(
		$args,
		array(
			'title' => __( 'Community Polls', 'kosher' ),
			'limit' => 3,
		)
	);

	$poll_ids = kosher_get_active_poll_ids( (int) $args['limit'] );

	ob_start();
	?>
	<section class="kosher-polls-plugin kosher-polls">
		<div class="kosher-polls-plugin__container">
			<?php if ( ! empty( $args['title'] ) ) : ?>
				<div class="kosher-polls__heading">
					<h2 class="kosher-polls__title"><?php echo esc_html( $args['title'] ); ?></h2>
				</div>
			<?php endif; ?>

			<?php if ( ! empty( $poll_ids ) ) : ?>
				<div class="kosher-polls__grid">
					<?php foreach ( $poll_ids as $poll_id ) : ?>
						<?php echo kosher_get_poll_markup( $poll_id ); ?>
					<?php endforeach; ?>
				</div>
			<?php else : ?>
				<div class="kosher-poll-card kosher-poll-card--empty">
					<div class="kosher-poll-card__surface">
						<p><?php esc_html_e( 'No active polls are live right now. Check back soon for the next community question.', 'kosher' ); ?></p>
					</div>
				</div>
			<?php endif; ?>
		</div>
	</section>
	<?php

	return (string) ob_get_clean();
}

/**
 * Polls shortcode.
 *
 * @param array<string, mixed> $atts Shortcode attributes.
 * @return string
 */
function kosher_render_polls_shortcode( $atts ) {
	$atts = shortcode_atts(
		array(
			'title' => __( 'Community Polls', 'kosher' ),
			'limit' => 3,
		),
		(array) $atts,
		'kosher_polls'
	);

	return kosher_get_polls_collection_markup(
		array(
			'title' => sanitize_text_field( $atts['title'] ),
			'limit' => absint( $atts['limit'] ),
		)
	);
}
add_shortcode( 'kosher_polls', 'kosher_render_polls_shortcode' );

/**
 * Single poll shortcode.
 *
 * Usage: [kosher_poll id="123"].
 *
 * @param array<string, mixed> $atts Shortcode attributes.
 * @return string
 */
function kosher_render_poll_shortcode( $atts ) {
	$atts = shortcode_atts(
		array(
			'id'      => 0,
			'poll_id' => 0,
		),
		(array) $atts,
		'kosher_poll'
	);

	$poll_id = absint( ! empty( $atts['id'] ) ? $atts['id'] : $atts['poll_id'] );
	$poll    = $poll_id ? get_post( $poll_id ) : null;

	if ( ! $poll instanceof WP_Post || 'polls' !== $poll->post_type ) {
		return '';
	}

	return kosher_get_single_poll_markup( $poll_id );
}
add_shortcode( 'kosher_poll', 'kosher_render_poll_shortcode' );
add_shortcode( 'kosher_single_poll', 'kosher_render_poll_shortcode' );

/**
 * Handle fresh frontend poll payload requests.
 *
 * This lets cached pages refresh user-specific poll state before voting.
 *
 * @return void
 */
function kosher_handle_poll_payload_ajax() {
	$poll_id = isset( $_REQUEST['poll_id'] ) ? absint( $_REQUEST['poll_id'] ) : 0;
	$poll    = $poll_id ? get_post( $poll_id ) : null;

	if ( ! $poll instanceof WP_Post || 'polls' !== $poll->post_type || ( 'publish' !== $poll->post_status && ! current_user_can( 'edit_post', $poll_id ) ) ) {
		wp_send_json_error(
			array(
				'message' => __( 'Poll not found.', 'kosher' ),
			),
			404
		);
	}

	wp_send_json_success(
		array(
			'payload'    => kosher_get_poll_public_payload( $poll_id ),
			'voteNonce' => wp_create_nonce( 'kosher_poll_vote' ),
			'isLoggedIn' => is_user_logged_in(),
			'userId'    => get_current_user_id(),
		)
	);
}
add_action( 'wp_ajax_kosher_get_poll_payload', 'kosher_handle_poll_payload_ajax' );
add_action( 'wp_ajax_nopriv_kosher_get_poll_payload', 'kosher_handle_poll_payload_ajax' );

/**
 * Handle poll vote AJAX submissions.
 *
 * @return void
 */
function kosher_handle_poll_vote_ajax() {
	check_ajax_referer( 'kosher_poll_vote', 'nonce' );

	if ( ! is_user_logged_in() ) {
		wp_send_json_error(
			array(
				'message' => __( 'Please log in to vote.', 'kosher' ),
			),
			403
		);
	}

	$poll_id = isset( $_POST['poll_id'] ) ? absint( $_POST['poll_id'] ) : 0;
	$option  = isset( $_POST['poll_option'] ) ? sanitize_title( wp_unslash( $_POST['poll_option'] ) ) : '';

	if ( ! $poll_id || '' === $option ) {
		wp_send_json_error(
			array(
				'message' => __( 'Please choose an option before voting.', 'kosher' ),
			),
			400
		);
	}

	if ( 'active' !== kosher_get_poll_state( $poll_id ) ) {
		wp_send_json_error(
			array(
				'message' => __( 'This poll is not accepting votes right now.', 'kosher' ),
			),
			400
		);
	}

	$settings = kosher_get_poll_settings( $poll_id );
	$valid    = wp_list_pluck( $settings['options'], 'id' );

	if ( ! in_array( $option, $valid, true ) ) {
		wp_send_json_error(
			array(
				'message' => __( 'That poll option is no longer available.', 'kosher' ),
			),
			400
		);
	}

	$user_id = get_current_user_id();
	$existing_vote = kosher_get_poll_user_vote( $user_id, $poll_id );

	if ( $existing_vote === $option ) {
		wp_send_json_success(
			array(
				'message' => __( 'Your vote is already saved for this option.', 'kosher' ),
				'payload' => kosher_get_poll_public_payload( $poll_id ),
			)
		);
	}

	if ( ! kosher_save_poll_vote( $user_id, $poll_id, $option ) ) {
		wp_send_json_error(
			array(
				'message' => __( 'We could not save your vote. Please try again.', 'kosher' ),
			),
			500
		);
	}

	wp_send_json_success(
		array(
			'message' => $existing_vote ? __( 'Your vote has been updated.', 'kosher' ) : __( 'Your vote has been counted.', 'kosher' ),
			'payload' => kosher_get_poll_public_payload( $poll_id ),
		)
	);
}
add_action( 'wp_ajax_kosher_submit_poll_vote', 'kosher_handle_poll_vote_ajax' );
add_action( 'wp_ajax_submit_poll_vote', 'kosher_handle_poll_vote_ajax' );
add_action( 'wp_ajax_nopriv_kosher_submit_poll_vote', 'kosher_handle_poll_vote_ajax' );
add_action( 'wp_ajax_nopriv_submit_poll_vote', 'kosher_handle_poll_vote_ajax' );

/**
 * Enqueue frontend poll assets.
 *
 * @return void
 */
function kosher_enqueue_poll_assets() {
	if ( is_admin() ) {
		return;
	}

	$style_path  = KOSHER_POLLS_PLUGIN_DIR . 'assets/css/polls.css';
	$script_path = KOSHER_POLLS_PLUGIN_DIR . 'assets/js/polls.js';

	if ( file_exists( $style_path ) ) {
		wp_enqueue_style(
			'kosher-polls',
			KOSHER_POLLS_PLUGIN_URL . 'assets/css/polls.css',
			array(),
			filemtime( $style_path )
		);
	}

	if ( file_exists( $script_path ) ) {
		wp_enqueue_script(
			'kosher-polls',
			KOSHER_POLLS_PLUGIN_URL . 'assets/js/polls.js',
			array(),
			filemtime( $script_path ),
			true
		);

		wp_localize_script(
			'kosher-polls',
			'KosherPollsPluginConfig',
			array(
				'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( 'kosher_poll_vote' ),
				'debug'    => defined( 'WP_DEBUG' ) && WP_DEBUG,
				'messages' => array(
					'loading' => __( 'Saving your vote...', 'kosher' ),
					'success' => __( 'Your vote has been counted.', 'kosher' ),
					'updated' => __( 'Your vote has been updated.', 'kosher' ),
					'error'   => __( 'Something went wrong while saving your vote.', 'kosher' ),
				),
			)
		);
	}
}
add_action( 'wp_enqueue_scripts', 'kosher_enqueue_poll_assets' );
