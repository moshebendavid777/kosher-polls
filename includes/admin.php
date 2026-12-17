<?php
/**
 * Poll admin screens and native meta boxes.
 *
 * @package kosher
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Disable the block editor for polls.
 *
 * @param bool   $use_block_editor Whether the block editor should be used.
 * @param string $post_type        Current post type.
 * @return bool
 */
function kosher_disable_polls_block_editor( $use_block_editor, $post_type ) {
	if ( 'polls' === $post_type ) {
		return false;
	}

	return $use_block_editor;
}
add_filter( 'use_block_editor_for_post_type', 'kosher_disable_polls_block_editor', 10, 2 );

/**
 * Remove native editor features that do not add value to polls.
 *
 * @return void
 */
function kosher_disable_polls_editor_features() {
	remove_post_type_support( 'polls', 'editor' );
}
add_action( 'init', 'kosher_disable_polls_editor_features', 30 );

/**
 * Remove the legacy ACF metabox and clutter from poll edit screens.
 *
 * @return void
 */
function kosher_cleanup_polls_edit_screen() {
	remove_meta_box( 'acf-group_681cb147ba1f1', 'polls', 'normal' );
	remove_meta_box( 'postexcerpt', 'polls', 'normal' );
}
add_action( 'add_meta_boxes_polls', 'kosher_cleanup_polls_edit_screen', 5 );

/**
 * Whether the current admin screen is the poll editor or the poll analytics.
 *
 * @return string Either "editor", "analytics" or an empty string.
 */
function kosher_get_poll_screen() {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

	if ( ! $screen || 'polls' !== $screen->post_type ) {
		return '';
	}

	if ( 'post' === $screen->base ) {
		return 'editor';
	}

	return isset( $_GET['page'] ) && 'kosher-poll-analytics' === $_GET['page'] ? 'analytics' : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
}

/**
 * Mark the poll screens for the stylesheet.
 *
 * @param string $classes Body classes.
 * @return string
 */
function kosher_add_poll_screen_body_class( $classes ) {
	$screen = kosher_get_poll_screen();

	return $screen ? $classes . ' kosher-poll-screen kosher-poll-' . $screen . '-screen' : $classes;
}
add_filter( 'admin_body_class', 'kosher_add_poll_screen_body_class' );

/**
 * Render the poll editor. WordPress' title field and publish controls are moved into it by
 * polls-admin.js, so everything is saved by the normal post form.
 *
 * @param WP_Post $post Current poll post.
 * @return void
 */
function kosher_render_poll_editor( $post ) {
	if ( 'polls' !== $post->post_type ) {
		return;
	}

	$settings         = kosher_get_poll_settings( $post->ID );
	$context_types    = kosher_get_poll_context_types();
	$context_post     = kosher_get_poll_context_post( $post->ID );
	$is_new           = 'auto-draft' === $post->post_status;
	$state            = 'future' === $post->post_status ? 'scheduled' : kosher_get_poll_state( $post->ID );
	$state_label      = 'pending' === $post->post_status ? __( 'Pending review', 'kosher' ) : kosher_get_poll_state_label( $state );
	$poll_shortcode   = sprintf( '[kosher_poll id="%d"]', (int) $post->ID );
	$has_descriptions = (bool) array_filter( wp_list_pluck( $settings['options'], 'description' ) );
	$is_customized    = $settings['description'] || $settings['start'] || $settings['end'] || 'custom' !== $settings['context_type'];

	wp_nonce_field( 'kosher_save_poll_builder', 'kosher_poll_builder_nonce' );
	?>
	<div class="kp kp-editor">
		<header class="kp-header">
			<a class="kp-header__back" href="<?php echo esc_url( admin_url( 'edit.php?post_type=polls' ) ); ?>" aria-label="<?php esc_attr_e( 'Back to all polls', 'kosher' ); ?>" title="<?php esc_attr_e( 'Back to all polls', 'kosher' ); ?>"><i class="dashicons dashicons-arrow-left-alt2" aria-hidden="true"></i></a>
			<h1 class="kp-header__title js-kosher-poll-heading"><?php echo esc_html( $is_new || '' === $post->post_title ? __( 'New poll', 'kosher' ) : get_the_title( $post ) ); ?></h1>
			<span class="kp-badge" data-state="<?php echo esc_attr( $state ); ?>"><?php echo esc_html( $state_label ); ?></span>
			<div class="kp-header__actions">
				<span class="kp-header__state js-kosher-poll-state" role="status"></span>
				<button type="button" class="kp-button js-kosher-poll-save-draft" hidden></button>
				<button type="button" class="kp-button js-kosher-poll-publish-another" hidden></button>
				<button type="button" class="kp-button kp-button--primary js-kosher-poll-publish" hidden></button>
				<input type="hidden" name="kosher_poll_add_another" class="js-kosher-poll-add-another" value="" />
			</div>
		</header>

		<div class="kp-editor__layout">
			<section class="kp-card kp-editor__compose" aria-label="<?php esc_attr_e( 'Question and answers', 'kosher' ); ?>">
				<div class="kp-card__body">
					<div class="kp-field">
						<label class="kp-field__label" for="title"><?php esc_html_e( 'Question', 'kosher' ); ?></label>
						<div class="js-kosher-poll-title-slot"></div>
					</div>

					<div class="kp-field">
						<div class="kp-field__label">
							<label for="kosher-poll-answers"><?php esc_html_e( 'Answers', 'kosher' ); ?></label>
							<span class="kp-help js-kosher-poll-count" aria-live="polite"></span>
						</div>
						<textarea name="kosher_poll_answers" id="kosher-poll-answers" class="kp-answers js-kosher-poll-answers" rows="6" aria-describedby="kosher-poll-answers-help" placeholder="<?php echo esc_attr( __( 'Yes', 'kosher' ) . "\n" . __( 'Partial', 'kosher' ) . "\n" . __( 'No', 'kosher' ) ); ?>"><?php echo "\n" . esc_textarea( kosher_get_poll_options_text( $settings['options'] ) ); ?></textarea>
						<p class="kp-help" id="kosher-poll-answers-help"><?php esc_html_e( 'One answer per line. Paste them all at once if you like.', 'kosher' ); ?></p>
						<ul class="kp-notes js-kosher-poll-notes" aria-live="polite" hidden></ul>
					</div>

					<?php if ( $has_descriptions ) : ?>
						<label class="kp-switch">
							<span><?php esc_html_e( 'Remove the descriptions under the answers', 'kosher' ); ?></span>
							<input type="checkbox" role="switch" name="kosher_poll_clear_descriptions" class="js-kosher-poll-clear-descriptions" value="1" />
						</label>
					<?php endif; ?>
				</div>
			</section>

			<aside class="kp-editor__side">
				<section class="kp-card" aria-label="<?php esc_attr_e( 'Preview', 'kosher' ); ?>">
					<div class="kp-card__head">
						<h2><?php esc_html_e( 'Preview', 'kosher' ); ?></h2>
						<div class="kp-segments" role="group" aria-label="<?php esc_attr_e( 'Preview size', 'kosher' ); ?>">
							<button type="button" class="js-kosher-poll-device" data-width="1280" aria-pressed="true"><?php esc_html_e( 'Desktop', 'kosher' ); ?></button>
							<button type="button" class="js-kosher-poll-device" data-width="375" aria-pressed="false"><?php esc_html_e( 'Phone', 'kosher' ); ?></button>
						</div>
					</div>
					<p class="kp-help kp-preview__error js-kosher-poll-preview-error" role="status" hidden><?php esc_html_e( 'The preview could not load. You can still save the poll.', 'kosher' ); ?></p>
					<div class="kp-stage js-kosher-poll-stage">
						<iframe class="js-kosher-poll-frame" src="<?php echo esc_url( kosher_get_poll_preview_url() ); ?>" title="<?php esc_attr_e( 'Poll as visitors see it', 'kosher' ); ?>" scrolling="no"></iframe>
					</div>
				</section>

				<section class="kp-card kp-publishing" aria-label="<?php esc_attr_e( 'Publishing', 'kosher' ); ?>">
					<div class="kp-card__head"><h2><?php esc_html_e( 'Publishing', 'kosher' ); ?></h2></div>
					<div class="kp-card__body">
						<?php kosher_render_poll_voting_field( $post ); ?>
						<div class="js-kosher-poll-publish-slot"></div>
						<div class="js-kosher-poll-trash-slot"></div>
					</div>
				</section>

				<?php if ( ! $is_new ) : ?>
					<section class="kp-card" aria-label="<?php esc_attr_e( 'Shortcode', 'kosher' ); ?>">
						<div class="kp-card__head"><h2><?php esc_html_e( 'Shortcode', 'kosher' ); ?></h2></div>
						<div class="kp-card__body">
							<div class="kp-shortcode">
								<code><?php echo esc_html( $poll_shortcode ); ?></code>
								<button type="button" class="kp-button kp-button--small js-kosher-copy-poll-shortcode" data-copy-value="<?php echo esc_attr( $poll_shortcode ); ?>" data-copied="<?php esc_attr_e( 'Copied', 'kosher' ); ?>" aria-live="polite"><?php esc_html_e( 'Copy', 'kosher' ); ?></button>
							</div>
							<p class="kp-help"><?php esc_html_e( 'Shows this poll in any article or page.', 'kosher' ); ?></p>
						</div>
					</section>
				<?php endif; ?>
			</aside>

			<div class="kp-editor__more">
				<details class="kp-fold"<?php echo $is_customized ? ' open' : ''; ?>>
					<summary><strong><?php esc_html_e( 'Options', 'kosher' ); ?></strong><span><?php esc_html_e( 'Supporting text, dates, linked content, results', 'kosher' ); ?></span></summary>
					<div class="kp-card__body">
						<label class="kp-field">
							<span class="kp-field__label"><?php esc_html_e( 'Supporting text', 'kosher' ); ?></span>
							<textarea name="_kosher_poll_description" rows="2" class="js-kosher-poll-description"><?php echo "\n" . esc_textarea( $settings['description'] ); ?></textarea>
						</label>

						<div class="kp-columns">
							<label class="kp-field">
								<span class="kp-field__label"><?php esc_html_e( 'Voting starts', 'kosher' ); ?></span>
								<input type="datetime-local" name="_kosher_poll_start" class="js-kosher-poll-start" value="<?php echo esc_attr( kosher_get_poll_datetime_input_value( $settings['start'] ) ); ?>" />
							</label>
							<label class="kp-field">
								<span class="kp-field__label"><?php esc_html_e( 'Voting ends', 'kosher' ); ?></span>
								<input type="datetime-local" name="_kosher_poll_end" class="js-kosher-poll-end" value="<?php echo esc_attr( kosher_get_poll_datetime_input_value( $settings['end'] ) ); ?>" />
							</label>
						</div>

						<div class="kp-columns">
							<label class="kp-field">
								<span class="kp-field__label"><?php esc_html_e( 'About', 'kosher' ); ?></span>
								<select name="_kosher_poll_context_type" class="js-kosher-poll-context-type">
									<?php foreach ( $context_types as $value => $label ) : ?>
										<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $settings['context_type'], $value ); ?>><?php echo esc_html( $label ); ?></option>
									<?php endforeach; ?>
								</select>
							</label>
							<div class="kp-field js-kosher-poll-context-search-wrap"<?php echo 'custom' === $settings['context_type'] ? ' hidden' : ''; ?>>
								<label class="kp-field__label" for="kosher-poll-context-search"><?php esc_html_e( 'Linked content', 'kosher' ); ?></label>
								<input type="hidden" name="_kosher_poll_context_post_id" class="js-kosher-poll-context-post-id" value="<?php echo esc_attr( $settings['context_post_id'] ); ?>" />
								<input type="search" id="kosher-poll-context-search" class="js-kosher-poll-context-search" placeholder="<?php esc_attr_e( 'Search by title', 'kosher' ); ?>" value="<?php echo $context_post instanceof WP_Post ? esc_attr( get_the_title( $context_post ) ) : ''; ?>" />
								<div class="kp-results js-kosher-poll-search-results" hidden></div>
								<div class="kp-selection js-kosher-poll-selection"<?php echo $context_post instanceof WP_Post ? '' : ' hidden'; ?>>
									<span><strong><?php echo $context_post instanceof WP_Post ? esc_html( get_the_title( $context_post ) ) : ''; ?></strong></span>
									<button type="button" class="kp-link js-kosher-poll-clear-context"><?php esc_html_e( 'Clear', 'kosher' ); ?></button>
								</div>
							</div>
						</div>

						<label class="kp-switch">
							<span><?php esc_html_e( 'Hide results until visitors click “See results”', 'kosher' ); ?></span>
							<input type="checkbox" role="switch" name="_kosher_poll_hide_results_on_load" class="js-kosher-poll-hide-results" value="1" <?php checked( ! empty( $settings['hide_results_on_load'] ) ); ?> />
						</label>
						<label class="kp-switch">
							<span><?php esc_html_e( 'Show percentages only, without voter pictures and vote counts', 'kosher' ); ?></span>
							<input type="checkbox" role="switch" name="_kosher_poll_hide_meta_left" class="js-kosher-poll-hide-meta" value="1" <?php checked( ! empty( $settings['hide_meta_left'] ) ); ?> />
						</label>
					</div>
				</details>

				<?php
				// A new poll has no votes to show.
				if ( ! $is_new ) {
					kosher_render_poll_votes_card( $post, $settings );
				}
				?>
				<div class="kp-extras js-kosher-poll-extras"></div>
			</div>
		</div>
	</div>
	<?php
}
add_action( 'edit_form_top', 'kosher_render_poll_editor' );

/**
 * Render the votes of each answer, with the voters folded under it.
 *
 * @param WP_Post              $post     Current poll post.
 * @param array<string, mixed> $settings Poll settings.
 * @return void
 */
function kosher_render_poll_votes_card( $post, $settings ) {
	$results = kosher_get_poll_results_bundle( $post->ID );
	?>
	<section class="kp-card" aria-label="<?php esc_attr_e( 'Votes', 'kosher' ); ?>">
		<div class="kp-card__head">
			<h2><?php esc_html_e( 'Votes', 'kosher' ); ?></h2>
			<span class="kp-count"><?php echo esc_html( number_format_i18n( $results['total'] ) ); ?></span>
			<div class="kp-card__tools">
				<a href="<?php echo esc_url( kosher_get_poll_analytics_admin_url( $post->ID ) ); ?>"><?php esc_html_e( 'Analytics', 'kosher' ); ?></a>
				<a href="<?php echo esc_url( kosher_get_poll_export_url( $post->ID ) ); ?>" title="<?php echo esc_attr( kosher_get_poll_export_note( $post->ID ) ); ?>"><?php esc_html_e( 'Export CSV', 'kosher' ); ?></a>
			</div>
		</div>
		<div class="kp-votes">
			<?php
			foreach ( $settings['options'] as $option ) :
				$count   = isset( $results['counts'][ $option['id'] ] ) ? (int) $results['counts'][ $option['id'] ] : 0;
				$percent = $count ? max( 1, (int) round( ( $count / $results['total'] ) * 100 ) ) : 0;
				$voters  = isset( $results['voters'][ $option['id'] ] ) ? $results['voters'][ $option['id'] ] : array();
				$row     = sprintf(
					'<span>%1$s</span><span class="kp-bar" aria-hidden="true"><span style="width:%2$d%%"></span></span><span class="kp-vote__count">%3$s</span><span class="kp-vote__percent">%2$d%%</span>',
					esc_html( $option['label'] ),
					$percent,
					/* translators: %s: number of votes. */
					esc_html( sprintf( _n( '%s vote', '%s votes', $count, 'kosher' ), number_format_i18n( $count ) ) )
				);

				// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- $row is escaped above.
				if ( ! $voters ) {
					echo '<div class="kp-vote"><div class="kp-vote__row">' . $row . '</div></div>';
					continue;
				}
				?>
				<details class="kp-vote js-kosher-poll-voters" data-page-size="20">
					<summary class="kp-vote__row"><?php echo $row; ?></summary>
					<?php // phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<div class="kp-vote__people">
						<?php foreach ( $voters as $voter ) : ?>
							<?php kosher_render_poll_person( $voter ); ?>
						<?php endforeach; ?>
						<?php if ( count( $voters ) > 20 ) : ?>
							<nav class="kp-pages" aria-label="<?php echo esc_attr( sprintf( __( '%s voters navigation', 'kosher' ), $option['label'] ) ); ?>">
								<button type="button" class="kp-button kp-button--small js-kosher-poll-voters-prev"><?php esc_html_e( 'Previous', 'kosher' ); ?></button>
								<span class="js-kosher-poll-voters-status"></span>
								<button type="button" class="kp-button kp-button--small js-kosher-poll-voters-next"><?php esc_html_e( 'Next', 'kosher' ); ?></button>
							</nav>
						<?php endif; ?>
					</div>
				</details>
			<?php endforeach; ?>
			<?php if ( empty( $settings['options'] ) ) : ?>
				<div class="kp-vote"><div class="kp-vote__row"><span class="kp-empty"><?php esc_html_e( 'Add answers to collect votes.', 'kosher' ); ?></span></div></div>
			<?php endif; ?>
		</div>
	</section>
	<?php
}

/**
 * Render one voter.
 *
 * @param array<string, mixed> $voter  Voter row.
 * @param string               $answer Answer they chose, when the list mixes answers.
 * @return void
 */
function kosher_render_poll_person( $voter, $answer = '' ) {
	?>
	<div class="kp-person js-kosher-poll-voter-item">
		<?php if ( ! empty( $voter['avatar'] ) ) : ?>
			<img src="<?php echo esc_url( $voter['avatar'] ); ?>" alt="" loading="lazy" />
		<?php else : ?>
			<span></span>
		<?php endif; ?>
		<div>
			<strong><?php echo esc_html( $voter['name'] ); ?></strong>
			<?php if ( ! empty( $voter['email'] ) ) : ?>
				<a href="mailto:<?php echo esc_attr( $voter['email'] ); ?>"><?php echo esc_html( $voter['email'] ); ?></a>
			<?php endif; ?>
		</div>
		<div class="kp-person__meta">
			<?php echo $answer ? esc_html( $answer ) . '<br>' : ''; ?>
			<?php echo esc_html( $voter['voted_at'] ); ?>
			<?php if ( ! empty( $voter['profile'] ) ) : ?>
				<a href="<?php echo esc_url( $voter['profile'] ); ?>" target="_blank" rel="noreferrer"><?php esc_html_e( 'View profile', 'kosher' ); ?></a>
			<?php endif; ?>
		</div>
	</div>
	<?php
}

/**
 * Say how final an export is.
 *
 * @param int $poll_id Poll ID.
 * @return string
 */
function kosher_get_poll_export_note( $poll_id ) {
	return 'closed' === kosher_get_poll_state( $poll_id )
		? __( 'The poll has closed. The votes of this report are final.', 'kosher' )
		: __( 'Users can change their votes while voting is open. This downloads the votes as they are now.', 'kosher' );
}

/**
 * Save poll builder data.
 *
 * @param int     $post_id Post ID.
 * @param WP_Post $post    Current post object.
 * @return void
 */
function kosher_save_poll_builder( $post_id, $post ) {
	if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) ) {
		return;
	}

	if ( ! $post instanceof WP_Post || 'polls' !== $post->post_type ) {
		return;
	}

	if ( empty( $_POST['kosher_poll_builder_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['kosher_poll_builder_nonce'] ) ), 'kosher_save_poll_builder' ) ) {
		return;
	}

	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}

	$keys         = kosher_get_poll_meta_keys();
	$description  = isset( $_POST['_kosher_poll_description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['_kosher_poll_description'] ) ) : '';
	$start        = isset( $_POST['_kosher_poll_start'] ) ? kosher_normalize_poll_datetime_value( wp_unslash( $_POST['_kosher_poll_start'] ) ) : '';
	$end          = isset( $_POST['_kosher_poll_end'] ) ? kosher_normalize_poll_datetime_value( wp_unslash( $_POST['_kosher_poll_end'] ) ) : '';
	$context_type = isset( $_POST['_kosher_poll_context_type'] ) ? sanitize_key( wp_unslash( $_POST['_kosher_poll_context_type'] ) ) : 'custom';
	$context_id   = isset( $_POST['_kosher_poll_context_post_id'] ) ? absint( $_POST['_kosher_poll_context_post_id'] ) : 0;
	$hide_meta_left       = ! empty( $_POST['_kosher_poll_hide_meta_left'] ) ? '1' : '';
	$hide_results_on_load = ! empty( $_POST['_kosher_poll_hide_results_on_load'] ) ? '1' : '';

	if ( ! isset( kosher_get_poll_context_types()[ $context_type ] ) ) {
		$context_type = 'custom';
	}

	if ( 'custom' === $context_type ) {
		$context_id = 0;
	}

	update_post_meta( $post_id, $keys['description'], $description );
	update_post_meta( $post_id, $keys['start'], $start );
	update_post_meta( $post_id, $keys['end'], $end );
	update_post_meta( $post_id, $keys['context_type'], $context_type );
	update_post_meta( $post_id, $keys['context_post_id'], $context_id );
	update_post_meta( $post_id, $keys['hide_meta_left'], $hide_meta_left );
	update_post_meta( $post_id, $keys['hide_results_on_load'], $hide_results_on_load );

	if ( isset( $_POST['kosher_poll_answers'] ) && is_string( $_POST['kosher_poll_answers'] ) ) {
		$options = kosher_get_poll_options_from_text( wp_unslash( $_POST['kosher_poll_answers'] ), kosher_get_poll_settings( $post_id )['options'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		if ( ! empty( $_POST['kosher_poll_clear_descriptions'] ) ) {
			$options = kosher_clear_poll_option_descriptions( $options );
		}

		update_post_meta( $post_id, $keys['options'], wp_slash( $options ) );
	}
}
add_action( 'save_post_polls', 'kosher_save_poll_builder', 10, 2 );

/**
 * Remove the description of every option.
 *
 * @param array<int, array<string, string>> $options Poll options.
 * @return array<int, array<string, string>>
 */
function kosher_clear_poll_option_descriptions( $options ) {
	foreach ( $options as $index => $option ) {
		$options[ $index ]['description'] = '';
	}

	return $options;
}

/**
 * After "Publish & add another", open a new empty poll.
 *
 * @param string $location Redirect address.
 * @param int    $post_id  Saved post ID.
 * @return string
 */
function kosher_redirect_to_new_poll( $location, $post_id ) {
	if ( 'polls' !== get_post_type( $post_id ) || empty( $_POST['kosher_poll_add_another'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
		return $location;
	}

	return add_query_arg( 'kosher_poll_added', (int) $post_id, admin_url( 'post-new.php?post_type=polls' ) );
}
add_filter( 'redirect_post_location', 'kosher_redirect_to_new_poll', 10, 2 );

/**
 * On the new poll screen, confirm the poll that was just saved.
 *
 * @return void
 */
function kosher_show_poll_added_notice() {
	$screen = get_current_screen();
	$poll   = isset( $_GET['kosher_poll_added'] ) ? get_post( absint( $_GET['kosher_poll_added'] ) ) : null; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

	if ( ! $screen || 'polls' !== $screen->id || 'add' !== $screen->action || ! $poll instanceof WP_Post || 'polls' !== $poll->post_type || ! current_user_can( 'edit_post', $poll->ID ) ) {
		return;
	}

	printf(
		'<div class="notice notice-success is-dismissible kosher-poll-notice"><p>%s <a href="%s">%s</a> <code>%s</code></p></div>',
		/* translators: 1: poll question, 2: post status such as Published. */
		esc_html( sprintf( __( '“%1$s” was saved (%2$s).', 'kosher' ), wp_specialchars_decode( $poll->post_title ), get_post_status_object( $poll->post_status )->label ) ),
		esc_url( get_edit_post_link( $poll->ID, 'raw' ) ),
		esc_html__( 'Edit it', 'kosher' ),
		esc_html( sprintf( '[kosher_poll id="%d"]', $poll->ID ) )
	);
}
add_action( 'admin_notices', 'kosher_show_poll_added_notice' );

/**
 * The title is the poll question.
 *
 * @param string  $text Placeholder.
 * @param WP_Post $post Current post.
 * @return string
 */
function kosher_set_poll_title_placeholder( $text, $post ) {
	return 'polls' === $post->post_type ? __( 'Type the poll question', 'kosher' ) : $text;
}
add_filter( 'enter_title_here', 'kosher_set_poll_title_placeholder', 10, 2 );

/**
 * Search related posts for the poll builder.
 *
 * @return void
 */
function kosher_ajax_search_poll_context_posts() {
	check_ajax_referer( 'kosher_poll_admin', 'nonce' );

	if ( ! current_user_can( 'edit_posts' ) ) {
		wp_send_json_error( array(), 403 );
	}

	$post_type = isset( $_GET['post_type'] ) ? sanitize_key( wp_unslash( $_GET['post_type'] ) ) : '';
	$search    = isset( $_GET['search'] ) ? sanitize_text_field( wp_unslash( $_GET['search'] ) ) : '';

	if ( ! in_array( $post_type, array( 'recipes', 'episodes', 'articles' ), true ) || strlen( $search ) < 2 ) {
		wp_send_json_success( array() );
	}

	$query = new WP_Query(
		array(
			'post_type'              => $post_type,
			'post_status'            => array( 'publish', 'draft', 'pending', 'future', 'private' ),
			'posts_per_page'         => 8,
			's'                      => $search,
			'orderby'                => 'date',
			'order'                  => 'DESC',
			'ignore_sticky_posts'    => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		)
	);

	$items = array_map(
		static function ( $item ) {
			return array(
				'id'     => (int) $item->ID,
				'title'  => html_entity_decode( get_the_title( $item ), ENT_QUOTES, 'UTF-8' ),
				'status' => ucfirst( $item->post_status ),
			);
		},
		$query->posts
	);

	wp_send_json_success( $items );
}
add_action( 'wp_ajax_kosher_search_poll_context_posts', 'kosher_ajax_search_poll_context_posts' );

/**
 * Enqueue what the poll editor and the poll analytics share.
 *
 * @return void
 */
function kosher_enqueue_poll_ui() {
	wp_enqueue_style(
		'kosher-polls-ui',
		KOSHER_POLLS_PLUGIN_URL . 'assets/css/polls-ui.css',
		array( 'dashicons' ),
		filemtime( KOSHER_POLLS_PLUGIN_DIR . 'assets/css/polls-ui.css' )
	);

	wp_enqueue_script(
		'kosher-polls-ui',
		KOSHER_POLLS_PLUGIN_URL . 'assets/js/polls-ui.js',
		array( 'jquery', 'common' ),
		filemtime( KOSHER_POLLS_PLUGIN_DIR . 'assets/js/polls-ui.js' ),
		true
	);

	wp_localize_script(
		'kosher-polls-ui',
		'kosherPollUi',
		array(
			'oneMessage' => __( '1 site message', 'kosher' ),
			/* translators: %d: number of messages. */
			'messages'   => __( '%d site messages', 'kosher' ),
		)
	);
}

/**
 * Enqueue poll builder assets.
 *
 * @param string $hook_suffix Current admin hook.
 * @return void
 */
function kosher_enqueue_poll_admin_assets( $hook_suffix ) {
	if ( ! in_array( $hook_suffix, array( 'post.php', 'post-new.php' ), true ) ) {
		return;
	}

	$screen = get_current_screen();

	if ( ! $screen || 'polls' !== $screen->post_type ) {
		return;
	}

	kosher_enqueue_poll_ui();

	wp_enqueue_style(
		'kosher-polls-admin',
		KOSHER_POLLS_PLUGIN_URL . 'assets/css/polls-admin.css',
		array( 'kosher-polls-ui' ),
		filemtime( KOSHER_POLLS_PLUGIN_DIR . 'assets/css/polls-admin.css' )
	);

	wp_enqueue_script(
		'kosher-polls-admin',
		KOSHER_POLLS_PLUGIN_URL . 'assets/js/polls-admin.js',
		array( 'kosher-polls-ui', 'post' ),
		filemtime( KOSHER_POLLS_PLUGIN_DIR . 'assets/js/polls-admin.js' ),
		true
	);

	$post = get_post();

	wp_localize_script(
		'kosher-polls-admin',
		'kosherPollAdmin',
		array(
			'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
			'nonce'       => wp_create_nonce( 'kosher_poll_admin' ),
			'isPublished' => $post instanceof WP_Post && in_array( $post->post_status, array( 'publish', 'private' ), true ),
			'messages'    => array(
				'noResults'       => __( 'No matching content found.', 'kosher' ),
				'clear'           => __( 'Clear', 'kosher' ),
				'oneAnswer'       => __( '1 answer', 'kosher' ),
				/* translators: %d: number of answers. */
				'answers'         => __( '%d answers', 'kosher' ),
				/* translators: %s: button label, such as Publish. */
				'addAnother'      => __( '%s & add another', 'kosher' ),
				'newPoll'         => __( 'New poll', 'kosher' ),
				'unsaved'         => __( 'Unsaved changes', 'kosher' ),
				'saving'          => __( 'Saving…', 'kosher' ),
				'missingQuestion' => __( 'Type the question first.', 'kosher' ),
				'missingAnswers'  => __( 'Add at least two answers.', 'kosher' ),
			),
		)
	);
}
add_action( 'admin_enqueue_scripts', 'kosher_enqueue_poll_admin_assets' );

/**
 * Add useful poll columns to the list table.
 *
 * @param array<string, string> $columns Existing columns.
 * @return array<string, string>
 */
function kosher_add_poll_columns( $columns ) {
	$columns['kosher_poll_status'] = __( 'Status', 'kosher' );
	$columns['kosher_poll_votes']  = __( 'Votes', 'kosher' );

	return $columns;
}
add_filter( 'manage_polls_posts_columns', 'kosher_add_poll_columns' );

/**
 * Render custom poll list table columns.
 *
 * @param string $column  Column key.
 * @param int    $post_id Post ID.
 * @return void
 */
function kosher_render_poll_columns( $column, $post_id ) {
	if ( 'kosher_poll_status' === $column ) {
		echo esc_html( kosher_get_poll_state_label( kosher_get_poll_state( $post_id ) ) );
		return;
	}

	if ( 'kosher_poll_votes' === $column ) {
		$results = kosher_get_poll_results_bundle( $post_id, false );
		echo esc_html( number_format_i18n( $results['total'] ) );
	}
}
add_action( 'manage_polls_posts_custom_column', 'kosher_render_poll_columns', 10, 2 );

/**
 * Voting status in the Publishing card, next to WordPress' own Draft and Published.
 *
 * @param WP_Post $post Current post.
 * @return void
 */
function kosher_render_poll_voting_field( $post ) {
	$is_closed = 'closed' === kosher_get_poll_state( $post->ID );
	$closed_at = (string) get_post_meta( $post->ID, '_kosher_poll_closed_at', true );
	?>
	<label class="kp-field">
		<span class="kp-field__label"><?php esc_html_e( 'Voting', 'kosher' ); ?></span>
		<select id="kosher-poll-voting" name="kosher_poll_voting">
			<option value="open" <?php selected( ! $is_closed ); ?>><?php esc_html_e( 'Open', 'kosher' ); ?></option>
			<option value="closed" <?php selected( $is_closed ); ?>><?php esc_html_e( 'Closed', 'kosher' ); ?></option>
		</select>
		<span class="kp-help">
			<?php
			if ( $is_closed && $closed_at ) {
				/* translators: %s: date. */
				echo esc_html( sprintf( __( 'Closed on %s. The votes are kept.', 'kosher' ), mysql2date( 'M j, Y g:i a', $closed_at ) ) );
			} elseif ( $is_closed ) {
				esc_html_e( 'Closed by its end date. Choose Open to remove that date and let people vote again.', 'kosher' );
			} else {
				esc_html_e( 'Closed takes the poll off the homepage and stops voting. The votes are kept.', 'kosher' );
			}
			?>
		</span>
	</label>
	<?php
}

/**
 * Save the voting status, after the poll's dates were saved.
 *
 * @param int $post_id Post ID.
 * @return void
 */
function kosher_save_poll_voting_field( $post_id ) {
	if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) || ! isset( $_POST['kosher_poll_voting'] ) ) {
		return;
	}

	if ( empty( $_POST['kosher_poll_builder_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['kosher_poll_builder_nonce'] ) ), 'kosher_save_poll_builder' ) || ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}

	$settings  = kosher_get_poll_settings( $post_id );
	$has_ended = ! empty( $settings['end'] ) && strtotime( $settings['end'] ) < current_time( 'timestamp' );
	$by_hand   = kosher_is_poll_closed_by_hand( $post_id );

	if ( 'closed' === sanitize_key( wp_unslash( $_POST['kosher_poll_voting'] ) ) ) {
		// The end date already closes it.
		if ( ! $has_ended || $by_hand ) {
			kosher_close_poll( $post_id );
		}
	} elseif ( $by_hand || $has_ended ) {
		kosher_reopen_poll( $post_id );
	}
}
add_action( 'save_post_polls', 'kosher_save_poll_voting_field', 20 );

/**
 * "Close voting" and "Reopen voting" under each poll in the list.
 *
 * @param array<string, string> $actions Row actions.
 * @param WP_Post               $post    Poll.
 * @return array<string, string>
 */
function kosher_add_poll_voting_row_action( $actions, $post ) {
	if ( 'polls' !== $post->post_type || 'publish' !== $post->post_status || ! current_user_can( 'edit_post', $post->ID ) ) {
		return $actions;
	}

	$action = 'closed' === kosher_get_poll_state( $post->ID ) ? 'reopen' : 'close';
	$url    = wp_nonce_url(
		add_query_arg(
			array(
				'action'  => 'kosher_poll_voting',
				'voting'  => $action,
				'poll_id' => $post->ID,
			),
			admin_url( 'admin-post.php' )
		),
		'kosher_poll_voting_' . $post->ID
	);

	$actions['kosher_poll_voting'] = sprintf( '<a href="%s">%s</a>', esc_url( $url ), 'close' === $action ? esc_html__( 'Close voting', 'kosher' ) : esc_html__( 'Reopen voting', 'kosher' ) );

	return $actions;
}
add_filter( 'post_row_actions', 'kosher_add_poll_voting_row_action', 10, 2 );

/**
 * Handle the row action.
 *
 * @return void
 */
function kosher_handle_poll_voting_action() {
	$poll_id = isset( $_GET['poll_id'] ) ? absint( $_GET['poll_id'] ) : 0;

	check_admin_referer( 'kosher_poll_voting_' . $poll_id );

	if ( 'polls' !== get_post_type( $poll_id ) || ! current_user_can( 'edit_post', $poll_id ) ) {
		wp_die( esc_html__( 'You are not allowed to change this poll.', 'kosher' ), 403 );
	}

	$voting = isset( $_GET['voting'] ) ? sanitize_key( wp_unslash( $_GET['voting'] ) ) : '';

	if ( 'close' === $voting ) {
		kosher_close_poll( $poll_id );
	} elseif ( 'reopen' === $voting ) {
		kosher_reopen_poll( $poll_id );
	}

	wp_safe_redirect( add_query_arg( 'kosher_poll_voting', 'reopen' === $voting ? 'open' : 'closed', admin_url( 'edit.php?post_type=polls' ) ) );
	exit;
}
add_action( 'admin_post_kosher_poll_voting', 'kosher_handle_poll_voting_action' );

/**
 * Confirm the change on the list screen.
 *
 * @return void
 */
function kosher_show_poll_voting_notice() {
	$screen = get_current_screen();
	$voting = isset( $_GET['kosher_poll_voting'] ) ? sanitize_key( wp_unslash( $_GET['kosher_poll_voting'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

	if ( ! $screen || 'edit-polls' !== $screen->id || ! in_array( $voting, array( 'open', 'closed' ), true ) ) {
		return;
	}

	printf( '<div class="notice notice-success is-dismissible"><p>%s</p></div>', 'open' === $voting ? esc_html__( 'Voting is open again.', 'kosher' ) : esc_html__( 'Voting is closed. The votes are kept.', 'kosher' ) );
}
add_action( 'admin_notices', 'kosher_show_poll_voting_notice' );

/**
 * Show "Closed" after the title in the list, as WordPress does for drafts.
 *
 * @param array<string, string> $states Post states.
 * @param WP_Post               $post   Post.
 * @return array<string, string>
 */
function kosher_add_closed_poll_state( $states, $post ) {
	if ( 'polls' === $post->post_type && 'closed' === kosher_get_poll_state( $post->ID ) ) {
		$states['kosher_poll_closed'] = __( 'Closed', 'kosher' );
	}

	return $states;
}
add_filter( 'display_post_states', 'kosher_add_closed_poll_state', 10, 2 );

/**
 * IDs of every closed poll, by hand or by end date.
 *
 * @return int[]
 */
function kosher_get_closed_poll_ids() {
	$ids = get_posts(
		array(
			'post_type'      => 'polls',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
		)
	);

	return array_values(
		array_filter(
			array_map( 'absint', $ids ),
			static function ( $poll_id ) {
				return 'closed' === kosher_get_poll_state( $poll_id );
			}
		)
	);
}

/**
 * A "Closed" tab next to Published and Draft.
 *
 * @param array<string, string> $views List views.
 * @return array<string, string>
 */
function kosher_add_closed_polls_view( $views ) {
	$count = count( kosher_get_closed_poll_ids() );

	if ( $count ) {
		$is_current      = ! empty( $_GET['kosher_closed'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$views['closed'] = sprintf( '<a href="%s"%s>%s <span class="count">(%s)</span></a>', esc_url( admin_url( 'edit.php?post_type=polls&kosher_closed=1' ) ), $is_current ? ' class="current" aria-current="page"' : '', esc_html__( 'Closed', 'kosher' ), esc_html( number_format_i18n( $count ) ) );
	}

	return $views;
}
add_filter( 'views_edit-polls', 'kosher_add_closed_polls_view' );

/**
 * Limit the list to closed polls on the "Closed" tab.
 *
 * @param WP_Query $query Query.
 * @return void
 */
function kosher_filter_closed_polls_list( $query ) {
	if ( ! is_admin() || ! $query->is_main_query() || 'polls' !== $query->get( 'post_type' ) || empty( $_GET['kosher_closed'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return;
	}

	$query->set( 'post__in', kosher_get_closed_poll_ids() ?: array( 0 ) );
}
add_action( 'pre_get_posts', 'kosher_filter_closed_polls_list' );
