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
 * Register poll metaboxes.
 *
 * @return void
 */
function kosher_register_poll_metaboxes() {
	add_meta_box(
		'kosher-poll-builder',
		__( 'Poll Builder', 'kosher' ),
		'kosher_render_poll_builder_metabox',
		'polls',
		'normal',
		'high'
	);

	add_meta_box(
		'kosher-poll-analytics',
		__( 'Analytics Studio', 'kosher' ),
		'kosher_render_poll_analytics_metabox',
		'polls',
		'side',
		'high'
	);

	add_meta_box(
		'kosher-poll-voters',
		__( 'Vote Analytics', 'kosher' ),
		'kosher_render_poll_voters_metabox',
		'polls',
		'normal',
		'default'
	);
}
add_action( 'add_meta_boxes_polls', 'kosher_register_poll_metaboxes' );

/**
 * Render the poll builder metabox.
 *
 * @param WP_Post $post Current poll post.
 * @return void
 */
function kosher_render_poll_builder_metabox( $post ) {
	$settings      = kosher_get_poll_settings( $post->ID );
	$context_types = kosher_get_poll_context_types();
	$context_post  = kosher_get_poll_context_post( $post->ID );
	$results       = kosher_get_poll_results_bundle( $post->ID, false );
	$state         = kosher_get_poll_state( $post->ID );
	$analytics_url = function_exists( 'kosher_get_poll_analytics_admin_url' ) ? kosher_get_poll_analytics_admin_url( $post->ID ) : '';
	$option_count  = count( $settings['options'] );
	$linked_label  = $context_post instanceof WP_Post ? get_the_title( $context_post ) : __( 'No linked content yet', 'kosher' );
	$has_title     = '' !== trim( (string) get_the_title( $post ) );
	$check_count   = 0;

	$check_count += $has_title ? 1 : 0;
	$check_count += $option_count >= 2 ? 1 : 0;
	$check_count += ! empty( $settings['description'] ) ? 1 : 0;
	$check_count += ( 'custom' === $settings['context_type'] || $context_post instanceof WP_Post ) ? 1 : 0;

	$launch_score = (int) round( ( $check_count / 4 ) * 100 );
	$start_label  = $settings['start'] ? wp_date( 'M j, Y g:i a', strtotime( $settings['start'] ) ) : __( 'Publish when ready', 'kosher' );
	$end_label    = $settings['end'] ? wp_date( 'M j, Y g:i a', strtotime( $settings['end'] ) ) : __( 'No end date yet', 'kosher' );
	$analytics_label = $analytics_url ? __( 'Open full analytics dashboard', 'kosher' ) : __( 'Save this poll to unlock its analytics dashboard.', 'kosher' );
	$poll_shortcode = sprintf( '[kosher_poll id="%d"]', (int) $post->ID );
	$export_url     = function_exists( 'kosher_get_poll_export_url' ) ? kosher_get_poll_export_url( $post->ID ) : '';
	$export_disclaimer = 'closed' === $state
		? __( 'The poll has closed. The votes of this report are final.', 'kosher' )
		: __( 'Users can change their votes at any time while voting is open. What you are downloading is the current votes of the users.', 'kosher' );

	wp_nonce_field( 'kosher_save_poll_builder', 'kosher_poll_builder_nonce' );
	?>
	<div class="kosher-poll-admin">
		<div class="kosher-poll-admin__hero">
			<div class="kosher-poll-admin__hero-copy">
				<div class="kosher-poll-admin__hero-kicker">
					<span class="kosher-poll-admin__eyebrow"><?php esc_html_e( 'Native Poll Builder', 'kosher' ); ?></span>
					<button type="button" class="button button-secondary kosher-poll-admin__button js-kosher-start-poll-tour">
						<?php esc_html_e( 'Guide Tour', 'kosher' ); ?>
					</button>
				</div>
				<h2><?php esc_html_e( 'Build a polished community poll with a clear flow, faster setup, and live-ready answers.', 'kosher' ); ?></h2>
				<p><?php esc_html_e( 'Use the post title as the poll question, then shape the timing, related content, and answer set from one focused workspace. Drag cards to reorder, keep the preview in sync, and jump into analytics once voting begins.', 'kosher' ); ?></p>
			</div>
			<div class="kosher-poll-admin__hero-actions">
				<div class="kosher-poll-admin__hero-stats">
					<div class="kosher-poll-admin__hero-stat">
						<span><?php esc_html_e( 'Status', 'kosher' ); ?></span>
						<strong class="js-kosher-poll-preview-state"><?php echo esc_html( kosher_get_poll_state_label( $state ) ); ?></strong>
					</div>
					<div class="kosher-poll-admin__hero-stat">
						<span><?php esc_html_e( 'Options', 'kosher' ); ?></span>
						<strong class="js-kosher-poll-preview-option-count"><?php echo esc_html( number_format_i18n( $option_count ) ); ?></strong>
					</div>
					<div class="kosher-poll-admin__hero-stat">
						<span><?php esc_html_e( 'Votes', 'kosher' ); ?></span>
						<strong class="js-kosher-poll-preview-total"><?php echo esc_html( number_format_i18n( $results['total'] ) ); ?></strong>
					</div>
					<div class="kosher-poll-admin__hero-stat kosher-poll-admin__hero-stat--score">
						<span><?php esc_html_e( 'Launch Score', 'kosher' ); ?></span>
						<strong><span class="js-kosher-poll-health-score"><?php echo esc_html( number_format_i18n( $launch_score ) ); ?></span>%</strong>
					</div>
				</div>
				<?php if ( ! empty( $analytics_url ) ) : ?>
					<a class="button button-secondary button-large kosher-poll-admin__button" href="<?php echo esc_url( $analytics_url ); ?>">
						<?php esc_html_e( 'See Analytics', 'kosher' ); ?>
					</a>
				<?php else : ?>
					<span class="kosher-poll-admin__hero-note"><?php esc_html_e( 'Save the poll once to open its analytics page.', 'kosher' ); ?></span>
				<?php endif; ?>
			</div>
		</div>

		<div class="kosher-poll-admin__workflow">
			<div class="kosher-poll-admin__workflow-step is-active">
				<span>01</span>
				<strong><?php esc_html_e( 'Frame the question', 'kosher' ); ?></strong>
				<small><?php esc_html_e( 'Use the title and supporting copy to make the ask feel clear and editorial.', 'kosher' ); ?></small>
			</div>
			<div class="kosher-poll-admin__workflow-step">
				<span>02</span>
				<strong><?php esc_html_e( 'Shape the answers', 'kosher' ); ?></strong>
				<small><?php esc_html_e( 'Drop in starter sets, drag to reorder, and polish each option description.', 'kosher' ); ?></small>
			</div>
			<div class="kosher-poll-admin__workflow-step">
				<span>03</span>
				<strong><?php esc_html_e( 'Watch the response', 'kosher' ); ?></strong>
				<small><?php esc_html_e( 'Jump into the analytics studio for range comparisons, charts, and voter details.', 'kosher' ); ?></small>
			</div>
		</div>

		<div class="kosher-poll-admin__canvas">
			<div class="kosher-poll-admin__main">
				<div class="kosher-poll-admin__grid">
					<div class="kosher-poll-admin__section">
						<h3><?php esc_html_e( 'Poll Context', 'kosher' ); ?></h3>
						<label class="kosher-poll-admin__field">
							<span><?php esc_html_e( 'Supporting Copy', 'kosher' ); ?></span>
							<textarea name="_kosher_poll_description" rows="4" class="js-kosher-poll-description" placeholder="<?php esc_attr_e( 'Add a short explanation or framing sentence for this poll.', 'kosher' ); ?>"><?php echo esc_textarea( $settings['description'] ); ?></textarea>
						</label>

						<div class="kosher-poll-admin__row">
							<label class="kosher-poll-admin__field">
								<span><?php esc_html_e( 'Starts At', 'kosher' ); ?></span>
								<input type="datetime-local" name="_kosher_poll_start" class="js-kosher-poll-start" value="<?php echo esc_attr( kosher_get_poll_datetime_input_value( $settings['start'] ) ); ?>" />
							</label>
							<label class="kosher-poll-admin__field">
								<span><?php esc_html_e( 'Ends At', 'kosher' ); ?></span>
								<input type="datetime-local" name="_kosher_poll_end" class="js-kosher-poll-end" value="<?php echo esc_attr( kosher_get_poll_datetime_input_value( $settings['end'] ) ); ?>" />
							</label>
						</div>

						<div class="kosher-poll-admin__row">
							<label class="kosher-poll-admin__field">
								<span><?php esc_html_e( 'Poll Type', 'kosher' ); ?></span>
								<select name="_kosher_poll_context_type" class="js-kosher-poll-context-type">
									<?php foreach ( $context_types as $value => $label ) : ?>
										<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $settings['context_type'], $value ); ?>><?php echo esc_html( $label ); ?></option>
									<?php endforeach; ?>
								</select>
							</label>
						</div>

						<label class="kosher-poll-admin__toggle">
							<input type="checkbox" name="_kosher_poll_hide_meta_left" value="1" <?php checked( ! empty( $settings['hide_meta_left'] ) ); ?> />
							<span class="kosher-poll-admin__switch" aria-hidden="true"></span>
							<span class="kosher-poll-admin__toggle-copy">
								<strong><?php esc_html_e( 'Hide option meta details', 'kosher' ); ?></strong>
								<small><?php esc_html_e( 'Removes the avatars and vote-count label inside each option meta row, while keeping the percentage visible.', 'kosher' ); ?></small>
							</span>
						</label>

						<label class="kosher-poll-admin__toggle">
							<input type="checkbox" name="_kosher_poll_hide_results_on_load" value="1" <?php checked( ! empty( $settings['hide_results_on_load'] ) ); ?> />
							<span class="kosher-poll-admin__switch" aria-hidden="true"></span>
							<span class="kosher-poll-admin__toggle-copy">
								<strong><?php esc_html_e( 'Hide results on load', 'kosher' ); ?></strong>
								<small><?php esc_html_e( 'Hides percentages, result bars, vote counts, and avatars until visitors click the See results link.', 'kosher' ); ?></small>
							</span>
						</label>

						<div class="kosher-poll-admin__field js-kosher-poll-context-search-wrap"<?php echo 'custom' === $settings['context_type'] ? ' hidden' : ''; ?>>
							<span><?php esc_html_e( 'Linked Content', 'kosher' ); ?></span>
							<input type="hidden" name="_kosher_poll_context_post_id" class="js-kosher-poll-context-post-id" value="<?php echo esc_attr( $settings['context_post_id'] ); ?>" />
							<input
								type="search"
								class="js-kosher-poll-context-search"
								placeholder="<?php esc_attr_e( 'Search for the related post...', 'kosher' ); ?>"
								value="<?php echo $context_post instanceof WP_Post ? esc_attr( get_the_title( $context_post ) ) : ''; ?>"
							/>
							<div class="kosher-poll-admin__search-results js-kosher-poll-search-results" hidden></div>
							<div class="kosher-poll-admin__selection js-kosher-poll-selection"<?php echo $context_post instanceof WP_Post ? '' : ' hidden'; ?>>
								<div class="kosher-poll-admin__selection-copy">
									<strong><?php echo esc_html( $linked_label ); ?></strong>
									<small><?php echo $context_post instanceof WP_Post ? esc_html( ucfirst( $context_post->post_type ) ) : ''; ?></small>
								</div>
						<button type="button" class="button-link kosher-poll-admin__text-button js-kosher-poll-clear-context"><?php esc_html_e( 'Clear', 'kosher' ); ?></button>
							</div>
						</div>
					</div>

					<div class="kosher-poll-admin__section">
						<div class="kosher-poll-admin__section-head">
							<div>
								<h3><?php esc_html_e( 'Answer Options', 'kosher' ); ?></h3>
								<p><?php esc_html_e( 'Add at least two answer choices. Drag cards to control order and use short descriptions to make the frontend feel crisp and editorial.', 'kosher' ); ?></p>
							</div>
							<button type="button" class="button button-primary kosher-poll-admin__button kosher-poll-admin__button--primary js-kosher-add-poll-option"><?php esc_html_e( 'Add Option', 'kosher' ); ?></button>
						</div>

						<div class="kosher-poll-admin__template-bar">
							<div>
								<strong><?php esc_html_e( 'Quick Start Sets', 'kosher' ); ?></strong>
								<p><?php esc_html_e( 'Seed the builder with a ready-made answer pattern, then fine tune it with drag and drop.', 'kosher' ); ?></p>
							</div>
							<div class="kosher-poll-admin__template-buttons">
								<button type="button" class="button kosher-poll-admin__button js-kosher-poll-template" data-template="yes_no"><?php esc_html_e( 'Yes / No', 'kosher' ); ?></button>
								<button type="button" class="button kosher-poll-admin__button js-kosher-poll-template" data-template="three_way"><?php esc_html_e( '3 Choices', 'kosher' ); ?></button>
								<button type="button" class="button kosher-poll-admin__button js-kosher-poll-template" data-template="sentiment"><?php esc_html_e( 'Sentiment', 'kosher' ); ?></button>
							</div>
						</div>

						<div class="kosher-poll-admin__interaction-note">
							<strong><?php esc_html_e( 'Interactive Builder', 'kosher' ); ?></strong>
							<span><?php esc_html_e( 'Drag cards to reorder, duplicate a strong answer, and keep the live preview synced as you type.', 'kosher' ); ?></span>
						</div>

						<input type="hidden" name="_kosher_poll_options" id="kosher-poll-options-field" value="<?php echo esc_attr( wp_json_encode( $settings['options'] ) ); ?>" />
						<div class="kosher-poll-admin__options js-kosher-poll-options-list"></div>

						<script type="text/template" id="tmpl-kosher-poll-option-row">
							<div class="kosher-poll-admin__option" data-option-index="{{ data.index }}" data-option-id="{{ data.id }}">
								<div class="kosher-poll-admin__option-top">
									<div class="kosher-poll-admin__option-top-left">
										<button type="button" class="kosher-poll-admin__drag" aria-label="<?php esc_attr_e( 'Reorder option', 'kosher' ); ?>">
											<span></span><span></span><span></span><span></span>
										</button>
										<span class="kosher-poll-admin__option-order"><?php esc_html_e( 'Option', 'kosher' ); ?> {{ data.order }}</span>
										<div class="kosher-poll-admin__reorder-buttons">
											<button type="button" class="button-link kosher-poll-admin__text-button js-kosher-move-poll-option-up" aria-label="<?php esc_attr_e( 'Move option up', 'kosher' ); ?>"><?php esc_html_e( 'Up', 'kosher' ); ?></button>
											<button type="button" class="button-link kosher-poll-admin__text-button js-kosher-move-poll-option-down" aria-label="<?php esc_attr_e( 'Move option down', 'kosher' ); ?>"><?php esc_html_e( 'Down', 'kosher' ); ?></button>
										</div>
									</div>
									<div class="kosher-poll-admin__option-stats">
										<small>{{ data.votesLabel }}</small>
										<strong>{{ data.percent }}%</strong>
									</div>
								</div>
								<div class="kosher-poll-admin__option-row">
									<label class="kosher-poll-admin__field">
										<span><?php esc_html_e( 'Label', 'kosher' ); ?></span>
										<input type="text" class="js-kosher-poll-option-label" value="{{ data.label }}" placeholder="<?php esc_attr_e( 'Example: Absolutely, it is my go-to.', 'kosher' ); ?>" />
									</label>
									<div class="kosher-poll-admin__option-actions">
										<button type="button" class="button-link kosher-poll-admin__text-button js-kosher-duplicate-poll-option"><?php esc_html_e( 'Duplicate', 'kosher' ); ?></button>
										<button type="button" class="button-link-delete kosher-poll-admin__text-button kosher-poll-admin__text-button--danger js-kosher-remove-poll-option"><?php esc_html_e( 'Remove', 'kosher' ); ?></button>
									</div>
								</div>
								<label class="kosher-poll-admin__field">
									<span><?php esc_html_e( 'Optional Description', 'kosher' ); ?></span>
									<textarea class="js-kosher-poll-option-description" rows="3" placeholder="<?php esc_attr_e( 'Add supporting context for this answer choice.', 'kosher' ); ?>">{{ data.description }}</textarea>
								</label>
								<div class="kosher-poll-admin__option-meter">
									<span style="width: {{ data.percent }}%;"></span>
								</div>
							</div>
						</script>
					</div>
				</div>
			</div>

			<aside class="kosher-poll-admin__rail">
				<section class="kosher-poll-admin__health">
					<div class="kosher-poll-admin__health-score">
						<div>
							<span class="kosher-poll-admin__eyebrow"><?php esc_html_e( 'Builder Health', 'kosher' ); ?></span>
							<strong><span class="js-kosher-poll-health-score"><?php echo esc_html( number_format_i18n( $launch_score ) ); ?></span>% <?php esc_html_e( 'launch-ready', 'kosher' ); ?></strong>
						</div>
						<p class="js-kosher-poll-health-summary"><?php echo esc_html( $launch_score >= 100 ? __( 'The poll is ready for publishing and analytics tracking.', 'kosher' ) : __( 'A few details still need polishing before this poll feels complete.', 'kosher' ) ); ?></p>
					</div>
					<div class="kosher-poll-admin__health-meter">
						<span class="js-kosher-poll-health-meter" style="width: <?php echo esc_attr( $launch_score ); ?>%;"></span>
					</div>
				</section>

				<section class="kosher-poll-admin__preview">
					<div class="kosher-poll-admin__preview-head">
						<span class="kosher-poll-admin__eyebrow"><?php esc_html_e( 'Live Preview', 'kosher' ); ?></span>
						<strong><?php esc_html_e( 'How the poll is shaping up', 'kosher' ); ?></strong>
					</div>
					<div class="kosher-poll-admin__preview-card">
						<div class="kosher-poll-admin__preview-card-head">
							<span class="kosher-poll-admin__preview-state-pill js-kosher-poll-preview-state"><?php echo esc_html( kosher_get_poll_state_label( $state ) ); ?></span>
							<span class="kosher-poll-admin__preview-total-pill"><strong class="js-kosher-poll-preview-total"><?php echo esc_html( number_format_i18n( $results['total'] ) ); ?></strong> <?php esc_html_e( 'votes', 'kosher' ); ?></span>
						</div>
						<h4 class="js-kosher-poll-preview-title"><?php echo esc_html( get_the_title( $post ) ? get_the_title( $post ) : __( 'Untitled poll question', 'kosher' ) ); ?></h4>
						<p class="js-kosher-poll-preview-description"><?php echo esc_html( $settings['description'] ? $settings['description'] : __( 'Add supporting copy so voters understand what the poll is asking.', 'kosher' ) ); ?></p>
						<div class="kosher-poll-admin__preview-schedule">
							<div>
								<span><?php esc_html_e( 'Starts', 'kosher' ); ?></span>
								<strong class="js-kosher-poll-preview-start"><?php echo esc_html( $start_label ); ?></strong>
							</div>
							<div>
								<span><?php esc_html_e( 'Ends', 'kosher' ); ?></span>
								<strong class="js-kosher-poll-preview-end"><?php echo esc_html( $end_label ); ?></strong>
							</div>
						</div>
						<div class="kosher-poll-admin__preview-context">
							<span><?php esc_html_e( 'Linked context', 'kosher' ); ?></span>
							<strong class="js-kosher-poll-preview-context"><?php echo esc_html( $linked_label ); ?></strong>
						</div>
						<div class="kosher-poll-admin__preview-options js-kosher-poll-preview-options"></div>
					</div>
				</section>

				<section class="kosher-poll-admin__analytics-card">
					<div class="kosher-poll-admin__analytics-card-head">
						<span class="kosher-poll-admin__eyebrow"><?php esc_html_e( 'Analytics Studio', 'kosher' ); ?></span>
						<strong><?php esc_html_e( 'See Analytics', 'kosher' ); ?></strong>
					</div>
					<p><?php echo esc_html( $analytics_label ); ?></p>
					<?php if ( ! empty( $analytics_url ) ) : ?>
						<a class="button button-primary button-large kosher-poll-admin__button kosher-poll-admin__button--primary" href="<?php echo esc_url( $analytics_url ); ?>"><?php esc_html_e( 'See Analytics', 'kosher' ); ?></a>
					<?php else : ?>
						<span class="kosher-poll-admin__analytics-card-note"><?php esc_html_e( 'Publish or update the poll first, then the dedicated dashboard link will appear here.', 'kosher' ); ?></span>
					<?php endif; ?>
				</section>

				<section class="kosher-poll-admin__embed-card">
					<div class="kosher-poll-admin__embed-card-head">
						<span class="kosher-poll-admin__eyebrow"><?php esc_html_e( 'Embed & Export', 'kosher' ); ?></span>
						<strong><?php esc_html_e( 'Use one poll anywhere', 'kosher' ); ?></strong>
					</div>
					<p><?php esc_html_e( 'Paste this shortcode into any editor area to render this exact poll. Export gives admins totals and voter emails in one spreadsheet-ready CSV.', 'kosher' ); ?></p>
					<div class="kosher-poll-admin__shortcode-copy">
						<div class="kosher-poll-admin__shortcode-field">
							<span><?php esc_html_e( 'Single Poll Shortcode', 'kosher' ); ?></span>
							<code class="js-kosher-poll-shortcode-value"><?php echo esc_html( $poll_shortcode ); ?></code>
						</div>
						<button type="button" class="button button-secondary kosher-poll-admin__button js-kosher-copy-poll-shortcode" data-copy-value="<?php echo esc_attr( $poll_shortcode ); ?>">
							<?php esc_html_e( 'Copy', 'kosher' ); ?>
						</button>
					</div>
					<div class="kosher-poll-admin__copy-alert js-kosher-poll-copy-alert" role="status" aria-live="polite" hidden><?php esc_html_e( 'Copied.', 'kosher' ); ?></div>
					<p class="kosher-poll-admin__export-disclaimer"><?php echo esc_html( $export_disclaimer ); ?></p>
					<?php if ( ! empty( $export_url ) ) : ?>
						<a class="button button-secondary button-large kosher-poll-admin__button js-kosher-poll-export-votes" href="<?php echo esc_url( $export_url ); ?>">
							<?php esc_html_e( 'Export Votes CSV', 'kosher' ); ?>
						</a>
					<?php endif; ?>
				</section>

				<section class="kosher-poll-admin__guide">
					<div class="kosher-poll-admin__guide-card">
						<h4><?php esc_html_e( 'Launch Checklist', 'kosher' ); ?></h4>
						<ul class="kosher-poll-admin__guide-list">
							<li class="js-kosher-poll-check-options"><?php esc_html_e( 'At least two options are needed to publish with confidence.', 'kosher' ); ?></li>
							<li class="js-kosher-poll-check-title"><?php esc_html_e( 'Keep the title sharp so it reads cleanly as the question.', 'kosher' ); ?></li>
							<li class="js-kosher-poll-check-description"><?php esc_html_e( 'Add supporting copy so the audience knows the intent behind the vote.', 'kosher' ); ?></li>
							<li class="js-kosher-poll-check-context"><?php esc_html_e( 'Use linked content or keep it custom, but make the poll feel intentionally placed.', 'kosher' ); ?></li>
							<li><?php esc_html_e( 'Link a recipe, article, or episode when the poll is tied to content.', 'kosher' ); ?></li>
						</ul>
					</div>
				</section>
			</aside>
		</div>
	</div>
	<?php
}

/**
 * Render the poll analytics metabox.
 *
 * @param WP_Post $post Current poll post.
 * @return void
 */
function kosher_render_poll_analytics_metabox( $post ) {
	$results      = kosher_get_poll_results_bundle( $post->ID );
	$settings     = kosher_get_poll_settings( $post->ID );
	$state        = kosher_get_poll_state( $post->ID );
	$context_post = kosher_get_poll_context_post( $post->ID );
	$analytics_url = function_exists( 'kosher_get_poll_analytics_admin_url' ) ? kosher_get_poll_analytics_admin_url( $post->ID ) : '';
	$leading_option = '';

	if ( ! empty( $settings['options'] ) ) {
		$option_counts = array();

		foreach ( $settings['options'] as $option ) {
			$option_counts[ $option['id'] ] = isset( $results['counts'][ $option['id'] ] ) ? (int) $results['counts'][ $option['id'] ] : 0;
		}

		arsort( $option_counts );
		$leading_id = (string) key( $option_counts );

		foreach ( $settings['options'] as $option ) {
			if ( $option['id'] === $leading_id && ! empty( $option_counts[ $leading_id ] ) ) {
				$leading_option = $option['label'];
				break;
			}
		}
	}
	?>
	<div class="kosher-poll-admin-side">
		<div class="kosher-poll-admin-side__launch">
			<span class="kosher-poll-admin-side__eyebrow"><?php esc_html_e( 'Analytics Dashboard', 'kosher' ); ?></span>
			<h4><?php esc_html_e( 'See Analytics', 'kosher' ); ?></h4>
			<p><?php esc_html_e( 'Open the GA-style dashboard for vote momentum, answer performance, range comparisons, and voter activity.', 'kosher' ); ?></p>
			<?php if ( ! empty( $analytics_url ) ) : ?>
				<a class="button button-primary button-large kosher-poll-admin__button kosher-poll-admin__button--primary" href="<?php echo esc_url( $analytics_url ); ?>">
					<?php esc_html_e( 'See Analytics', 'kosher' ); ?>
				</a>
			<?php else : ?>
				<p class="kosher-poll-admin-side__empty-note"><?php esc_html_e( 'Save the poll first so WordPress can attach a dedicated analytics page to it.', 'kosher' ); ?></p>
			<?php endif; ?>
		</div>

		<div class="kosher-poll-admin-side__cards">
			<div class="kosher-poll-admin-side__card">
				<span><?php esc_html_e( 'Status', 'kosher' ); ?></span>
				<strong><?php echo esc_html( kosher_get_poll_state_label( $state ) ); ?></strong>
			</div>
			<div class="kosher-poll-admin-side__card">
				<span><?php esc_html_e( 'Votes', 'kosher' ); ?></span>
				<strong><?php echo esc_html( number_format_i18n( $results['total'] ) ); ?></strong>
			</div>
		</div>

		<div class="kosher-poll-admin-side__signal">
			<span><?php esc_html_e( 'Strongest Signal', 'kosher' ); ?></span>
			<strong><?php echo esc_html( $leading_option ? $leading_option : __( 'No option is leading yet', 'kosher' ) ); ?></strong>
			<small><?php echo esc_html( $results['total'] ? __( 'The separate analytics page compares this against previous ranges and activity spikes.', 'kosher' ) : __( 'Once votes begin arriving, the leading option and trend analysis will surface here.', 'kosher' ) ); ?></small>
		</div>

		<?php if ( $context_post instanceof WP_Post ) : ?>
			<div class="kosher-poll-admin-side__linked">
				<span><?php esc_html_e( 'Linked Content', 'kosher' ); ?></span>
				<a href="<?php echo esc_url( get_edit_post_link( $context_post->ID ) ); ?>"><?php echo esc_html( get_the_title( $context_post ) ); ?></a>
			</div>
		<?php endif; ?>

		<?php if ( ! empty( $settings['options'] ) ) : ?>
			<div class="kosher-poll-admin-side__breakdown">
				<h4><?php esc_html_e( 'Vote Breakdown', 'kosher' ); ?></h4>
				<?php foreach ( $settings['options'] as $option ) : ?>
					<?php
					$count   = isset( $results['counts'][ $option['id'] ] ) ? (int) $results['counts'][ $option['id'] ] : 0;
					$percent = ! empty( $results['total'] ) ? round( ( $count / $results['total'] ) * 100 ) : 0;
					?>
					<div class="kosher-poll-admin-side__option">
						<div class="kosher-poll-admin-side__option-head">
							<strong><?php echo esc_html( $option['label'] ); ?></strong>
							<span><?php echo esc_html( $percent ); ?>%</span>
						</div>
						<div class="kosher-poll-admin-side__option-bar"><span style="width: <?php echo esc_attr( $percent ); ?>%;"></span></div>
						<small><?php echo esc_html( sprintf( _n( '%s vote', '%s votes', $count, 'kosher' ), number_format_i18n( $count ) ) ); ?></small>
					</div>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
	</div>
	<?php
}

/**
 * Render the detailed voter analytics metabox.
 *
 * @param WP_Post $post Current poll post.
 * @return void
 */
function kosher_render_poll_voters_metabox( $post ) {
	$settings = kosher_get_poll_settings( $post->ID );
	$results  = kosher_get_poll_results_bundle( $post->ID );
	?>
	<div class="kosher-poll-voters-admin">
		<?php if ( empty( $settings['options'] ) ) : ?>
			<p><?php esc_html_e( 'Add answer options to start collecting vote analytics.', 'kosher' ); ?></p>
		<?php else : ?>
			<?php foreach ( $settings['options'] as $option ) : ?>
				<?php
				$count   = isset( $results['counts'][ $option['id'] ] ) ? (int) $results['counts'][ $option['id'] ] : 0;
				$percent = ! empty( $results['total'] ) ? round( ( $count / $results['total'] ) * 100 ) : 0;
				$voters  = isset( $results['voters'][ $option['id'] ] ) ? $results['voters'][ $option['id'] ] : array();
				?>
				<section class="kosher-poll-voters-admin__group">
					<div class="kosher-poll-voters-admin__head">
						<div>
							<h3><?php echo esc_html( $option['label'] ); ?></h3>
							<?php if ( ! empty( $option['description'] ) ) : ?>
								<p><?php echo esc_html( $option['description'] ); ?></p>
							<?php endif; ?>
						</div>
						<div class="kosher-poll-voters-admin__stat">
							<strong><?php echo esc_html( number_format_i18n( $count ) ); ?></strong>
							<span><?php echo esc_html( $percent ); ?>%</span>
						</div>
					</div>

					<div class="kosher-poll-voters-admin__bar"><span style="width: <?php echo esc_attr( $percent ); ?>%;"></span></div>

					<?php if ( ! empty( $voters ) ) : ?>
						<div class="kosher-poll-voters-admin__list js-kosher-poll-voters-list" data-page-size="20">
							<?php foreach ( $voters as $index => $voter ) : ?>
								<div class="kosher-poll-voters-admin__item js-kosher-poll-voter-item" data-voter-index="<?php echo esc_attr( $index ); ?>">
									<?php if ( ! empty( $voter['avatar'] ) ) : ?>
										<img src="<?php echo esc_url( $voter['avatar'] ); ?>" alt="<?php echo esc_attr( $voter['name'] ); ?>" loading="lazy" />
									<?php endif; ?>
									<div>
										<strong><?php echo esc_html( $voter['name'] ); ?></strong>
										<?php if ( ! empty( $voter['email'] ) ) : ?>
											<a class="kosher-poll-voters-admin__email" href="mailto:<?php echo esc_attr( $voter['email'] ); ?>"><?php echo esc_html( $voter['email'] ); ?></a>
										<?php endif; ?>
										<?php if ( ! empty( $voter['voted_at'] ) ) : ?>
											<small><?php echo esc_html( $voter['voted_at'] ); ?></small>
										<?php endif; ?>
									</div>
									<?php if ( ! empty( $voter['profile'] ) ) : ?>
										<a href="<?php echo esc_url( $voter['profile'] ); ?>" target="_blank" rel="noreferrer"><?php esc_html_e( 'View profile', 'kosher' ); ?></a>
									<?php endif; ?>
								</div>
							<?php endforeach; ?>
						</div>
						<?php if ( count( $voters ) > 20 ) : ?>
							<nav class="kosher-poll-voters-admin__pagination js-kosher-poll-voters-pagination" aria-label="<?php echo esc_attr( sprintf( __( '%s voters navigation', 'kosher' ), $option['label'] ) ); ?>">
								<button type="button" class="button kosher-poll-admin__button js-kosher-poll-voters-prev"><?php esc_html_e( 'Previous', 'kosher' ); ?></button>
								<span class="kosher-poll-voters-admin__pagination-status js-kosher-poll-voters-status"></span>
								<button type="button" class="button kosher-poll-admin__button js-kosher-poll-voters-next"><?php esc_html_e( 'Next', 'kosher' ); ?></button>
							</nav>
						<?php endif; ?>
					<?php else : ?>
						<p class="kosher-poll-voters-admin__empty"><?php esc_html_e( 'Nobody has voted for this option yet.', 'kosher' ); ?></p>
					<?php endif; ?>
				</section>
			<?php endforeach; ?>
		<?php endif; ?>
	</div>
	<?php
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
	$options              = isset( $_POST['_kosher_poll_options'] ) ? kosher_sanitize_poll_options( wp_unslash( $_POST['_kosher_poll_options'] ) ) : array();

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
	update_post_meta( $post_id, $keys['options'], $options );
}
add_action( 'save_post_polls', 'kosher_save_poll_builder', 10, 2 );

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
				'title'  => get_the_title( $item ),
				'status' => ucfirst( $item->post_status ),
			);
		},
		$query->posts
	);

	wp_send_json_success( $items );
}
add_action( 'wp_ajax_kosher_search_poll_context_posts', 'kosher_ajax_search_poll_context_posts' );

/**
 * Mark the current user's poll builder tour as seen.
 *
 * @return void
 */
function kosher_ajax_mark_poll_tour_seen() {
	check_ajax_referer( 'kosher_poll_admin', 'nonce' );

	if ( ! current_user_can( 'edit_posts' ) ) {
		wp_send_json_error( array(), 403 );
	}

	update_user_meta( get_current_user_id(), 'kosher_poll_builder_tour_seen', '1' );

	wp_send_json_success();
}
add_action( 'wp_ajax_kosher_mark_poll_tour_seen', 'kosher_ajax_mark_poll_tour_seen' );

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

	wp_enqueue_style(
		'kosher-polls-admin',
		KOSHER_POLLS_PLUGIN_URL . 'assets/css/polls-admin.css',
		array(),
		filemtime( KOSHER_POLLS_PLUGIN_DIR . 'assets/css/polls-admin.css' )
	);

	wp_enqueue_script(
		'kosher-polls-admin',
		KOSHER_POLLS_PLUGIN_URL . 'assets/js/polls-admin.js',
		array( 'jquery', 'jquery-ui-sortable', 'wp-util' ),
		filemtime( KOSHER_POLLS_PLUGIN_DIR . 'assets/js/polls-admin.js' ),
		true
	);

	$post_id      = isset( $_GET['post'] ) ? absint( wp_unslash( $_GET['post'] ) ) : 0;
	$results      = $post_id ? kosher_get_poll_results_bundle( $post_id, false ) : array(
		'counts' => array(),
		'total'  => 0,
	);
	$settings     = $post_id ? kosher_get_poll_settings( $post_id ) : array(
		'options' => array(),
	);
	$option_stats = array();

	if ( ! empty( $settings['options'] ) ) {
		foreach ( $settings['options'] as $option ) {
			$count         = isset( $results['counts'][ $option['id'] ] ) ? (int) $results['counts'][ $option['id'] ] : 0;
			$exact_percent = ! empty( $results['total'] ) ? ( $count / $results['total'] ) * 100 : 0;

			$option_stats[ $option['id'] ] = array(
				'count'      => $count,
				'countLabel' => sprintf( _n( '%s vote', '%s votes', $count, 'kosher' ), number_format_i18n( $count ) ),
				'percent'    => 0 === $count ? 0 : ( $exact_percent < 1 ? 1 : (int) round( $exact_percent ) ),
			);
		}
	}

	wp_localize_script(
		'kosher-polls-admin',
		'kosherPollAdmin',
		array(
			'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
			'nonce'       => wp_create_nonce( 'kosher_poll_admin' ),
			'optionStats' => $option_stats,
			'totalVotes'  => isset( $results['total'] ) ? (int) $results['total'] : 0,
			'analyticsUrl' => $post_id && function_exists( 'kosher_get_poll_analytics_admin_url' ) ? kosher_get_poll_analytics_admin_url( $post_id ) : '',
			'tour'        => array(
				'autoStart' => 'post-new.php' === $hook_suffix && ! get_user_meta( get_current_user_id(), 'kosher_poll_builder_tour_seen', true ),
				'steps'     => array(
					array(
						'selector' => '#title',
						'eyebrow'  => __( 'Step 1', 'kosher' ),
						'title'    => __( 'Start with the question', 'kosher' ),
						'body'     => __( 'The post title becomes the public poll question, so keep it sharp, specific, and easy to answer.', 'kosher' ),
					),
					array(
						'selector' => '.kosher-poll-admin__section',
						'eyebrow'  => __( 'Step 2', 'kosher' ),
						'title'    => __( 'Set the context', 'kosher' ),
						'body'     => __( 'Add supporting copy, timing, and optional related content so the poll feels intentionally placed.', 'kosher' ),
					),
					array(
						'selector' => '.kosher-poll-admin__template-bar',
						'eyebrow'  => __( 'Step 3', 'kosher' ),
						'title'    => __( 'Choose a preset', 'kosher' ),
						'body'     => __( 'Start fast with Yes / No, 3 Choices, or Sentiment when the poll follows a common answer pattern.', 'kosher' ),
					),
					array(
						'selector' => '.js-kosher-add-poll-option',
						'eyebrow'  => __( 'Step 4', 'kosher' ),
						'title'    => __( 'Or add your own option', 'kosher' ),
						'body'     => __( 'Click Add Option to create a custom answer. Each option can have its own label and supporting description.', 'kosher' ),
					),
					array(
						'selector' => '.js-kosher-poll-options-list',
						'eyebrow'  => __( 'Step 5', 'kosher' ),
						'title'    => __( 'Shape the answers', 'kosher' ),
						'body'     => __( 'Edit the option copy, duplicate strong answers, remove extras, and drag cards into the exact order voters should see.', 'kosher' ),
					),
					array(
						'selector' => '.kosher-poll-admin__preview',
						'eyebrow'  => __( 'Step 6', 'kosher' ),
						'title'    => __( 'Preview the experience', 'kosher' ),
						'body'     => __( 'The preview updates as you write, so you can catch unclear copy before publishing.', 'kosher' ),
					),
					array(
						'selector' => '.kosher-poll-admin__guide',
						'eyebrow'  => __( 'Step 7', 'kosher' ),
						'title'    => __( 'Use the launch checklist', 'kosher' ),
						'body'     => __( 'The checklist shows what still needs attention before the poll feels ready for publishing.', 'kosher' ),
					),
					array(
						'selector' => '#publish',
						'eyebrow'  => __( 'Step 8', 'kosher' ),
						'title'    => __( 'Click Publish', 'kosher' ),
						'body'     => __( 'When the question, context, and answer options are ready, click Publish to make the poll available for placement.', 'kosher' ),
					),
					array(
						'selector' => '.kosher-poll-admin__embed-card',
						'eyebrow'  => __( 'Step 9', 'kosher' ),
						'title'    => __( 'Place it with the shortcode', 'kosher' ),
						'body'     => __( 'Copy the single-poll shortcode and paste it into any post or page where this exact poll should appear.', 'kosher' ),
					),
					array(
						'selector' => '.kosher-poll-admin__analytics-card',
						'eyebrow'  => __( 'Step 10', 'kosher' ),
						'title'    => __( 'Open the analytics dashboard', 'kosher' ),
						'body'     => __( 'After saving, this dashboard link gives admins a focused view of vote momentum, option performance, voters, and exports.', 'kosher' ),
					),
					array(
						'selector' => '#kosher-poll-analytics',
						'eyebrow'  => __( 'Step 11', 'kosher' ),
						'title'    => __( 'Watch the response', 'kosher' ),
						'body'     => __( 'This sidebar panel gives a quick pulse: status, total votes, the strongest option, and a compact vote breakdown.', 'kosher' ),
					),
					array(
						'selector' => '.js-kosher-poll-export-votes',
						'eyebrow'  => __( 'Step 12', 'kosher' ),
						'title'    => __( 'Export reports when needed', 'kosher' ),
						'body'     => __( 'Return here whenever the editorial team needs a CSV with current totals, voter names, and voter emails.', 'kosher' ),
					),
					array(
						'selector' => '.js-kosher-start-poll-tour',
						'eyebrow'  => __( 'Step 13', 'kosher' ),
						'title'    => __( 'Replay this tour anytime', 'kosher' ),
						'body'     => __( 'Use Guide Tour whenever you want to revisit the poll creation steps. Click Finish when you are ready to build.', 'kosher' ),
					),
				),
			),
			'templates'   => array(
				'yes_no'   => array(
					array(
						'label'       => __( 'Yes', 'kosher' ),
						'description' => __( 'A clear positive answer for simple editorial polls.', 'kosher' ),
					),
					array(
						'label'       => __( 'No', 'kosher' ),
						'description' => __( 'A direct negative answer for quick community decisions.', 'kosher' ),
					),
				),
				'three_way' => array(
					array(
						'label'       => __( 'Absolutely', 'kosher' ),
						'description' => __( 'Strong enthusiasm or a confident yes.', 'kosher' ),
					),
					array(
						'label'       => __( 'Maybe', 'kosher' ),
						'description' => __( 'Interest is there, but the audience still needs context.', 'kosher' ),
					),
					array(
						'label'       => __( 'Not for me', 'kosher' ),
						'description' => __( 'A clean opt-out option that still feels editorial.', 'kosher' ),
					),
				),
				'sentiment' => array(
					array(
						'label'       => __( 'Love it', 'kosher' ),
						'description' => __( 'The audience feels strongly positive about this topic.', 'kosher' ),
					),
					array(
						'label'       => __( 'It is solid', 'kosher' ),
						'description' => __( 'A balanced middle lane for readers who like it but are not obsessed.', 'kosher' ),
					),
					array(
						'label'       => __( 'Still unsure', 'kosher' ),
						'description' => __( 'Useful for spotting uncertainty or hesitation in the audience.', 'kosher' ),
					),
				),
			),
			'messages' => array(
				'searchPlaceholder' => __( 'Search for the related post...', 'kosher' ),
				'noResults'         => __( 'No matching content found.', 'kosher' ),
				'untitledPoll'      => __( 'Untitled poll question', 'kosher' ),
				'emptyDescription'  => __( 'Add supporting copy so voters understand what the poll is asking.', 'kosher' ),
				'noLinkedContent'   => __( 'No linked content yet', 'kosher' ),
				'emptyOption'       => __( 'Untitled option', 'kosher' ),
				'readyState'        => __( 'Ready to launch', 'kosher' ),
				'draftState'        => __( 'Needs more setup', 'kosher' ),
				'noStart'           => __( 'Publish when ready', 'kosher' ),
				'noEnd'             => __( 'No end date yet', 'kosher' ),
				'healthReady'       => __( 'The poll is ready for publishing and analytics tracking.', 'kosher' ),
				'healthNeedsWork'   => __( 'A few details still need polishing before this poll feels complete.', 'kosher' ),
				'replaceTemplate'   => __( 'Replace the current options with this quick start set?', 'kosher' ),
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
