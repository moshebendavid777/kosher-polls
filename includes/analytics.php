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
			return $timestamp ? wp_date( 'M j g:i a', $timestamp ) : $period;
		case 'month':
			$timestamp = strtotime( $period . '-01' );
			return $timestamp ? wp_date( 'M Y', $timestamp ) : $period;
		case 'year':
			return $period;
		case 'day':
		default:
			$timestamp = strtotime( $period );
			return $timestamp ? wp_date( 'M j', $timestamp ) : $period;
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

	$group_expression = kosher_get_poll_analytics_group_expression( $group );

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
 * Build the timeline payload for poll analytics.
 *
 * @param array $series         Raw series rows.
 * @param string $group         Group key.
 * @param array $top_option_ids Top option IDs to chart.
 * @return array<string, mixed>
 */
function kosher_build_poll_analytics_timeline( $series, $group, $top_option_ids ) {
	$timeline = array();

	foreach ( $series as $row ) {
		$period = (string) $row['period'];

		if ( ! isset( $timeline[ $period ] ) ) {
			$timeline[ $period ] = array(
				'total' => 0,
			);

			foreach ( $top_option_ids as $option_id ) {
				$timeline[ $period ][ $option_id ] = 0;
			}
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
				return kosher_get_poll_analytics_period_label( $period, $group );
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

		$items[] = array(
			'id'           => $poll_id,
			'title'        => get_the_title( $poll_id ),
			'status'       => kosher_get_poll_state_label( kosher_get_poll_state( $poll_id ) ),
			'total_votes'  => isset( $results['total'] ) ? (int) $results['total'] : 0,
			'option_count' => count( $settings['options'] ),
			'updated_at'   => get_the_modified_date( 'M j, Y', $poll_id ),
			'context'      => $context_post instanceof WP_Post ? get_the_title( $context_post ) : __( 'Custom question', 'kosher' ),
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
	$items = kosher_get_poll_analytics_directory_items( 18 );
	?>
	<div class="wrap kosher-admin-shell">
		<div class="kosher-admin-hero kosher-poll-analytics-directory__hero">
			<span class="kosher-admin-hero__eyebrow"><?php esc_html_e( 'Poll Intelligence', 'kosher' ); ?></span>
			<h1 class="kosher-admin-hero__title"><?php esc_html_e( 'Poll Analytics Studio', 'kosher' ); ?></h1>
			<p class="kosher-admin-hero__text"><?php esc_html_e( 'Choose any poll to open a dedicated GA-style dashboard with range filters, momentum charts, option breakdowns, and recent voter activity.', 'kosher' ); ?></p>
		</div>

		<div class="kosher-poll-analytics-directory">
			<?php if ( ! empty( $items ) ) : ?>
				<?php foreach ( $items as $item ) : ?>
					<article class="kosher-poll-analytics-directory__card">
						<div class="kosher-poll-analytics-directory__top">
							<span class="kosher-poll-analytics-directory__status"><?php echo esc_html( $item['status'] ); ?></span>
							<span class="kosher-poll-analytics-directory__updated"><?php echo esc_html( sprintf( __( 'Updated %s', 'kosher' ), $item['updated_at'] ) ); ?></span>
						</div>
						<h2><?php echo esc_html( $item['title'] ? $item['title'] : __( 'Untitled poll', 'kosher' ) ); ?></h2>
						<p><?php echo esc_html( $item['context'] ); ?></p>
						<div class="kosher-poll-analytics-directory__stats">
							<div>
								<span><?php esc_html_e( 'Votes', 'kosher' ); ?></span>
								<strong><?php echo esc_html( number_format_i18n( $item['total_votes'] ) ); ?></strong>
							</div>
							<div>
								<span><?php esc_html_e( 'Options', 'kosher' ); ?></span>
								<strong><?php echo esc_html( number_format_i18n( $item['option_count'] ) ); ?></strong>
							</div>
						</div>
						<a class="button button-primary button-large" href="<?php echo esc_url( $item['url'] ); ?>">
							<?php esc_html_e( 'Open Analytics', 'kosher' ); ?>
						</a>
					</article>
				<?php endforeach; ?>
			<?php else : ?>
				<div class="kosher-analytics-empty"><?php esc_html_e( 'Create a poll first and its analytics studio will appear here.', 'kosher' ); ?></div>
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

	wp_enqueue_style(
		'kosher-poll-analytics',
		KOSHER_POLLS_PLUGIN_URL . 'assets/css/polls-analytics.css',
		array(),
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
	$previous_range = kosher_get_poll_analytics_previous_range( $filters['start_date'], $filters['end_date'] );
	$settings       = kosher_get_poll_settings( $poll_id );
	$state_label    = kosher_get_poll_state_label( kosher_get_poll_state( $poll_id ) );
	$context_post   = kosher_get_poll_context_post( $poll_id );
	$option_labels  = array();

	foreach ( $settings['options'] as $option ) {
		$option_labels[ $option['id'] ] = $option['label'];
	}

	$totals              = kosher_get_poll_analytics_totals( $poll_id, $filters['start_date'], $filters['end_date'] );
	$previous_totals     = kosher_get_poll_analytics_totals( $poll_id, $previous_range['start_date'], $previous_range['end_date'] );
	$option_totals       = kosher_get_poll_analytics_option_totals( $poll_id, $filters['start_date'], $filters['end_date'], $option_labels );
	$previous_option_totals = kosher_get_poll_analytics_option_totals( $poll_id, $previous_range['start_date'], $previous_range['end_date'], $option_labels );
	$series              = kosher_get_poll_analytics_series( $poll_id, $filters['start_date'], $filters['end_date'], $filters['group'] );
	$peak_hours          = kosher_get_poll_analytics_peak_hours( $poll_id, $filters['start_date'], $filters['end_date'] );
	$recent_voters       = kosher_get_poll_analytics_recent_voters( $poll_id, $filters['start_date'], $filters['end_date'], 12, $option_labels );
	$top_option_ids      = wp_list_pluck( array_slice( $option_totals, 0, 2 ), 'id' );
	$timeline            = kosher_build_poll_analytics_timeline( $series, $filters['group'], $top_option_ids );
	$range_days          = max( 1, (int) floor( ( strtotime( $filters['end_date'] . ' 00:00:00' ) - strtotime( $filters['start_date'] . ' 00:00:00' ) ) / DAY_IN_SECONDS ) + 1 );
	$previous_range_days = max( 1, (int) floor( ( strtotime( $previous_range['end_date'] . ' 00:00:00' ) - strtotime( $previous_range['start_date'] . ' 00:00:00' ) ) / DAY_IN_SECONDS ) + 1 );
	$votes_per_day       = $totals['total_votes'] ? round( $totals['total_votes'] / $range_days ) : 0;
	$previous_votes_per_day = $previous_totals['total_votes'] ? round( $previous_totals['total_votes'] / $previous_range_days ) : 0;
	$leading_option      = ! empty( $option_totals ) ? $option_totals[0] : null;
	$runner_up           = isset( $option_totals[1] ) ? $option_totals[1] : null;
	$leading_share       = $leading_option && $totals['total_votes'] ? ( $leading_option['votes'] / $totals['total_votes'] ) * 100 : 0;
	$previous_leading_votes = ! empty( $previous_option_totals ) ? (int) $previous_option_totals[0]['votes'] : 0;
	$palette             = array( '#7A147A', '#CC49CC', '#5E0F5E', '#B45FB4', '#DFC7DF', '#A66DA6' );
	$hero_chips          = array_filter(
		array(
			sprintf( '%s to %s', date_i18n( 'M j, Y', strtotime( $filters['start_date'] ) ), date_i18n( 'M j, Y', strtotime( $filters['end_date'] ) ) ),
			sprintf( __( 'Grouped by %s', 'kosher' ), ucfirst( $filters['group'] ) ),
			$state_label,
			$context_post instanceof WP_Post ? get_the_title( $context_post ) : __( 'Custom question', 'kosher' ),
		)
	);
	$range_summary       = array(
		array(
			'label' => __( 'Selected Range', 'kosher' ),
			'value' => sprintf( '%s days', number_format_i18n( $range_days ) ),
			'detail' => sprintf( '%s - %s', date_i18n( 'M j, Y', strtotime( $filters['start_date'] ) ), date_i18n( 'M j, Y', strtotime( $filters['end_date'] ) ) ),
		),
		array(
			'label' => __( 'Previous Range', 'kosher' ),
			'value' => sprintf( '%s days', number_format_i18n( $previous_range_days ) ),
			'detail' => sprintf( '%s - %s', date_i18n( 'M j, Y', strtotime( $previous_range['start_date'] ) ), date_i18n( 'M j, Y', strtotime( $previous_range['end_date'] ) ) ),
		),
		array(
			'label' => __( 'Lead Margin', 'kosher' ),
			'value' => $leading_option && $runner_up ? number_format_i18n( max( 0, (int) $leading_option['votes'] - (int) $runner_up['votes'] ) ) : __( 'N/A', 'kosher' ),
			'detail' => $leading_option && $runner_up ? sprintf( __( '%1$s ahead of %2$s', 'kosher' ), $leading_option['label'], $runner_up['label'] ) : __( 'A second-place option will appear here once the race tightens.', 'kosher' ),
		),
		array(
			'label' => __( 'Votes / Day', 'kosher' ),
			'value' => number_format_i18n( $votes_per_day ),
			'detail' => sprintf( __( 'Previously %s per day', 'kosher' ), number_format_i18n( $previous_votes_per_day ) ),
		),
	);
	$summary_cards       = array(
		array(
			'label'    => __( 'Votes', 'kosher' ),
			'icon'     => 'bi-bar-chart-line-fill',
			'value'    => (int) $totals['total_votes'],
			'previous' => (int) $previous_totals['total_votes'],
		),
		array(
			'label'    => __( 'Voters', 'kosher' ),
			'icon'     => 'bi-people-fill',
			'value'    => (int) $totals['unique_voters'],
			'previous' => (int) $previous_totals['unique_voters'],
		),
		array(
			'label'    => __( 'Leading Votes', 'kosher' ),
			'icon'     => 'bi-trophy-fill',
			'value'    => $leading_option ? (int) $leading_option['votes'] : 0,
			'previous' => $previous_leading_votes,
		),
		array(
			'label'    => __( 'Active Options', 'kosher' ),
			'icon'     => 'bi-ui-radios-grid',
			'value'    => (int) $totals['active_options'],
			'previous' => (int) $previous_totals['active_options'],
		),
		array(
			'label'    => __( 'Votes / Day', 'kosher' ),
			'icon'     => 'bi-lightning-charge-fill',
			'value'    => (int) $votes_per_day,
			'previous' => (int) $previous_votes_per_day,
		),
	);
	$insights            = array(
		array(
			'eyebrow' => __( 'Leading Option', 'kosher' ),
			'value'   => $leading_option ? $leading_option['label'] : __( 'No votes yet', 'kosher' ),
			'detail'  => $leading_option ? sprintf( __( '%1$s votes, %2$s%% of this range', 'kosher' ), number_format_i18n( $leading_option['votes'] ), number_format_i18n( $leading_share, 1 ) ) : __( 'Once people vote, the top option will show up here.', 'kosher' ),
			'icon'    => 'bi-award-fill',
		),
		array(
			'eyebrow' => __( 'Closest Challenger', 'kosher' ),
			'value'   => $runner_up ? $runner_up['label'] : __( 'Waiting for competition', 'kosher' ),
			'detail'  => $runner_up ? sprintf( __( '%s votes in the same range', 'kosher' ), number_format_i18n( $runner_up['votes'] ) ) : __( 'Add more participation to see a real race between options.', 'kosher' ),
			'icon'    => 'bi-graph-up-arrow',
		),
		array(
			'eyebrow' => __( 'Latest Vote', 'kosher' ),
			'value'   => $totals['latest_vote'] ? mysql2date( 'M j, g:i a', $totals['latest_vote'] ) : __( 'No recent votes', 'kosher' ),
			'detail'  => $totals['latest_vote'] ? __( 'Most recent recorded participation in this selected range.', 'kosher' ) : __( 'Votes will appear here once the audience starts participating.', 'kosher' ),
			'icon'    => 'bi-clock-history',
		),
		array(
			'eyebrow' => __( 'Peak Hour', 'kosher' ),
			'value'   => ! empty( $peak_hours ) ? sprintf( '%02d:00', (int) $peak_hours[0]['hour_of_day'] ) : __( 'No pattern yet', 'kosher' ),
			'detail'  => ! empty( $peak_hours ) ? sprintf( __( '%s votes landed in the most active hour', 'kosher' ), number_format_i18n( (int) $peak_hours[0]['vote_count'] ) ) : __( 'We will surface the hottest time window as soon as votes arrive.', 'kosher' ),
			'icon'    => 'bi-stopwatch-fill',
		),
	);

	$dashboard_datasets = array();
	$timeline_rows      = $timeline['rows'];

	if ( ! empty( $timeline_rows ) ) {
		$dashboard_datasets[] = array(
			'label' => __( 'Total Votes', 'kosher' ),
			'data'  => array_map(
				static function ( $row ) {
					return (int) $row['total'];
				},
				$timeline_rows
			),
			'color' => $palette[0],
		);

		foreach ( $top_option_ids as $index => $option_id ) {
			$dashboard_datasets[] = array(
				'label' => isset( $option_labels[ $option_id ] ) ? $option_labels[ $option_id ] : $option_id,
				'data'  => array_map(
					static function ( $row ) use ( $option_id ) {
						return isset( $row[ $option_id ] ) ? (int) $row[ $option_id ] : 0;
					},
					$timeline_rows
				),
				'color' => isset( $palette[ $index + 1 ] ) ? $palette[ $index + 1 ] : $palette[0],
			);
		}
	}

	$option_mix = array();

	foreach ( $option_totals as $index => $option_total ) {
		$option_mix[] = array(
			'label'   => $option_total['label'],
			'value'   => (int) $option_total['votes'],
			'percent' => $totals['total_votes'] ? round( ( $option_total['votes'] / $totals['total_votes'] ) * 100 ) : 0,
			'color'   => isset( $palette[ $index % count( $palette ) ] ) ? $palette[ $index % count( $palette ) ] : $palette[0],
		);
	}

	$peak_hours_chart = array_map(
		static function ( $row ) {
			return array(
				'label' => sprintf( '%02d:00', (int) $row['hour_of_day'] ),
				'value' => (int) $row['vote_count'],
			);
		},
		$peak_hours
	);
	$range_presets = array(
		array(
			'days'  => 1,
			'label' => '1D',
			'group' => 'hour',
		),
		array(
			'days'  => 7,
			'label' => '7D',
			'group' => 'day',
		),
		array(
			'days'  => 30,
			'label' => '30D',
			'group' => 'day',
		),
		array(
			'days'  => 90,
			'label' => '90D',
			'group' => 'month',
		),
		array(
			'days'  => 365,
			'label' => '12M',
			'group' => 'month',
		),
	);
	$export_all_results = kosher_get_poll_results_bundle( $poll_id, false );
	$export_all_url     = kosher_get_poll_export_url( $poll_id );
	$export_disclaimer  = 'closed' === kosher_get_poll_state( $poll_id )
		? __( 'The poll has closed. The votes of this report are final.', 'kosher' )
		: __( 'Users can change their votes at any time while voting is open. What you are downloading is the current votes of the users.', 'kosher' );
	$option_export_links = array();

	foreach ( $settings['options'] as $option ) {
		$count = isset( $export_all_results['counts'][ $option['id'] ] ) ? (int) $export_all_results['counts'][ $option['id'] ] : 0;

		$option_export_links[] = array(
			'id'    => $option['id'],
			'label' => $option['label'],
			'votes' => $count,
			'url'   => kosher_get_poll_export_url( $poll_id, $option['id'] ),
		);
	}
	?>
	<div class="wrap kosher-admin-shell">
		<div class="kosher-admin-hero">
			<span class="kosher-admin-hero__eyebrow"><?php esc_html_e( 'Poll Intelligence', 'kosher' ); ?></span>
			<h1 class="kosher-admin-hero__title"><?php echo esc_html( sprintf( __( 'Analytics: %s', 'kosher' ), get_the_title( $poll_id ) ) ); ?></h1>
			<p class="kosher-admin-hero__text"><?php esc_html_e( 'Track how the vote is moving over time, which answer is pulling ahead, when participation spikes, and exactly who is behind the latest responses.', 'kosher' ); ?></p>
			<?php if ( ! empty( $hero_chips ) ) : ?>
				<div class="kosher-analytics-hero-chips">
					<?php foreach ( $hero_chips as $chip_label ) : ?>
						<span class="kosher-analytics-hero-chip"><?php echo esc_html( $chip_label ); ?></span>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
			<p style="margin:14px 0 0;">
				<a class="kosher-admin-link" href="<?php echo esc_url( get_edit_post_link( $poll_id ) ); ?>">&larr; <?php esc_html_e( 'Back to poll builder', 'kosher' ); ?></a>
			</p>
		</div>

		<section class="kosher-poll-export-panel">
			<div class="kosher-poll-export-panel__copy">
				<span><?php esc_html_e( 'Admin Export', 'kosher' ); ?></span>
				<h2><?php esc_html_e( 'Download the vote book', 'kosher' ); ?></h2>
				<p><?php esc_html_e( 'Exports include option totals, vote share, voter names, voter emails, and vote timestamps. Open the CSV in Excel, Google Sheets, or Numbers.', 'kosher' ); ?></p>
				<p class="kosher-poll-export-panel__disclaimer"><?php echo esc_html( $export_disclaimer ); ?></p>
			</div>
			<div class="kosher-poll-export-panel__actions">
				<a class="button button-primary button-large" href="<?php echo esc_url( $export_all_url ); ?>">
					<?php esc_html_e( 'Export All Votes CSV', 'kosher' ); ?>
				</a>
				<div class="kosher-poll-export-panel__options" aria-label="<?php esc_attr_e( 'Export one poll option', 'kosher' ); ?>">
					<?php foreach ( $option_export_links as $export_link ) : ?>
						<a href="<?php echo esc_url( $export_link['url'] ); ?>">
							<strong><?php echo esc_html( $export_link['label'] ); ?></strong>
							<span><?php echo esc_html( sprintf( _n( '%s vote', '%s votes', $export_link['votes'], 'kosher' ), number_format_i18n( $export_link['votes'] ) ) ); ?></span>
						</a>
					<?php endforeach; ?>
				</div>
			</div>
		</section>

		<form method="get" class="kosher-admin-toolbar kosher-poll-analytics__toolbar">
			<input type="hidden" name="page" value="kosher-poll-analytics" />
			<input type="hidden" name="post_type" value="polls" />
			<input type="hidden" name="poll_id" value="<?php echo esc_attr( $poll_id ); ?>" />

			<label>
				<span><?php esc_html_e( 'Start date', 'kosher' ); ?></span>
				<input type="date" name="start_date" value="<?php echo esc_attr( $filters['start_date'] ); ?>" />
			</label>

			<label>
				<span><?php esc_html_e( 'End date', 'kosher' ); ?></span>
				<input type="date" name="end_date" value="<?php echo esc_attr( $filters['end_date'] ); ?>" />
			</label>

			<label>
				<span><?php esc_html_e( 'Group by', 'kosher' ); ?></span>
				<select name="group">
					<?php foreach ( array( 'hour' => 'Hour', 'day' => 'Day', 'month' => 'Month', 'year' => 'Year' ) as $group_key => $group_label ) : ?>
						<option value="<?php echo esc_attr( $group_key ); ?>" <?php selected( $filters['group'], $group_key ); ?>><?php echo esc_html( $group_label ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>

			<button type="submit" class="button button-primary"><?php esc_html_e( 'Apply Filters', 'kosher' ); ?></button>

			<div class="kosher-poll-analytics__ranges">
				<?php foreach ( $range_presets as $preset ) : ?>
					<?php
					$preset_start = gmdate( 'Y-m-d', strtotime( current_time( 'Y-m-d' ) . ' -' . ( $preset['days'] - 1 ) . ' days' ) );
					$preset_url   = kosher_get_poll_analytics_admin_url(
						$poll_id,
						array(
							'start_date' => $preset_start,
							'end_date'   => current_time( 'Y-m-d' ),
							'group'      => $preset['group'],
						)
					);
					$is_active    = $filters['start_date'] === $preset_start && $filters['end_date'] === current_time( 'Y-m-d' );
					?>
					<a class="kosher-poll-analytics__range<?php echo $is_active ? ' is-active' : ''; ?>" href="<?php echo esc_url( $preset_url ); ?>">
						<?php echo esc_html( $preset['label'] ); ?>
					</a>
				<?php endforeach; ?>
			</div>
		</form>

		<div class="kosher-poll-analytics__summary-band">
			<?php foreach ( $range_summary as $item ) : ?>
				<div class="kosher-poll-analytics__summary-card">
					<span><?php echo esc_html( $item['label'] ); ?></span>
					<strong><?php echo esc_html( $item['value'] ); ?></strong>
					<small><?php echo esc_html( $item['detail'] ); ?></small>
				</div>
			<?php endforeach; ?>
		</div>

		<div class="kosher-admin-stat-grid">
			<?php foreach ( $summary_cards as $card ) : ?>
				<?php
				$change      = kosher_get_poll_analytics_change_percentage( $card['value'], $card['previous'] );
				$change_tone = $change > 0 ? 'up' : ( $change < 0 ? 'down' : 'flat' );
				?>
				<div class="kosher-admin-stat">
					<div class="kosher-admin-stat__top">
						<span class="kosher-admin-stat__icon"><i class="bi <?php echo esc_attr( $card['icon'] ); ?>" aria-hidden="true"></i></span>
						<span class="kosher-admin-stat__label"><?php echo esc_html( $card['label'] ); ?></span>
					</div>
					<span class="kosher-admin-stat__value js-kosher-poll-analytics-counter" data-target="<?php echo esc_attr( $card['value'] ); ?>">0</span>
					<span class="kosher-admin-stat__change kosher-admin-stat__change--<?php echo esc_attr( $change_tone ); ?>">
						<?php echo esc_html( sprintf( '%s%.0f%% vs previous range', $change > 0 ? '+' : '', $change ) ); ?>
					</span>
				</div>
			<?php endforeach; ?>
		</div>

		<div class="kosher-analytics-insights">
			<?php foreach ( $insights as $insight ) : ?>
				<div class="kosher-analytics-insight">
					<div class="kosher-analytics-insight__icon"><i class="bi <?php echo esc_attr( $insight['icon'] ); ?>" aria-hidden="true"></i></div>
					<span class="kosher-analytics-insight__eyebrow"><?php echo esc_html( $insight['eyebrow'] ); ?></span>
					<strong class="kosher-analytics-insight__value"><?php echo esc_html( $insight['value'] ); ?></strong>
					<p class="kosher-analytics-insight__detail"><?php echo esc_html( $insight['detail'] ); ?></p>
				</div>
			<?php endforeach; ?>
		</div>

		<div class="kosher-analytics-dashboard">
			<div class="kosher-analytics-grid">
				<section class="kosher-analytics-panel kosher-analytics-panel--hero">
					<div class="kosher-analytics-panel__header">
						<div>
							<h2><?php esc_html_e( 'Vote Momentum', 'kosher' ); ?></h2>
							<p><?php esc_html_e( 'See how overall voting is trending, then compare that movement with the strongest answer choices in the current range.', 'kosher' ); ?></p>
						</div>
						<div id="kosher-poll-analytics-legend" class="kosher-analytics-legend"></div>
					</div>
					<div class="kosher-poll-analytics__panel-tip"><?php esc_html_e( 'Tip: click legend chips to isolate a line, then hover the chart to inspect each point in the selected range.', 'kosher' ); ?></div>
					<div id="kosher-poll-analytics-timeline-chart" class="kosher-analytics-chart"></div>
				</section>

				<section class="kosher-analytics-panel">
					<div class="kosher-analytics-panel__header">
						<div>
							<h2><?php esc_html_e( 'Option Mix', 'kosher' ); ?></h2>
							<p><?php esc_html_e( 'A clean snapshot of how the audience is distributing its votes across the current answer set.', 'kosher' ); ?></p>
						</div>
					</div>
					<div class="kosher-analytics-donut-wrap">
						<div id="kosher-poll-analytics-option-mix-chart" class="kosher-analytics-chart kosher-analytics-chart--donut"></div>
						<div class="kosher-analytics-donut-center">
							<span><?php echo esc_html( number_format_i18n( $totals['total_votes'] ) ); ?></span>
							<small><?php esc_html_e( 'Votes in range', 'kosher' ); ?></small>
						</div>
					</div>
					<div id="kosher-poll-analytics-option-mix-list" class="kosher-analytics-list"></div>
				</section>
			</div>

			<div class="kosher-analytics-grid">
				<section class="kosher-analytics-panel">
					<div class="kosher-analytics-panel__header">
						<div>
							<h2><?php esc_html_e( 'Option Performance', 'kosher' ); ?></h2>
							<p><?php esc_html_e( 'Compare each option’s turnout to quickly understand which answers are resonating most strongly.', 'kosher' ); ?></p>
						</div>
					</div>
					<div id="kosher-poll-analytics-option-bars-chart" class="kosher-analytics-chart kosher-analytics-chart--bars"></div>
				</section>

				<section class="kosher-analytics-panel">
					<div class="kosher-analytics-panel__header">
						<div>
							<h2><?php esc_html_e( 'Peak Voting Hours', 'kosher' ); ?></h2>
							<p><?php esc_html_e( 'Understand which hours are producing the strongest bursts of participation in this range.', 'kosher' ); ?></p>
						</div>
					</div>
					<div id="kosher-poll-analytics-peak-hours-chart" class="kosher-analytics-chart kosher-analytics-chart--bars"></div>
				</section>
			</div>

			<div class="kosher-analytics-grid">
				<section class="kosher-analytics-panel">
					<div class="kosher-analytics-panel__header">
						<div>
							<h2><?php esc_html_e( 'Latest Voters', 'kosher' ); ?></h2>
							<p><?php esc_html_e( 'The freshest people behind the poll, including the option they chose and when they cast the vote.', 'kosher' ); ?></p>
						</div>
					</div>
					<div class="kosher-poll-analytics__voters">
						<?php if ( ! empty( $recent_voters ) ) : ?>
							<?php foreach ( $recent_voters as $voter ) : ?>
								<div class="kosher-poll-analytics__voter">
									<?php if ( ! empty( $voter['avatar'] ) ) : ?>
										<img src="<?php echo esc_url( $voter['avatar'] ); ?>" alt="<?php echo esc_attr( $voter['name'] ); ?>" loading="lazy" />
									<?php endif; ?>
									<div>
										<strong><?php echo esc_html( $voter['name'] ); ?></strong>
										<span><?php echo esc_html( $voter['option_label'] ); ?></span>
										<?php if ( ! empty( $voter['email'] ) ) : ?>
											<a class="kosher-poll-analytics__voter-email" href="mailto:<?php echo esc_attr( $voter['email'] ); ?>"><?php echo esc_html( $voter['email'] ); ?></a>
										<?php endif; ?>
									</div>
									<div class="kosher-poll-analytics__voter-meta">
										<small><?php echo esc_html( $voter['voted_at'] ); ?></small>
										<?php if ( ! empty( $voter['profile'] ) ) : ?>
											<a href="<?php echo esc_url( $voter['profile'] ); ?>" target="_blank" rel="noreferrer"><?php esc_html_e( 'Profile', 'kosher' ); ?></a>
										<?php endif; ?>
									</div>
								</div>
							<?php endforeach; ?>
						<?php else : ?>
							<div class="kosher-analytics-empty"><?php esc_html_e( 'No voters in this range yet.', 'kosher' ); ?></div>
						<?php endif; ?>
					</div>
				</section>

				<section class="kosher-analytics-panel kosher-admin-table">
					<div class="kosher-analytics-panel__header">
						<div>
							<h2><?php esc_html_e( 'Answer Table', 'kosher' ); ?></h2>
							<p><?php esc_html_e( 'A direct breakdown of votes, share, and the last response captured for each option.', 'kosher' ); ?></p>
						</div>
					</div>
					<table class="widefat striped">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Option', 'kosher' ); ?></th>
								<th><?php esc_html_e( 'Votes', 'kosher' ); ?></th>
								<th><?php esc_html_e( 'Share', 'kosher' ); ?></th>
								<th><?php esc_html_e( 'Latest Vote', 'kosher' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php if ( ! empty( $option_totals ) ) : ?>
								<?php foreach ( $option_totals as $option_total ) : ?>
									<?php $share = $totals['total_votes'] ? ( $option_total['votes'] / $totals['total_votes'] ) * 100 : 0; ?>
									<tr>
										<td><?php echo esc_html( $option_total['label'] ); ?></td>
										<td><?php echo esc_html( number_format_i18n( $option_total['votes'] ) ); ?></td>
										<td><?php echo esc_html( number_format_i18n( $share, 1 ) ); ?>%</td>
										<td><?php echo esc_html( $option_total['latest_vote'] ? mysql2date( 'M j, Y g:i a', $option_total['latest_vote'] ) : '—' ); ?></td>
									</tr>
								<?php endforeach; ?>
							<?php else : ?>
								<tr>
									<td colspan="4"><?php esc_html_e( 'No option performance data is available for this range yet.', 'kosher' ); ?></td>
								</tr>
							<?php endif; ?>
						</tbody>
					</table>
				</section>
			</div>
		</div>
	</div>
	<script>
		window.kosherPollAnalyticsDashboard = <?php echo wp_json_encode(
			array(
				'timeline' => array(
					'labels'   => $timeline['labels'],
					'datasets' => $dashboard_datasets,
				),
				'optionMix'  => $option_mix,
				'optionBars' => $option_mix,
				'peakHours'  => $peak_hours_chart,
			)
		); ?>;
	</script>
	<?php
}
