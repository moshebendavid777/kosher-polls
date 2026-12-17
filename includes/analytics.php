<?php
/**
 * Poll analytics admin dashboard.
 *
 * @package kosher
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Return the poll analytics admin URL.
 *
 * @param int                  $poll_id Poll ID.
 * @param array<string, mixed> $args    Extra query arguments.
 * @return string
 */
function kosher_get_poll_analytics_admin_url( $poll_id, $args = array() ) {
	$query_args = array_merge(
		array(
			'page' => 'kosher-poll-analytics',
		),
		$args
	);

	if ( $poll_id ) {
		$query_args['poll_id'] = (int) $poll_id;
	}

	return add_query_arg(
		$query_args,
		admin_url( 'edit.php?post_type=polls' )
	);
}

/**
 * Return the CSV export URL for a poll.
 *
 * @param int    $poll_id   Poll ID.
 * @param string $option_id Optional option ID to export.
 * @return string
 */
function kosher_get_poll_export_url( $poll_id, $option_id = '' ) {
	$poll_id   = absint( $poll_id );
	$option_id = sanitize_title( $option_id );

	$args = array(
		'action'   => 'kosher_export_poll_votes',
		'poll_id'  => $poll_id,
		'_wpnonce' => wp_create_nonce( 'kosher_export_poll_votes_' . $poll_id ),
	);

	if ( '' !== $option_id ) {
		$args['option_id'] = $option_id;
	}

	return add_query_arg( $args, admin_url( 'admin-post.php' ) );
}

/**
 * Return voter rows for CSV export.
 *
 * @param int    $poll_id          Poll ID.
 * @param string $requested_option Optional option ID.
 * @return array<int, array<string, mixed>>
 */
function kosher_get_poll_export_voter_rows( $poll_id, $requested_option = '' ) {
	global $wpdb;

	$poll_id          = absint( $poll_id );
	$requested_option = sanitize_title( $requested_option );
	$settings         = kosher_get_poll_settings( $poll_id );
	$options          = isset( $settings['options'] ) ? $settings['options'] : array();

	if ( ! $poll_id || empty( $options ) ) {
		return array();
	}

	$rows = $wpdb->get_results(
		$wpdb->prepare(
			'SELECT votes.user_id, votes.option_value, votes.created_at, users.display_name, users.user_email
			FROM ' . kosher_get_poll_vote_table_name() . ' votes
			LEFT JOIN ' . $wpdb->users . ' users ON users.ID = votes.user_id
			WHERE votes.poll_id = %d
			ORDER BY votes.option_value ASC, votes.created_at DESC',
			$poll_id
		),
		ARRAY_A
	);

	if ( empty( $rows ) ) {
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT um.user_id, um.meta_value AS option_value, '' AS created_at, users.display_name, users.user_email
				FROM {$wpdb->usermeta} um
				LEFT JOIN {$wpdb->users} users ON users.ID = um.user_id
				WHERE um.meta_key = %s
				ORDER BY um.umeta_id DESC",
				'poll_vote_' . $poll_id
			),
			ARRAY_A
		);
	}

	$export_rows = array();

	foreach ( $rows as $row ) {
		$option_id = kosher_resolve_poll_option_id( (string) $row['option_value'], $options );

		if ( '' === $option_id ) {
			continue;
		}

		if ( '' !== $requested_option && $requested_option !== $option_id ) {
			continue;
		}

		$user_id = absint( $row['user_id'] );

		$export_rows[] = array(
			'user_id'    => $user_id,
			'name'       => ! empty( $row['display_name'] ) ? sanitize_text_field( $row['display_name'] ) : __( 'Unknown user', 'kosher' ),
			'email'      => ! empty( $row['user_email'] ) ? sanitize_email( $row['user_email'] ) : '',
			'option_id'  => $option_id,
			'voted_at'   => ! empty( $row['created_at'] ) ? (string) $row['created_at'] : '',
		);
	}

	return $export_rows;
}

/**
 * Export poll vote totals and voter emails as a CSV file.
 *
 * @return void
 */
function kosher_handle_poll_votes_export() {
	$poll_id   = isset( $_GET['poll_id'] ) ? absint( wp_unslash( $_GET['poll_id'] ) ) : 0;
	$option_id = isset( $_GET['option_id'] ) ? sanitize_title( wp_unslash( $_GET['option_id'] ) ) : '';
	$poll      = $poll_id ? get_post( $poll_id ) : null;

	if ( ! $poll instanceof WP_Post || 'polls' !== $poll->post_type ) {
		wp_die( esc_html__( 'Invalid poll export request.', 'kosher' ) );
	}

	if ( ! current_user_can( 'edit_post', $poll_id ) ) {
		wp_die( esc_html__( 'You are not allowed to export this poll.', 'kosher' ) );
	}

	check_admin_referer( 'kosher_export_poll_votes_' . $poll_id );

	$settings      = kosher_get_poll_settings( $poll_id );
	$results       = kosher_get_poll_results_bundle( $poll_id );
	$total_votes   = isset( $results['total'] ) ? (int) $results['total'] : 0;
	$option_labels = array();

	foreach ( $settings['options'] as $option ) {
		$option_labels[ $option['id'] ] = $option['label'];
	}

	if ( '' !== $option_id && ! isset( $option_labels[ $option_id ] ) ) {
		wp_die( esc_html__( 'Invalid poll option export request.', 'kosher' ) );
	}

	$voter_rows = kosher_get_poll_export_voter_rows( $poll_id, $option_id );
	$filename_suffix = '' !== $option_id ? '-' . sanitize_title( $option_labels[ $option_id ] ) : '-all-options';
	$filename = sanitize_file_name( 'poll-' . $poll_id . $filename_suffix . '-votes-' . current_time( 'Y-m-d' ) . '.csv' );

	nocache_headers();
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="' . $filename . '"' );

	$output = fopen( 'php://output', 'w' );

	if ( false === $output ) {
		exit;
	}

	fprintf( $output, chr( 0xEF ) . chr( 0xBB ) . chr( 0xBF ) );

	fputcsv( $output, array( 'Poll Export' ) );
	fputcsv( $output, array( 'Poll Title', get_the_title( $poll_id ) ) );
	fputcsv( $output, array( 'Exported At', current_time( 'mysql' ) ) );
	fputcsv(
		$output,
		array(
			'Note',
			'closed' === kosher_get_poll_state( $poll_id )
				? __( 'The poll has closed. The votes of this report are final.', 'kosher' )
				: __( 'Users can change their votes at any time while voting is open. This report reflects the current votes of the users at the time of download.', 'kosher' ),
		)
	);
	fputcsv( $output, array() );

	fputcsv( $output, array( 'Summary' ) );
	fputcsv( $output, array( 'Option', 'Votes', 'Share' ) );

	foreach ( $settings['options'] as $option ) {
		if ( '' !== $option_id && $option_id !== $option['id'] ) {
			continue;
		}

		$count = isset( $results['counts'][ $option['id'] ] ) ? (int) $results['counts'][ $option['id'] ] : 0;
		$share = $total_votes ? round( ( $count / $total_votes ) * 100, 2 ) . '%' : '0%';

		fputcsv( $output, array( $option['label'], $count, $share ) );
	}

	fputcsv( $output, array() );
	fputcsv( $output, array( 'Voters' ) );
	fputcsv( $output, array( 'Option', 'User ID', 'Voter Name', 'Voter Email', 'Voted At' ) );

	foreach ( $voter_rows as $row ) {
		fputcsv(
			$output,
			array(
				isset( $option_labels[ $row['option_id'] ] ) ? $option_labels[ $row['option_id'] ] : $row['option_id'],
				$row['user_id'],
				$row['name'],
				$row['email'],
				! empty( $row['voted_at'] ) ? mysql2date( 'Y-m-d H:i:s', $row['voted_at'] ) : '',
			)
		);
	}

	fclose( $output );
	exit;
}
add_action( 'admin_post_kosher_export_poll_votes', 'kosher_handle_poll_votes_export' );

/**
 * Return normalized poll analytics filters.
 *
 * @return array<string, string>
 */
function kosher_get_poll_analytics_filters() {
	if ( function_exists( 'kosher_get_post_analytics_filters' ) ) {
		return kosher_get_post_analytics_filters();
	}

	$end_date   = isset( $_GET['end_date'] ) ? sanitize_text_field( wp_unslash( $_GET['end_date'] ) ) : current_time( 'Y-m-d' );
	$start_date = isset( $_GET['start_date'] ) ? sanitize_text_field( wp_unslash( $_GET['start_date'] ) ) : gmdate( 'Y-m-d', strtotime( $end_date . ' -29 days' ) );
	$group      = isset( $_GET['group'] ) ? sanitize_key( wp_unslash( $_GET['group'] ) ) : 'day';

	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $start_date ) ) {
		$start_date = gmdate( 'Y-m-d', strtotime( '-29 days' ) );
	}

	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $end_date ) ) {
		$end_date = current_time( 'Y-m-d' );
	}

	if ( strtotime( $start_date ) > strtotime( $end_date ) ) {
		$swap       = $start_date;
		$start_date = $end_date;
		$end_date   = $swap;
	}

	if ( ! in_array( $group, array( 'hour', 'day', 'month', 'year' ), true ) ) {
		$group = 'day';
	}

	return array(
		'start_date' => $start_date,
		'end_date'   => $end_date,
		'group'      => $group,
	);
}

/**
 * Return the previous range for current filters.
 *
 * @param string $start_date Current start date.
 * @param string $end_date   Current end date.
 * @return array<string, string>
 */
function kosher_get_poll_analytics_previous_range( $start_date, $end_date ) {
	if ( function_exists( 'kosher_get_post_analytics_previous_range' ) ) {
		return kosher_get_post_analytics_previous_range( $start_date, $end_date );
	}

	$start_timestamp = strtotime( $start_date . ' 00:00:00' );
	$end_timestamp   = strtotime( $end_date . ' 00:00:00' );
	$range_days      = max( 1, (int) floor( ( $end_timestamp - $start_timestamp ) / DAY_IN_SECONDS ) + 1 );
	$previous_end    = strtotime( '-1 day', $start_timestamp );
	$previous_start  = strtotime( '-' . ( $range_days - 1 ) . ' days', $previous_end );

	return array(
		'start_date' => gmdate( 'Y-m-d', $previous_start ),
		'end_date'   => gmdate( 'Y-m-d', $previous_end ),
	);
}

/**
 * Calculate a percentage change.
 *
 * @param float|int $current  Current value.
 * @param float|int $previous Previous value.
 * @return float
 */
function kosher_get_poll_analytics_change_percentage( $current, $previous ) {
	if ( function_exists( 'kosher_get_post_analytics_change_percentage' ) ) {
		return kosher_get_post_analytics_change_percentage( $current, $previous );
	}

	$current  = (float) $current;
	$previous = (float) $previous;

	if ( 0.0 === $previous ) {
		return $current > 0 ? 100.0 : 0.0;
	}

	return ( ( $current - $previous ) / $previous ) * 100;
}

/**
 * Return the SQL group expression for poll analytics.
 *
 * @param string $group Group key.
 * @return string
 */
function kosher_get_poll_analytics_group_expression( $group ) {
	if ( function_exists( 'kosher_get_post_analytics_group_expression' ) ) {
		return kosher_get_post_analytics_group_expression( $group, 'votes.created_at' );
	}

	switch ( $group ) {
		case 'hour':
			return "DATE_FORMAT(votes.created_at, '%Y-%m-%d %H:00')";
		case 'month':
			return "DATE_FORMAT(votes.created_at, '%Y-%m')";
		case 'year':
			return "DATE_FORMAT(votes.created_at, '%Y')";
		case 'day':
		default:
			return "DATE_FORMAT(votes.created_at, '%Y-%m-%d')";
	}
}

/**
 * Format a grouped period for charts.
 *
 * @param string $period Period value.
 * @param string $group  Group key.
 * @return string
 */
function kosher_get_poll_analytics_period_label( $period, $group ) {
	switch ( $group ) {
		case 'hour':
			$timestamp = strtotime( $period . ':00' );
			return $timestamp ? date_i18n( 'M j g:i a', $timestamp ) : $period;
		case 'month':
			$timestamp = strtotime( $period . '-01' );
			return $timestamp ? date_i18n( 'M Y', $timestamp ) : $period;
		case 'year':
			return $period;
		case 'day':
		default:
			$timestamp = strtotime( $period );
			return $timestamp ? date_i18n( 'M j', $timestamp ) : $period;
	}
}

/**
 * Return aggregate poll totals for a date range.
 *
 * @param int    $poll_id    Poll ID.
 * @param string $start_date Start date.
 * @param string $end_date   End date.
 * @return array<string, mixed>
 */
function kosher_get_poll_analytics_totals( $poll_id, $start_date, $end_date ) {
	global $wpdb;

	$row = $wpdb->get_row(
		$wpdb->prepare(
			'SELECT COUNT(*) AS total_votes, COUNT(DISTINCT user_id) AS unique_voters, COUNT(DISTINCT option_value) AS active_options, MAX(created_at) AS latest_vote
			FROM ' . kosher_get_poll_vote_table_name() . '
			WHERE poll_id = %d
			AND DATE(created_at) BETWEEN %s AND %s',
			$poll_id,
			$start_date,
			$end_date
		),
		ARRAY_A
	);

	return array(
		'total_votes'    => isset( $row['total_votes'] ) ? (int) $row['total_votes'] : 0,
		'unique_voters'  => isset( $row['unique_voters'] ) ? (int) $row['unique_voters'] : 0,
		'active_options' => isset( $row['active_options'] ) ? (int) $row['active_options'] : 0,
		'latest_vote'    => ! empty( $row['latest_vote'] ) ? (string) $row['latest_vote'] : '',
	);
}

/**
 * Return option totals for a date range.
 *
 * @param int    $poll_id       Poll ID.
 * @param string $start_date    Start date.
 * @param string $end_date      End date.
 * @param array  $option_labels Option labels by ID.
 * @return array<int, array<string, mixed>>
 */
function kosher_get_poll_analytics_option_totals( $poll_id, $start_date, $end_date, $option_labels ) {
	global $wpdb;

	$rows = $wpdb->get_results(
		$wpdb->prepare(
			'SELECT option_value, COUNT(*) AS vote_count, MAX(created_at) AS latest_vote
			FROM ' . kosher_get_poll_vote_table_name() . '
			WHERE poll_id = %d
			AND DATE(created_at) BETWEEN %s AND %s
			GROUP BY option_value
			ORDER BY vote_count DESC, latest_vote DESC',
			$poll_id,
			$start_date,
			$end_date
		),
		ARRAY_A
	);

	$items = array();

	foreach ( $rows as $row ) {
		$option_id = sanitize_title( (string) $row['option_value'] );

		$items[] = array(
			'id'         => $option_id,
			'label'      => isset( $option_labels[ $option_id ] ) ? $option_labels[ $option_id ] : $option_id,
			'votes'      => (int) $row['vote_count'],
			'latest_vote'=> ! empty( $row['latest_vote'] ) ? (string) $row['latest_vote'] : '',
		);
	}

	return $items;
}

/**
 * Return grouped vote series for a date range.
 *
 * @param int    $poll_id    Poll ID.
 * @param string $start_date Start date.
 * @param string $end_date   End date.
 * @param string $group      Group key.
 * @return array<int, array<string, mixed>>
 */
function kosher_get_poll_analytics_series( $poll_id, $start_date, $end_date, $group ) {
	global $wpdb;

	// The date format's own percent signs, so prepare() does not take %d for a placeholder.
	$group_expression = preg_replace( '/(?<!%)%(?!%)/', '%%', kosher_get_poll_analytics_group_expression( $group ) );

	return $wpdb->get_results(
		$wpdb->prepare(
			"SELECT {$group_expression} AS period, option_value, COUNT(*) AS vote_count
			FROM " . kosher_get_poll_vote_table_name() . " votes
			WHERE votes.poll_id = %d
			AND DATE(votes.created_at) BETWEEN %s AND %s
			GROUP BY period, option_value
			ORDER BY period ASC, vote_count DESC",
			$poll_id,
			$start_date,
			$end_date
		),
		ARRAY_A
	);
}

/**
 * Return the most active voting hours.
 *
 * @param int    $poll_id    Poll ID.
 * @param string $start_date Start date.
 * @param string $end_date   End date.
 * @return array<int, array<string, mixed>>
 */
function kosher_get_poll_analytics_peak_hours( $poll_id, $start_date, $end_date ) {
	global $wpdb;

	return $wpdb->get_results(
		$wpdb->prepare(
			'SELECT HOUR(created_at) AS hour_of_day, COUNT(*) AS vote_count
			FROM ' . kosher_get_poll_vote_table_name() . '
			WHERE poll_id = %d
			AND DATE(created_at) BETWEEN %s AND %s
			GROUP BY hour_of_day
			ORDER BY vote_count DESC, hour_of_day ASC
			LIMIT 8',
			$poll_id,
			$start_date,
			$end_date
		),
		ARRAY_A
	);
}

/**
 * Return recent voters for the dashboard.
 *
 * @param int    $poll_id       Poll ID.
 * @param string $start_date    Start date.
 * @param string $end_date      End date.
 * @param int    $limit         Max rows.
 * @param array  $option_labels Option labels by ID.
 * @return array<int, array<string, string|int>>
 */
function kosher_get_poll_analytics_recent_voters( $poll_id, $start_date, $end_date, $limit, $option_labels ) {
	global $wpdb;

	$rows = $wpdb->get_results(
		$wpdb->prepare(
			'SELECT votes.user_id, votes.option_value, votes.created_at, users.display_name, users.user_email
			FROM ' . kosher_get_poll_vote_table_name() . ' votes
			LEFT JOIN ' . $wpdb->users . ' users ON users.ID = votes.user_id
			WHERE votes.poll_id = %d
			AND DATE(votes.created_at) BETWEEN %s AND %s
			ORDER BY votes.created_at DESC
			LIMIT %d',
			$poll_id,
			$start_date,
			$end_date,
			absint( $limit )
		),
		ARRAY_A
	);

	$voters = array();

	foreach ( $rows as $row ) {
		$user_id   = absint( $row['user_id'] );
		$option_id = sanitize_title( (string) $row['option_value'] );

		$voters[] = array(
			'user_id'     => $user_id,
			'name'        => ! empty( $row['display_name'] ) ? sanitize_text_field( $row['display_name'] ) : __( 'Unknown user', 'kosher' ),
			'email'       => ! empty( $row['user_email'] ) ? sanitize_email( $row['user_email'] ) : '',
			'avatar'      => $user_id ? get_avatar_url( $user_id, array( 'size' => 72 ) ) : '',
			'option_id'   => $option_id,
			'option_label'=> isset( $option_labels[ $option_id ] ) ? $option_labels[ $option_id ] : $option_id,
			'voted_at'    => ! empty( $row['created_at'] ) ? mysql2date( 'M j, Y g:i a', $row['created_at'] ) : '',
			'profile'     => $user_id && function_exists( 'kosher_get_public_profile_url' ) ? kosher_get_public_profile_url( $user_id ) : '',
		);
	}

	return $voters;
}

/**
 * Return every period between two dates, up to now.
 *
 * @param string $start_date Start date.
 * @param string $end_date   End date.
 * @param string $group      Group key.
 * @return string[]
 */
function kosher_get_poll_analytics_periods( $start_date, $end_date, $group ) {
	$formats = array(
		'hour'  => 'Y-m-d H:00',
		'day'   => 'Y-m-d',
		'month' => 'Y-m',
		'year'  => 'Y',
	);
	$format  = isset( $formats[ $group ] ) ? $formats[ $group ] : $formats['day'];
	$step    = isset( $formats[ $group ] ) ? $group : 'day';
	$date    = date_create_immutable( 'hour' === $step || 'day' === $step ? $start_date : gmdate( 'month' === $step ? 'Y-m-01' : 'Y-01-01', strtotime( $start_date ) ) );
	$end     = min( $end_date . ' 23:59', current_time( 'Y-m-d H:i' ) );
	$periods = array();

	while ( $date && $date->format( 'Y-m-d H:i' ) <= $end ) {
		// A long range by the hour has too many points to draw. Only the hours with votes show then.
		if ( count( $periods ) >= 750 ) {
			return array();
		}

		$periods[] = $date->format( $format );
		$date      = $date->modify( '+1 ' . $step );
	}

	return $periods;
}

/**
 * Build the timeline payload for poll analytics.
 *
 * @param array $series         Raw series rows.
 * @param string $group         Group key.
 * @param array $top_option_ids Top option IDs to chart.
 * @param array $periods        Every period of the range, so those without votes show as zero.
 * @return array<string, mixed>
 */
function kosher_build_poll_analytics_timeline( $series, $group, $top_option_ids, $periods = array() ) {
	$empty    = array_fill_keys( array_merge( array( 'total' ), $top_option_ids ), 0 );
	$timeline = $series ? array_fill_keys( $periods, $empty ) : array();

	foreach ( $series as $row ) {
		$period = (string) $row['period'];

		if ( ! isset( $timeline[ $period ] ) ) {
			$timeline[ $period ] = $empty;
		}

		$option_id = sanitize_title( (string) $row['option_value'] );
		$count     = (int) $row['vote_count'];

		$timeline[ $period ]['total'] += $count;

		if ( isset( $timeline[ $period ][ $option_id ] ) ) {
			$timeline[ $period ][ $option_id ] = $count;
		}
	}

	ksort( $timeline );

	return array(
		'labels' => array_map(
			static function ( $period ) use ( $group ) {
				return kosher_get_poll_analytics_period_label( (string) $period, $group );
			},
			array_keys( $timeline )
		),
		'rows'   => $timeline,
	);
}

/**
 * Return poll analytics directory items.
 *
 * @param int $limit Max items.
 * @return array<int, array<string, mixed>>
 */
function kosher_get_poll_analytics_directory_items( $limit = 12 ) {
	$poll_ids = get_posts(
		array(
			'post_type'              => 'polls',
			'post_status'            => array( 'publish', 'draft', 'pending', 'future', 'private' ),
			'posts_per_page'         => absint( $limit ),
			'orderby'                => 'modified',
			'order'                  => 'DESC',
			'fields'                 => 'ids',
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		)
	);

	$items = array();

	foreach ( $poll_ids as $poll_id ) {
		$poll_id     = absint( $poll_id );
		$results     = kosher_get_poll_results_bundle( $poll_id, false );
		$settings    = kosher_get_poll_settings( $poll_id );
		$context_post = kosher_get_poll_context_post( $poll_id );
		$state       = 'future' === get_post_status( $poll_id ) ? 'scheduled' : kosher_get_poll_state( $poll_id );

		$items[] = array(
			'id'           => $poll_id,
			'title'        => get_the_title( $poll_id ),
			'state'        => $state,
			'status'       => kosher_get_poll_state_label( $state ),
			'total_votes'  => isset( $results['total'] ) ? (int) $results['total'] : 0,
			'option_count' => count( $settings['options'] ),
			'updated_at'   => get_the_modified_date( 'M j, Y', $poll_id ),
			'context'      => $context_post instanceof WP_Post ? get_the_title( $context_post ) : '',
			'url'          => kosher_get_poll_analytics_admin_url( $poll_id ),
		);
	}

	return $items;
}

/**
 * Render the poll analytics directory page.
 *
 * @return void
 */
function kosher_render_poll_analytics_directory_page() {
	$limit    = 50;
	$items    = kosher_get_poll_analytics_directory_items( $limit );
	$list_url = admin_url( 'edit.php?post_type=polls' );
	?>
	<div class="wrap">
		<hr class="wp-header-end" />
		<div class="kp kp-analytics">
			<header class="kp-header">
				<a class="kp-header__back" href="<?php echo esc_url( $list_url ); ?>" aria-label="<?php esc_attr_e( 'Back to all polls', 'kosher' ); ?>" title="<?php esc_attr_e( 'Back to all polls', 'kosher' ); ?>"><i class="dashicons dashicons-arrow-left-alt2" aria-hidden="true"></i></a>
				<h1 class="kp-header__title"><?php esc_html_e( 'Poll analytics', 'kosher' ); ?></h1>
				<div class="kp-header__actions">
					<a class="kp-button kp-button--primary" href="<?php echo esc_url( admin_url( 'post-new.php?post_type=polls' ) ); ?>"><?php esc_html_e( 'Add poll', 'kosher' ); ?></a>
				</div>
			</header>

			<section class="kp-card">
				<?php if ( $items ) : ?>
					<table class="kp-table">
						<thead>
							<tr>
								<th scope="col"><?php esc_html_e( 'Poll', 'kosher' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Status', 'kosher' ); ?></th>
								<th scope="col" class="is-number"><?php esc_html_e( 'Votes', 'kosher' ); ?></th>
								<th scope="col" class="is-number is-extra"><?php esc_html_e( 'Answers', 'kosher' ); ?></th>
								<th scope="col" class="is-extra"><?php esc_html_e( 'Updated', 'kosher' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $items as $item ) : ?>
								<tr class="kp-table__link">
									<td>
										<a href="<?php echo esc_url( $item['url'] ); ?>"><?php echo esc_html( $item['title'] ? $item['title'] : __( 'Untitled poll', 'kosher' ) ); ?></a>
										<?php if ( $item['context'] ) : ?>
											<small><?php echo esc_html( $item['context'] ); ?></small>
										<?php endif; ?>
									</td>
									<td><span class="kp-badge" data-state="<?php echo esc_attr( $item['state'] ); ?>"><?php echo esc_html( $item['status'] ); ?></span></td>
									<td class="is-number"><?php echo esc_html( number_format_i18n( $item['total_votes'] ) ); ?></td>
									<td class="is-number is-extra"><?php echo esc_html( number_format_i18n( $item['option_count'] ) ); ?></td>
									<td class="is-extra"><?php echo esc_html( $item['updated_at'] ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				<?php else : ?>
					<div class="kp-card__body kp-card__body--alone"><p class="kp-empty"><?php esc_html_e( 'No polls yet. Add one and its votes will show here.', 'kosher' ); ?></p></div>
				<?php endif; ?>
			</section>

			<?php if ( count( $items ) === $limit ) : ?>
				<p class="kp-help">
					<?php
					/* translators: %s: number of polls. */
					echo esc_html( sprintf( __( 'These are the %s polls updated last.', 'kosher' ), number_format_i18n( $limit ) ) );
					?>
					<a href="<?php echo esc_url( $list_url ); ?>"><?php esc_html_e( 'Find an older one in the list of polls', 'kosher' ); ?></a>
				</p>
			<?php endif; ?>
		</div>
	</div>
	<?php
}

/**
 * Register the hidden poll analytics page.
 *
 * @return void
 */
function kosher_register_poll_analytics_page() {
	add_submenu_page(
		'edit.php?post_type=polls',
		__( 'Poll Analytics', 'kosher' ),
		__( 'Analytics', 'kosher' ),
		'edit_posts',
		'kosher-poll-analytics',
		'kosher_render_poll_analytics_page'
	);
}
add_action( 'admin_menu', 'kosher_register_poll_analytics_page' );

/**
 * Enqueue poll analytics assets.
 *
 * @return void
 */
function kosher_enqueue_poll_analytics_assets() {
	$is_poll_analytics = isset( $_GET['page'] ) && 'kosher-poll-analytics' === sanitize_key( wp_unslash( $_GET['page'] ) );

	if ( ! $is_poll_analytics ) {
		return;
	}

	kosher_enqueue_poll_ui();

	wp_enqueue_style(
		'kosher-poll-analytics',
		KOSHER_POLLS_PLUGIN_URL . 'assets/css/polls-analytics.css',
		array( 'kosher-polls-ui' ),
		filemtime( KOSHER_POLLS_PLUGIN_DIR . 'assets/css/polls-analytics.css' )
	);

	wp_enqueue_script(
		'kosher-poll-analytics',
		KOSHER_POLLS_PLUGIN_URL . 'assets/js/polls-analytics.js',
		array(),
		filemtime( KOSHER_POLLS_PLUGIN_DIR . 'assets/js/polls-analytics.js' ),
		true
	);
}
add_action( 'admin_enqueue_scripts', 'kosher_enqueue_poll_analytics_assets' );

/**
 * Add a poll analytics row action.
 *
 * @param array   $actions Existing row actions.
 * @param WP_Post $post    Current post.
 * @return array
 */
function kosher_add_poll_analytics_row_action( $actions, $post ) {
	if ( ! $post instanceof WP_Post || 'polls' !== $post->post_type || ! current_user_can( 'edit_post', $post->ID ) ) {
		return $actions;
	}

	$actions['kosher_poll_analytics'] = sprintf(
		'<a href="%1$s">%2$s</a>',
		esc_url( kosher_get_poll_analytics_admin_url( $post->ID ) ),
		esc_html__( 'Analytics', 'kosher' )
	);

	$actions['kosher_poll_export'] = sprintf(
		'<a href="%1$s">%2$s</a>',
		esc_url( kosher_get_poll_export_url( $post->ID ) ),
		esc_html__( 'Export CSV', 'kosher' )
	);

	return $actions;
}
add_filter( 'post_row_actions', 'kosher_add_poll_analytics_row_action', 10, 2 );

/**
 * Format an hour of the day.
 *
 * @param int $hour Hour, 0 to 23.
 * @return string
 */
function kosher_get_poll_hour_label( $hour ) {
	return date_i18n( 'g a', absint( $hour ) * HOUR_IN_SECONDS );
}

/**
 * Render the poll analytics page.
 *
 * @return void
 */
function kosher_render_poll_analytics_page() {
	$poll_id = isset( $_GET['poll_id'] ) ? absint( wp_unslash( $_GET['poll_id'] ) ) : 0;
	$poll    = $poll_id ? get_post( $poll_id ) : null;

	if ( ! $poll_id ) {
		kosher_render_poll_analytics_directory_page();
		return;
	}

	if ( ! $poll instanceof WP_Post || 'polls' !== $poll->post_type || ! current_user_can( 'edit_post', $poll_id ) ) {
		wp_die( esc_html__( 'You are not allowed to view analytics for this poll.', 'kosher' ) );
	}

	$filters        = kosher_get_poll_analytics_filters();
	$start          = $filters['start_date'];
	$end            = $filters['end_date'];
	$today          = current_time( 'Y-m-d' );
	$previous_range = kosher_get_poll_analytics_previous_range( $start, $end );
	$settings       = kosher_get_poll_settings( $poll_id );
	$state          = 'future' === $poll->post_status ? 'scheduled' : kosher_get_poll_state( $poll_id );
	$option_labels  = wp_list_pluck( $settings['options'], 'label', 'id' );
	$totals         = kosher_get_poll_analytics_totals( $poll_id, $start, $end );
	$previous       = kosher_get_poll_analytics_totals( $poll_id, $previous_range['start_date'], $previous_range['end_date'] );
	$option_totals  = kosher_get_poll_analytics_option_totals( $poll_id, $start, $end, $option_labels );
	$peak_hours     = kosher_get_poll_analytics_peak_hours( $poll_id, $start, $end );
	$recent_voters  = kosher_get_poll_analytics_recent_voters( $poll_id, $start, $end, 12, $option_labels );
	$total          = (int) $totals['total_votes'];
	$leader         = $option_totals ? $option_totals[0] : null;
	$lead           = $leader ? $leader['votes'] - ( isset( $option_totals[1] ) ? $option_totals[1]['votes'] : 0 ) : 0;
	$range_days     = max( 1, (int) round( ( strtotime( $end ) - strtotime( $start ) ) / DAY_IN_SECONDS ) + 1 );
	$range_label    = $start === $end
		? date_i18n( 'M j, Y', strtotime( $start ) )
		: date_i18n( 'M j, Y', strtotime( $start ) ) . ' – ' . date_i18n( 'M j, Y', strtotime( $end ) );
	$all_votes      = kosher_get_poll_results_bundle( $poll_id, false );
	$export_note    = kosher_get_poll_export_note( $poll_id );

	// Answers without votes in this range belong in the list too.
	foreach ( array_diff_key( $option_labels, array_flip( wp_list_pluck( $option_totals, 'id' ) ) ) as $option_id => $label ) {
		$option_totals[] = array(
			'id'          => $option_id,
			'label'       => $label,
			'votes'       => 0,
			'latest_vote' => '',
		);
	}

	// A percentage says little next to a handful of votes.
	$change = $previous['total_votes'] < 10 ? 0 : round( kosher_get_poll_analytics_change_percentage( $total, $previous['total_votes'] ) );

	if ( $previous['total_votes'] >= 10 ) {
		/* translators: 1: percentage, for example +12%. 2: number of days. */
		$change_label = sprintf( _n( '%1$s vs the day before', '%1$s vs the %2$s days before', $range_days, 'kosher' ), ( $change > 0 ? '+' : '' ) . number_format_i18n( $change ) . '%', number_format_i18n( $range_days ) );
	} else {
		/* translators: 1: number of votes. 2: number of days. */
		$change_label = sprintf( _n( '%1$s the day before', '%1$s in the %2$s days before', $range_days, 'kosher' ), number_format_i18n( $previous['total_votes'] ), number_format_i18n( $range_days ) );
	}

	$figures = array(
		array(
			'label'  => __( 'Votes', 'kosher' ),
			'value'  => number_format_i18n( $total ),
			'detail' => $change_label,
			'tone'   => $change > 0 ? 'up' : ( $change < 0 ? 'down' : '' ),
		),
		array(
			'label'  => __( 'Votes per day', 'kosher' ),
			'value'  => number_format_i18n( $total / $range_days, $total && $total / $range_days < 10 ? 1 : 0 ),
			/* translators: %s: number of days. */
			'detail' => sprintf( _n( 'Over %s day', 'Over %s days', $range_days, 'kosher' ), number_format_i18n( $range_days ) ),
		),
		array(
			'label'  => __( 'Leading answer', 'kosher' ),
			'value'  => ! $leader ? '—' : ( $lead ? $leader['label'] : __( 'Tie', 'kosher' ) ),
			/* translators: %s: number of votes. */
			'detail' => $lead ? sprintf( _n( 'Ahead by %s vote', 'Ahead by %s votes', $lead, 'kosher' ), number_format_i18n( $lead ) ) : '',
		),
		array(
			'label'  => __( 'Latest vote', 'kosher' ),
			'value'  => $totals['latest_vote'] ? mysql2date( 'M j', $totals['latest_vote'] ) : '—',
			'detail' => $totals['latest_vote'] ? mysql2date( 'g:i a', $totals['latest_vote'] ) : '',
		),
		array(
			'label'  => __( 'Busiest hour', 'kosher' ),
			'value'  => $peak_hours ? kosher_get_poll_hour_label( $peak_hours[0]['hour_of_day'] ) : '—',
			/* translators: %s: number of votes. */
			'detail' => $peak_hours ? sprintf( _n( '%s vote', '%s votes', (int) $peak_hours[0]['vote_count'], 'kosher' ), number_format_i18n( (int) $peak_hours[0]['vote_count'] ) ) : '',
		),
	);

	// The chart: all votes and the two leading answers.
	$chart_options = $total ? array_slice( array_filter( $option_totals, static fn( $option ) => $option['votes'] > 0 ), 0, 2 ) : array();
	$timeline      = kosher_build_poll_analytics_timeline(
		kosher_get_poll_analytics_series( $poll_id, $start, $end, $filters['group'] ),
		$filters['group'],
		wp_list_pluck( $chart_options, 'id' ),
		kosher_get_poll_analytics_periods( $start, $end, $filters['group'] )
	);
	$series        = array(
		array(
			'label' => __( 'All votes', 'kosher' ),
			'data'  => array_values( wp_list_pluck( $timeline['rows'], 'total' ) ),
			'color' => '#7a077a',
		),
	);

	foreach ( count( $chart_options ) > 1 ? $chart_options : array() as $index => $option ) {
		$series[] = array(
			'label' => $option['label'],
			'data'  => array_values( wp_list_pluck( $timeline['rows'], $option['id'] ) ),
			'color' => array( '#257de0', '#d9601a' )[ $index ],
		);
	}

	$presets = array(
		1   => array( __( 'Today', 'kosher' ), 'hour' ),
		7   => array( __( '7 days', 'kosher' ), 'day' ),
		30  => array( __( '30 days', 'kosher' ), 'day' ),
		90  => array( __( '90 days', 'kosher' ), 'day' ),
		365 => array( __( '12 months', 'kosher' ), 'month' ),
	);
	$groups  = array(
		'hour'  => __( 'By hour', 'kosher' ),
		'day'   => __( 'By day', 'kosher' ),
		'month' => __( 'By month', 'kosher' ),
		'year'  => __( 'By year', 'kosher' ),
	);
	?>
	<div class="wrap">
		<hr class="wp-header-end" />
		<div class="kp kp-analytics">
			<header class="kp-header">
				<a class="kp-header__back" href="<?php echo esc_url( kosher_get_poll_analytics_admin_url( 0 ) ); ?>" aria-label="<?php esc_attr_e( 'Back to poll analytics', 'kosher' ); ?>" title="<?php esc_attr_e( 'Back to poll analytics', 'kosher' ); ?>"><i class="dashicons dashicons-arrow-left-alt2" aria-hidden="true"></i></a>
				<h1 class="kp-header__title"><?php echo esc_html( get_the_title( $poll ) ? get_the_title( $poll ) : __( 'Untitled poll', 'kosher' ) ); ?></h1>
				<span class="kp-badge" data-state="<?php echo esc_attr( $state ); ?>"><?php echo esc_html( kosher_get_poll_state_label( $state ) ); ?></span>
				<div class="kp-header__actions">
					<a class="kp-button" href="<?php echo esc_url( get_edit_post_link( $poll_id ) ); ?>"><?php esc_html_e( 'Edit poll', 'kosher' ); ?></a>
					<a class="kp-button kp-button--primary" href="<?php echo esc_url( kosher_get_poll_export_url( $poll_id ) ); ?>" title="<?php echo esc_attr( $export_note ); ?>"><?php esc_html_e( 'Export CSV', 'kosher' ); ?></a>
				</div>
			</header>

			<form method="get" class="kp-filters">
				<input type="hidden" name="post_type" value="polls" />
				<input type="hidden" name="page" value="kosher-poll-analytics" />
				<input type="hidden" name="poll_id" value="<?php echo esc_attr( $poll_id ); ?>" />

				<nav class="kp-segments" aria-label="<?php esc_attr_e( 'Date range', 'kosher' ); ?>">
					<?php
					foreach ( $presets as $days => $preset ) :
						$preset_start = gmdate( 'Y-m-d', strtotime( $today . ' -' . ( $days - 1 ) . ' days' ) );
						$preset_url   = kosher_get_poll_analytics_admin_url(
							$poll_id,
							array(
								'start_date' => $preset_start,
								'end_date'   => $today,
								'group'      => $preset[1],
							)
						);
						?>
						<a href="<?php echo esc_url( $preset_url ); ?>"<?php echo $start === $preset_start && $end === $today ? ' aria-current="true"' : ''; ?>><?php echo esc_html( $preset[0] ); ?></a>
					<?php endforeach; ?>
				</nav>

				<div class="kp-filters__custom">
					<input type="date" name="start_date" value="<?php echo esc_attr( $start ); ?>" aria-label="<?php esc_attr_e( 'Start date', 'kosher' ); ?>" />
					<span aria-hidden="true">–</span>
					<input type="date" name="end_date" value="<?php echo esc_attr( $end ); ?>" aria-label="<?php esc_attr_e( 'End date', 'kosher' ); ?>" />
					<select name="group" aria-label="<?php esc_attr_e( 'Group votes', 'kosher' ); ?>">
						<?php foreach ( $groups as $group_key => $group_label ) : ?>
							<option value="<?php echo esc_attr( $group_key ); ?>" <?php selected( $filters['group'], $group_key ); ?>><?php echo esc_html( $group_label ); ?></option>
						<?php endforeach; ?>
					</select>
					<button type="submit" class="kp-button"><?php esc_html_e( 'Apply', 'kosher' ); ?></button>
				</div>
			</form>

			<dl class="kp-card kp-figures">
				<?php foreach ( $figures as $figure ) : ?>
					<div>
						<dt><?php echo esc_html( $figure['label'] ); ?></dt>
						<dd title="<?php echo esc_attr( $figure['value'] ); ?>"><?php echo esc_html( $figure['value'] ); ?></dd>
						<dd class="kp-figures__detail" data-tone="<?php echo esc_attr( isset( $figure['tone'] ) ? $figure['tone'] : '' ); ?>"><?php echo esc_html( $figure['detail'] ); ?></dd>
					</div>
				<?php endforeach; ?>
			</dl>

			<?php if ( ! $total ) : ?>
				<section class="kp-card">
					<div class="kp-card__body kp-card__body--alone">
						<p class="kp-empty">
							<?php
							if ( $all_votes['total'] ) {
								/* translators: %s: number of votes. */
								echo esc_html( sprintf( _n( 'No votes in this range. The poll has %s vote in total, so try a longer range.', 'No votes in this range. The poll has %s votes in total, so try a longer range.', $all_votes['total'], 'kosher' ), number_format_i18n( $all_votes['total'] ) ) );
							} else {
								esc_html_e( 'No votes yet. Results show here after the first vote.', 'kosher' );
							}
							?>
						</p>
					</div>
				</section>
			<?php else : ?>
				<section class="kp-card">
					<div class="kp-card__head">
						<h2><?php esc_html_e( 'Votes over time', 'kosher' ); ?></h2>
						<div class="kp-legend js-kosher-poll-legend"></div>
					</div>
					<div class="kp-chart js-kosher-poll-chart" role="img" aria-label="<?php echo esc_attr( sprintf( /* translators: 1: number of votes. 2: dates. */ __( '%1$s votes, %2$s', 'kosher' ), number_format_i18n( $total ), $range_label ) ); ?>"></div>
				</section>

				<section class="kp-card">
					<div class="kp-card__head">
						<h2><?php esc_html_e( 'Results by answer', 'kosher' ); ?></h2>
						<span class="kp-help"><?php echo esc_html( $range_label ); ?></span>
					</div>
					<table class="kp-table">
						<thead>
							<tr>
								<th scope="col"><?php esc_html_e( 'Answer', 'kosher' ); ?></th>
								<th scope="col" class="is-bar is-extra"><span class="screen-reader-text"><?php esc_html_e( 'Chart', 'kosher' ); ?></span></th>
								<th scope="col" class="is-number"><?php esc_html_e( 'Votes', 'kosher' ); ?></th>
								<th scope="col" class="is-number"><?php esc_html_e( 'Share', 'kosher' ); ?></th>
								<th scope="col" class="is-extra"><?php esc_html_e( 'Latest vote', 'kosher' ); ?></th>
								<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Export', 'kosher' ); ?></span></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $option_totals as $option ) : ?>
								<?php $share = $option['votes'] / $total * 100; ?>
								<tr>
									<td><?php echo esc_html( $option['label'] ); ?></td>
									<td class="is-bar is-extra"><span class="kp-bar" aria-hidden="true"><span style="width:<?php echo esc_attr( round( $share, 2 ) ); ?>%"></span></span></td>
									<td class="is-number"><?php echo esc_html( number_format_i18n( $option['votes'] ) ); ?></td>
									<td class="is-number"><strong><?php echo esc_html( number_format_i18n( $share, 1 ) ); ?>%</strong></td>
									<td class="is-extra"><?php echo esc_html( $option['latest_vote'] ? mysql2date( 'M j, Y g:i a', $option['latest_vote'] ) : '—' ); ?></td>
									<td class="is-action">
										<?php if ( isset( $option_labels[ $option['id'] ] ) && ! empty( $all_votes['counts'][ $option['id'] ] ) ) : ?>
											<a href="<?php echo esc_url( kosher_get_poll_export_url( $poll_id, $option['id'] ) ); ?>" title="<?php echo esc_attr( __( 'Downloads every vote for this answer, not only this range.', 'kosher' ) . ' ' . $export_note ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: answer. */ __( 'Export votes for %s', 'kosher' ), $option['label'] ) ); ?>"><?php esc_html_e( 'CSV', 'kosher' ); ?></a>
										<?php endif; ?>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</section>

				<div class="kp-columns kp-columns--wide">
					<section class="kp-card">
						<div class="kp-card__head"><h2><?php esc_html_e( 'Latest voters', 'kosher' ); ?></h2></div>
						<div class="kp-people">
							<?php
							foreach ( $recent_voters as $voter ) {
								kosher_render_poll_person( $voter, $voter['option_label'] );
							}
							?>
						</div>
					</section>

					<section class="kp-card">
						<div class="kp-card__head"><h2><?php esc_html_e( 'Busiest hours', 'kosher' ); ?></h2></div>
						<ul class="kp-hours">
							<?php foreach ( $peak_hours as $hour ) : ?>
								<li>
									<span><?php echo esc_html( kosher_get_poll_hour_label( $hour['hour_of_day'] ) ); ?></span>
									<span class="kp-bar" aria-hidden="true"><span style="width:<?php echo esc_attr( round( $hour['vote_count'] / $peak_hours[0]['vote_count'] * 100, 2 ) ); ?>%"></span></span>
									<span><?php echo esc_html( number_format_i18n( (int) $hour['vote_count'] ) ); ?></span>
								</li>
							<?php endforeach; ?>
						</ul>
					</section>
				</div>
			<?php endif; ?>
		</div>
	</div>
	<script>
		window.kosherPollAnalytics = <?php echo wp_json_encode( array( 'labels' => $timeline['labels'], 'series' => $total ? $series : array() ), JSON_HEX_TAG | JSON_HEX_AMP ); ?>;
	</script>
	<?php
}
