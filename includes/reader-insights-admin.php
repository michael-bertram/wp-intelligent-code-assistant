<?php
/**
 * Dedicated Reader Insights admin screen.
 */


// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only display filters (range, post, snippet) on admin screens; nothing is changed by these requests.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register the unified Intelligent Code admin workspace.
 */
function intelligent_code_assistant_register_reader_insights_admin_page() {
	add_menu_page(
		__( 'Intelligent Code', 'intelligent-code-assistant' ),
		__( 'Intelligent Code', 'intelligent-code-assistant' ),
		'edit_posts',
		'intelligent-code-assistant',
		'intelligent_code_assistant_render_admin_overview',
		'none',
		80
	);

	add_submenu_page(
		'intelligent-code-assistant',
		__( 'Overview', 'intelligent-code-assistant' ),
		__( 'Overview', 'intelligent-code-assistant' ),
		'edit_posts',
		'intelligent-code-assistant',
		'intelligent_code_assistant_render_admin_overview'
	);

	add_submenu_page(
		'intelligent-code-assistant',
		__( 'Reader Insights', 'intelligent-code-assistant' ),
		__( 'Reader Insights', 'intelligent-code-assistant' ),
		'edit_posts',
		'intelligent-code-assistant-reader-insights',
		'intelligent_code_assistant_render_reader_insights_admin_page'
	);
}
add_action( 'admin_menu', 'intelligent_code_assistant_register_reader_insights_admin_page', 9 );

/**
 * Render the compact Intelligent Code brand used by analytics headers.
 */
function intelligent_code_assistant_render_admin_brand() {
	$logo_url = plugin_dir_url( dirname( __DIR__ ) . '/intelligent-code-assistant.php' ) . 'assets/intelligent-code-logo.png';
	?>
	<div class="ica-header-brand" aria-label="<?php esc_attr_e( 'Intelligent Code', 'intelligent-code-assistant' ); ?>">
		<img src="<?php echo esc_url( $logo_url ); ?>" alt="" aria-hidden="true" />
		<span><?php esc_html_e( 'Intelligent Code', 'intelligent-code-assistant' ); ?></span>
	</div>
	<?php
}

/** Keep the custom menu mark constrained on every wp-admin screen. */
function intelligent_code_assistant_admin_menu_brand_styles() {
	$logo_url = plugin_dir_url( dirname( __DIR__ ) . '/intelligent-code-assistant.php' ) . 'assets/intelligent-code-logo.png';
	?>
	<style>
		#adminmenu .toplevel_page_intelligent-code-assistant .wp-menu-image {
			background: none !important;
		}
		#adminmenu .toplevel_page_intelligent-code-assistant .wp-menu-image::before {
			content: "";
			display: block;
			width: 20px;
			height: 20px;
			margin: 7px 0 0 8px;
			padding: 0;
			background-color: currentColor;
			-webkit-mask: url('<?php echo esc_url( $logo_url ); ?>') center / contain no-repeat;
			mask: url('<?php echo esc_url( $logo_url ); ?>') center / contain no-repeat;
		}
	</style>
	<?php
}
add_action( 'admin_head', 'intelligent_code_assistant_admin_menu_brand_styles' );

/**
 * Render a small card wrapper heading used across the dashboard screens.
 *
 * @param string $title   Heading text.
 * @param string $action  Optional trusted HTML for a link on the right.
 */
function intelligent_code_assistant_render_card_heading( $title, $action = '' ) {
	?>
	<div class="ica-section-heading">
		<h2><?php echo esc_html( $title ); ?></h2>
		<?php echo wp_kses_post( $action ); ?>
	</div>
	<?php
}

/**
 * Render the Intelligent Code overview dashboard.
 */
function intelligent_code_assistant_render_admin_overview() {
	if ( ! current_user_can( 'edit_posts' ) ) {
		wp_die( esc_html__( 'You are not allowed to view Intelligent Code.', 'intelligent-code-assistant' ) );
	}

	$range     = intelligent_code_assistant_get_insights_range();
	$totals    = intelligent_code_assistant_get_event_totals( $range );
	$series    = intelligent_code_assistant_get_daily_series( $range );
	$articles  = intelligent_code_assistant_get_article_rows( $range, 5 );
	$questions = intelligent_code_assistant_get_top_questions( $range, 5 );
	$sources   = intelligent_code_assistant_get_question_sources( $range );
	$snippets  = intelligent_code_assistant_get_snippet_readiness( 5 );

	$snippets_url         = admin_url( 'edit.php?post_type=code_snippet' );
	$insights_url         = add_query_arg( array( 'page' => 'intelligent-code-assistant-reader-insights', 'range' => $range['key'] ), admin_url( 'admin.php' ) );
	$snippet_insights_url = add_query_arg( array( 'page' => 'intelligent-code-assistant-code-examples', 'range' => $range['key'] ), admin_url( 'admin.php' ) );

	$suggested_note = $sources['total'] > 0
		? sprintf(
			/* translators: %d: percentage of questions that used a suggestion. */
			__( '%d%% used a suggestion', 'intelligent-code-assistant' ),
			(int) round( ( $sources['suggested'] / $sources['total'] ) * 100 )
		)
		: '';
	?>
	<div class="wrap ica-insights-workspace ica-intelligent-code-overview">
		<section class="ica-overview-hero ica-overview-hero--compact">
			<div class="ica-overview-hero__brand">
				<img class="ica-overview-logo" src="<?php echo esc_url( plugin_dir_url( dirname( __DIR__ ) . '/intelligent-code-assistant.php' ) . 'assets/intelligent-code-logo.png' ); ?>" alt="" aria-hidden="true" />
				<div class="ica-overview-hero__copy">
					<span class="ica-eyebrow"><?php esc_html_e( 'INTELLIGENT CODE WORKSPACE', 'intelligent-code-assistant' ); ?></span>
					<h1><?php esc_html_e( 'How readers use your code', 'intelligent-code-assistant' ); ?></h1>
					<p><?php esc_html_e( 'A live view of copies, explanations and questions across your articles. Counts are actions, not unique readers.', 'intelligent-code-assistant' ); ?></p>
				</div>
			</div>
			<div class="ica-overview-hero__actions">
				<a class="button button-primary" href="<?php echo esc_url( $snippets_url ); ?>"><?php esc_html_e( 'Manage Code Snippets', 'intelligent-code-assistant' ); ?></a>
			</div>
		</section>

		<div class="ica-dash-toolbar">
			<?php intelligent_code_assistant_render_range_filter( array( 'page' => 'intelligent-code-assistant' ), $range ); ?>
			<span class="ica-dash-toolbar__label"><?php echo esc_html( $range['label'] ); ?></span>
		</div>

		<?php
		intelligent_code_assistant_render_stat_cards(
			array(
				array( 'label' => __( 'Interactions', 'intelligent-code-assistant' ), 'value' => $totals['total_interactions'] ),
				array( 'label' => __( 'Active articles', 'intelligent-code-assistant' ), 'value' => $totals['articles_with_activity'] ),
				array( 'label' => __( 'Reader questions', 'intelligent-code-assistant' ), 'value' => $totals['ask_question'], 'note' => $suggested_note ),
				array( 'label' => __( 'Code copies', 'intelligent-code-assistant' ), 'value' => $totals['copy_code'] ),
				array(
					'label' => __( 'Snippets with explanations', 'intelligent-code-assistant' ),
					'value' => $snippets['ready'] . ' / ' . $snippets['total'],
				),
			)
		);
		?>

		<section class="ica-card ica-insights-section">
			<?php intelligent_code_assistant_render_card_heading( __( 'Interactions over time', 'intelligent-code-assistant' ), '<span class="ica-section-count">' . esc_html( number_format_i18n( $series['total'] ) ) . '</span>' ); ?>
			<?php intelligent_code_assistant_render_trend_chart( $series ); ?>
		</section>

		<div class="ica-insights-grid">
			<section class="ica-card ica-insights-section">
				<?php intelligent_code_assistant_render_card_heading( __( 'Most active articles', 'intelligent-code-assistant' ), '<a class="ica-action-link" href="' . esc_url( $insights_url ) . '">' . esc_html__( 'All articles', 'intelligent-code-assistant' ) . ' &rarr;</a>' ); ?>
				<?php if ( $articles ) : ?>
					<ul class="ica-dash-list">
						<?php foreach ( $articles as $article ) : $post_id = absint( $article['post_id'] ); ?>
							<li>
								/* translators: %s, %d: values inserted into the message (names or counts). */
								<a href="<?php echo esc_url( add_query_arg( array( 'page' => 'intelligent-code-assistant-reader-insights', 'post_id' => $post_id, 'range' => $range['key'] ), admin_url( 'admin.php' ) ) ); ?>"><?php echo esc_html( get_the_title( $post_id ) ?: sprintf( /* translators: %d: post ID. */ __( 'Post #%d', 'intelligent-code-assistant' ), $post_id ) ); ?></a>
								<strong><?php echo esc_html( number_format_i18n( (int) $article['interactions'] ) ); ?></strong>
							</li>
						<?php endforeach; ?>
					</ul>
				<?php else : ?>
					<div class="ica-empty-state ica-empty-state--compact"><p><?php esc_html_e( 'No article activity in this period.', 'intelligent-code-assistant' ); ?></p></div>
				<?php endif; ?>
			</section>

			<section class="ica-card ica-insights-section">
				<?php intelligent_code_assistant_render_card_heading( __( 'Most asked questions', 'intelligent-code-assistant' ), '<a class="ica-action-link" href="' . esc_url( intelligent_code_assistant_get_export_url( 'questions', $range ) ) . '">' . esc_html__( 'Export CSV', 'intelligent-code-assistant' ) . '</a>' ); ?>
				<?php intelligent_code_assistant_render_question_list( $questions ); ?>
			</section>
		</div>

		<div class="ica-insights-grid">
			<section class="ica-card ica-insights-section">
				<?php intelligent_code_assistant_render_card_heading( __( 'Snippets needing an explanation', 'intelligent-code-assistant' ), '<a class="ica-action-link" href="' . esc_url( $snippets_url ) . '">' . esc_html__( 'All snippets', 'intelligent-code-assistant' ) . ' &rarr;</a>' ); ?>
				<?php if ( $snippets['missing'] ) : ?>
					<ul class="ica-dash-list">
						<?php foreach ( $snippets['missing'] as $snippet ) : ?>
							<li>
								<a href="<?php echo esc_url( get_edit_post_link( $snippet['id'] ) ); ?>"><?php echo esc_html( $snippet['title'] ); ?></a>
								<span class="ica-badge ica-badge--warn"><?php esc_html_e( 'Add explanation', 'intelligent-code-assistant' ); ?></span>
							</li>
						<?php endforeach; ?>
					</ul>
				<?php else : ?>
					<div class="ica-empty-state ica-empty-state--compact"><p><?php echo esc_html( $snippets['total'] ? __( 'Every snippet has an explanation. Nice work.', 'intelligent-code-assistant' ) : __( 'No Code Snippets yet.', 'intelligent-code-assistant' ) ); ?></p></div>
				<?php endif; ?>
			</section>

			<section class="ica-card ica-insights-section">
				<?php intelligent_code_assistant_render_card_heading( __( 'Explore', 'intelligent-code-assistant' ) ); ?>
				<div class="ica-dash-links">
					<a class="ica-dash-link" href="<?php echo esc_url( $insights_url ); ?>">
						<strong><?php esc_html_e( 'Reader Insights', 'intelligent-code-assistant' ); ?></strong>
						<span><?php esc_html_e( 'Interactions, questions and line explanations per article.', 'intelligent-code-assistant' ); ?></span>
					</a>
					<a class="ica-dash-link" href="<?php echo esc_url( $snippet_insights_url ); ?>">
						<strong><?php esc_html_e( 'Code Snippet Insights', 'intelligent-code-assistant' ); ?></strong>
						<span><?php esc_html_e( 'How each reusable snippet performs across articles.', 'intelligent-code-assistant' ); ?></span>
					</a>
				</div>
			</section>
		</div>
	</div>
	<?php
}

/**
 * Render the dedicated analytics workspace.
 */
function intelligent_code_assistant_render_reader_insights_admin_page() {
	if ( ! current_user_can( 'edit_posts' ) ) {
		wp_die( esc_html__( 'You are not allowed to view reader insights.', 'intelligent-code-assistant' ) );
	}

	$post_id = isset( $_GET['post_id'] ) ? absint( wp_unslash( $_GET['post_id'] ) ) : 0;

	if ( $post_id ) {
		intelligent_code_assistant_render_reader_insights_article( $post_id );
		return;
	}

	intelligent_code_assistant_render_reader_insights_overview();
}

/**
 * Render the all-articles overview.
 */
function intelligent_code_assistant_render_reader_insights_overview() {
	$range     = intelligent_code_assistant_get_insights_range();
	$totals    = intelligent_code_assistant_get_event_totals( $range );
	$series    = intelligent_code_assistant_get_daily_series( $range );
	$articles  = intelligent_code_assistant_get_article_rows( $range );
	$questions = intelligent_code_assistant_get_top_questions( $range, 8 );

	$breakdown = array(
		__( 'Code copies', 'intelligent-code-assistant' )       => $totals['copy_code'],
		__( 'Code explanations', 'intelligent-code-assistant' ) => $totals['explain_code'],
		__( 'Line explanations', 'intelligent-code-assistant' ) => $totals['explain_line'],
		__( 'Reader questions', 'intelligent-code-assistant' )  => $totals['ask_question'],
		__( 'Knowledge checks', 'intelligent-code-assistant' )  => $totals['knowledge_check'],
		__( 'Completion actions', 'intelligent-code-assistant' ) => $totals['mark_complete'],
	);
	$breakdown_max = max( 1, max( $breakdown ) );
	?>
	<div class="wrap ica-insights-workspace ica-reader-insights-overview">
		<header class="ica-page-header ica-page-header--overview ica-page-header--brand"><?php intelligent_code_assistant_render_admin_brand(); ?></header>
		<section class="ica-detail-intro ica-detail-intro--overview"><span class="ica-detail-kicker"><?php esc_html_e( 'Analytics', 'intelligent-code-assistant' ); ?></span><h1><?php esc_html_e( 'Reader Insights', 'intelligent-code-assistant' ); ?></h1></section>
		<p class="ica-page-intro"><?php esc_html_e( 'Explore reader interaction data across your intelligent code articles. These figures represent actions, not unique readers.', 'intelligent-code-assistant' ); ?></p>

		<div class="ica-dash-toolbar">
			<?php intelligent_code_assistant_render_range_filter( array( 'page' => 'intelligent-code-assistant-reader-insights' ), $range ); ?>
			<a class="button" href="<?php echo esc_url( intelligent_code_assistant_get_export_url( 'articles', $range ) ); ?>"><?php esc_html_e( 'Export articles CSV', 'intelligent-code-assistant' ); ?></a>
		</div>

		<?php
		intelligent_code_assistant_render_stat_cards(
			array(
				array( 'label' => __( 'Total interactions', 'intelligent-code-assistant' ), 'value' => $totals['total_interactions'] ),
				array( 'label' => __( 'Active articles', 'intelligent-code-assistant' ), 'value' => $totals['articles_with_activity'] ),
				array( 'label' => __( 'Reader questions', 'intelligent-code-assistant' ), 'value' => $totals['ask_question'] ),
				array( 'label' => __( 'Line explanations', 'intelligent-code-assistant' ), 'value' => $totals['explain_line'] ),
				array( 'label' => __( 'Knowledge checks', 'intelligent-code-assistant' ), 'value' => $totals['knowledge_check'] ),
			)
		);
		?>

		<section class="ica-card ica-insights-section">
			<?php intelligent_code_assistant_render_card_heading( __( 'Interactions over time', 'intelligent-code-assistant' ) ); ?>
			<?php intelligent_code_assistant_render_trend_chart( $series ); ?>
		</section>

		<div class="ica-insights-grid">
			<section class="ica-card ica-insights-section">
				<?php intelligent_code_assistant_render_card_heading( __( 'Interaction breakdown', 'intelligent-code-assistant' ) ); ?>
				<ul class="ica-dash-bars">
					<?php foreach ( $breakdown as $label => $value ) : ?>
						<li>
							<span><?php echo esc_html( $label ); ?></span>
							<div class="ica-dash-ranked__meter" aria-hidden="true"><span style="width:<?php echo esc_attr( $value ? max( 3, round( $value / $breakdown_max * 100 ) ) : 0 ); ?>%"></span></div>
							<strong><?php echo esc_html( number_format_i18n( $value ) ); ?></strong>
						</li>
					<?php endforeach; ?>
				</ul>
			</section>
			<section class="ica-card ica-insights-section">
				<?php intelligent_code_assistant_render_card_heading( __( 'Most asked questions', 'intelligent-code-assistant' ), '<a class="ica-action-link" href="' . esc_url( intelligent_code_assistant_get_export_url( 'questions', $range ) ) . '">' . esc_html__( 'Export CSV', 'intelligent-code-assistant' ) . '</a>' ); ?>
				<?php intelligent_code_assistant_render_question_list( $questions ); ?>
			</section>
		</div>

		<section class="ica-insights-section" aria-labelledby="ica-articles-heading">
			<div class="ica-section-heading"><h2 id="ica-articles-heading"><?php esc_html_e( 'Articles', 'intelligent-code-assistant' ); ?></h2><span class="ica-section-count"><?php echo esc_html( number_format_i18n( count( $articles ) ) ); ?></span></div>
			<?php if ( $articles ) : ?>
				<div class="ica-table-wrap"><table class="widefat striped ica-insights-table">
					<thead><tr>
						<th><?php esc_html_e( 'Article', 'intelligent-code-assistant' ); ?></th>
						<th><?php esc_html_e( 'Interactions', 'intelligent-code-assistant' ); ?></th>
						<th><?php esc_html_e( 'Questions', 'intelligent-code-assistant' ); ?></th>
						<th><?php esc_html_e( 'Line explains', 'intelligent-code-assistant' ); ?></th>
						<th><?php esc_html_e( 'Checks', 'intelligent-code-assistant' ); ?></th>
						<th><?php esc_html_e( 'Last activity', 'intelligent-code-assistant' ); ?></th>
						<th><?php esc_html_e( 'Actions', 'intelligent-code-assistant' ); ?></th>
					</tr></thead>
					<tbody>
					<?php foreach ( $articles as $article ) :
						$post_id    = absint( $article['post_id'] );
						/* translators: %s, %d: values inserted into the message (names or counts). */
						$title      = get_the_title( $post_id ) ?: sprintf( /* translators: %d: post ID. */ __( 'Post #%d', 'intelligent-code-assistant' ), $post_id );
						$detail_url = add_query_arg( array( 'page' => 'intelligent-code-assistant-reader-insights', 'post_id' => $post_id, 'range' => $range['key'] ), admin_url( 'admin.php' ) );
						?>
						<tr>
							<td><strong><?php echo esc_html( $title ); ?></strong></td>
							<td><?php echo esc_html( number_format_i18n( (int) $article['interactions'] ) ); ?></td>
							<td><?php echo esc_html( number_format_i18n( (int) $article['questions'] ) ); ?></td>
							<td><?php echo esc_html( number_format_i18n( (int) $article['explained_lines'] ) ); ?></td>
							<td><?php echo esc_html( number_format_i18n( (int) $article['knowledge_checks'] ) ); ?></td>
							<td><?php echo esc_html( $article['last_activity'] ? mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $article['last_activity'] ) : '—' ); ?></td>
							<td><a class="ica-action-link" href="<?php echo esc_url( $detail_url ); ?>"><?php esc_html_e( 'View insights', 'intelligent-code-assistant' ); ?></a></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table></div>
			<?php else : ?>
				<div class="ica-empty-state"><h2><?php esc_html_e( 'No reader activity in this period', 'intelligent-code-assistant' ); ?></h2><p><?php esc_html_e( 'Try a longer date range, or check back once readers have used the assistant.', 'intelligent-code-assistant' ); ?></p></div>
			<?php endif; ?>
		</section>
	</div>
	<?php
}

/**
 * Render detailed analytics for one article.
 *
 * @param int $post_id Post ID.
 */
function intelligent_code_assistant_render_reader_insights_article( $post_id ) {
	$post = get_post( $post_id );

	if ( ! $post || in_array( $post->post_status, array( 'trash', 'auto-draft' ), true ) || 'revision' === $post->post_type || ! current_user_can( 'edit_post', $post_id ) ) {
		wp_die( esc_html__( 'You are not allowed to view insights for this article.', 'intelligent-code-assistant' ) );
	}

	$range     = intelligent_code_assistant_get_insights_range();
	$summary   = intelligent_code_assistant_get_analytics_summary( $post_id, $range );
	$series    = intelligent_code_assistant_get_daily_series( $range, array( 'post_id' => $post_id ) );
	$questions = intelligent_code_assistant_get_top_questions( $range, 10, array( 'post_id' => $post_id ) );
	/* translators: %s, %d: values inserted into the message (names or counts). */
	$title     = get_the_title( $post_id ) ?: sprintf( /* translators: %d: post ID. */ __( 'Post #%d', 'intelligent-code-assistant' ), $post_id );
	$back_url  = add_query_arg( array( 'page' => 'intelligent-code-assistant-reader-insights', 'range' => $range['key'] ), admin_url( 'admin.php' ) );
	$edit_url  = get_edit_post_link( $post_id );
	$checks    = $summary['knowledgeChecks'];
	$rows      = array(
		__( 'Code copies', 'intelligent-code-assistant' )        => (int) $summary['events']['copy_code'],
		__( 'Code explanations', 'intelligent-code-assistant' )  => (int) $summary['events']['explain_code'],
		__( 'Line explanations', 'intelligent-code-assistant' )  => (int) $summary['events']['explain_line'],
		__( 'Reader questions', 'intelligent-code-assistant' )   => (int) $summary['events']['ask_question'],
		__( 'Knowledge checks', 'intelligent-code-assistant' )   => (int) $summary['events']['knowledge_check'],
		__( 'Completion actions', 'intelligent-code-assistant' ) => (int) $summary['events']['mark_complete'],
	);
	$rows_max = max( 1, max( $rows ) );
	?>
	<div class="wrap ica-insights-workspace ica-reader-insights-detail">
		<header class="ica-page-header ica-page-header--detail ica-page-header--banner">
			<nav class="ica-back-nav"><a href="<?php echo esc_url( $back_url ); ?>">&larr; <?php esc_html_e( 'Back to Reader Insights', 'intelligent-code-assistant' ); ?></a></nav>
			<div class="ica-header-summary"><?php if ( $edit_url ) : ?><a class="button" href="<?php echo esc_url( $edit_url ); ?>"><?php esc_html_e( 'Edit article', 'intelligent-code-assistant' ); ?></a><?php endif; ?></div>
		</header>
		<section class="ica-detail-intro"><span class="ica-detail-kicker"><?php esc_html_e( 'Article Insights', 'intelligent-code-assistant' ); ?></span><h1><?php echo esc_html( $title ); ?></h1><p><?php esc_html_e( 'Detailed reader interaction data for this article. These are recorded actions, not unique-reader metrics.', 'intelligent-code-assistant' ); ?></p></section>

		<div class="ica-dash-toolbar">
			<?php intelligent_code_assistant_render_range_filter( array( 'page' => 'intelligent-code-assistant-reader-insights', 'post_id' => $post_id ), $range ); ?>
		</div>

		<?php
		intelligent_code_assistant_render_stat_cards(
			array(
				array( 'label' => __( 'Total interactions', 'intelligent-code-assistant' ), 'value' => (int) $summary['totalInteractions'] ),
				array( 'label' => __( 'Reader questions', 'intelligent-code-assistant' ), 'value' => (int) $summary['events']['ask_question'] ),
				array( 'label' => __( 'Line explanations', 'intelligent-code-assistant' ), 'value' => (int) $summary['events']['explain_line'] ),
				array( 'label' => __( 'Knowledge checks', 'intelligent-code-assistant' ), 'value' => (int) $checks['attempts'] ),
				array( 'label' => __( 'Correct rate', 'intelligent-code-assistant' ), 'value' => (int) $checks['correctRate'] . '%' ),
			)
		);
		?>

		<section class="ica-card ica-insights-section">
			<?php intelligent_code_assistant_render_card_heading( __( 'Interactions over time', 'intelligent-code-assistant' ) ); ?>
			<?php intelligent_code_assistant_render_trend_chart( $series ); ?>
		</section>

		<div class="ica-insights-grid">
			<section class="ica-card ica-insights-section">
				<?php intelligent_code_assistant_render_card_heading( __( 'Interaction breakdown', 'intelligent-code-assistant' ) ); ?>
				<ul class="ica-dash-bars">
					<?php foreach ( $rows as $label => $value ) : ?>
						<li>
							<span><?php echo esc_html( $label ); ?></span>
							<div class="ica-dash-ranked__meter" aria-hidden="true"><span style="width:<?php echo esc_attr( $value ? max( 3, round( $value / $rows_max * 100 ) ) : 0 ); ?>%"></span></div>
							<strong><?php echo esc_html( number_format_i18n( $value ) ); ?></strong>
						</li>
					<?php endforeach; ?>
				</ul>
			</section>
			<section class="ica-card ica-insights-section">
				<?php intelligent_code_assistant_render_card_heading( __( 'Common reader questions', 'intelligent-code-assistant' ) ); ?>
				<?php intelligent_code_assistant_render_question_list( $questions ); ?>
			</section>
		</div>

		<section class="ica-insights-section">
			<div class="ica-section-heading"><h2><?php esc_html_e( 'Most active code blocks', 'intelligent-code-assistant' ); ?></h2></div>
			<?php if ( ! empty( $summary['blocks'] ) ) : ?>
				<div class="ica-table-wrap"><table class="widefat striped ica-insights-table">
					<thead><tr>
						<th><?php esc_html_e( 'Code block', 'intelligent-code-assistant' ); ?></th>
						<th><?php esc_html_e( 'Language', 'intelligent-code-assistant' ); ?></th>
						<th><?php esc_html_e( 'Interactions', 'intelligent-code-assistant' ); ?></th>
						<th><?php esc_html_e( 'Questions', 'intelligent-code-assistant' ); ?></th>
						<th><?php esc_html_e( 'Line explains', 'intelligent-code-assistant' ); ?></th>
					</tr></thead>
					<tbody>
					<?php foreach ( array_slice( $summary['blocks'], 0, 10 ) as $block ) : ?>
						<tr>
							<td><strong><?php echo esc_html( $block['filename'] ?: $block['blockId'] ); ?></strong><br><span class="ica-muted-text"><?php echo esc_html( $block['blockId'] ); ?></span></td>
							<td><?php echo esc_html( $block['language'] ?: '—' ); ?></td>
							<td><?php echo esc_html( (int) $block['interactions'] ); ?></td>
							<td><?php echo esc_html( (int) $block['events']['ask_question'] ); ?></td>
							<td><?php echo esc_html( (int) $block['events']['explain_line'] ); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table></div>
			<?php else : ?>
				<div class="ica-empty-state ica-empty-state--compact"><p><?php esc_html_e( 'No code block interactions in this period.', 'intelligent-code-assistant' ); ?></p></div>
			<?php endif; ?>
		</section>

		<div class="ica-insights-grid">
			<section class="ica-card ica-insights-section">
				<?php intelligent_code_assistant_render_card_heading( __( 'Most explained lines', 'intelligent-code-assistant' ) ); ?>
				<?php if ( ! empty( $summary['explainedLines'] ) ) : ?>
					<table class="widefat striped ica-insights-table ica-insights-table--compact"><tbody>
						<?php foreach ( array_slice( $summary['explainedLines'], 0, 10 ) as $line ) : ?>
							/* translators: %s, %d: values inserted into the message (names or counts). */
							<tr><td><?php echo esc_html( $line['blockId'] ); ?> · <?php printf( esc_html__( 'Line %d', 'intelligent-code-assistant' ), (int) $line['lineNumber'] ); ?></td><td class="ica-count-cell"><strong><?php echo esc_html( (int) $line['count'] ); ?></strong></td></tr>
						<?php endforeach; ?>
					</tbody></table>
				<?php else : ?>
					<div class="ica-empty-state ica-empty-state--compact"><p><?php esc_html_e( 'No line explanation activity in this period.', 'intelligent-code-assistant' ); ?></p></div>
				<?php endif; ?>
			</section>
			<section class="ica-card ica-insights-section">
				<?php intelligent_code_assistant_render_card_heading( __( 'Completion & knowledge checks', 'intelligent-code-assistant' ) ); ?>
				<table class="widefat striped ica-insights-table ica-insights-table--compact"><tbody>
					<tr><td><?php esc_html_e( 'Marked complete', 'intelligent-code-assistant' ); ?></td><td class="ica-count-cell"><strong><?php echo esc_html( (int) $summary['completionActions']['markedComplete'] ); ?></strong></td></tr>
					<tr><td><?php esc_html_e( 'Marked incomplete', 'intelligent-code-assistant' ); ?></td><td class="ica-count-cell"><strong><?php echo esc_html( (int) $summary['completionActions']['markedIncomplete'] ); ?></strong></td></tr>
					<tr><td><?php esc_html_e( 'Knowledge check: correct', 'intelligent-code-assistant' ); ?></td><td class="ica-count-cell"><strong><?php echo esc_html( (int) $checks['correct'] ); ?></strong></td></tr>
					<tr><td><?php esc_html_e( 'Knowledge check: incorrect', 'intelligent-code-assistant' ); ?></td><td class="ica-count-cell"><strong><?php echo esc_html( (int) $checks['incorrect'] ); ?></strong></td></tr>
				</tbody></table>
			</section>
		</div>

		<section class="ica-card ica-insights-section ica-ai-placeholder">
			<h2><?php esc_html_e( 'AI editorial insights', 'intelligent-code-assistant' ); ?></h2>
			<p><?php esc_html_e( 'This section will use the deterministic facts above as context for editorial analysis. AI interpretation will be added next.', 'intelligent-code-assistant' ); ?></p>
			<button class="button button-primary" type="button" disabled><?php esc_html_e( 'Generate AI insights', 'intelligent-code-assistant' ); ?></button>
		</section>
	</div>
	<?php
}
