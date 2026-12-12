<?php
/**
 * Concept-level analytics and editorial insights for canonical Code Snippets.
 *
 * @package IntelligentCodeAssistant
 */


// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only display filters (range, post, snippet) on admin screens; nothing is changed by these requests.

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Queries target the plugin's own analytics table or core tables; table names come from $wpdb and every user-supplied value is passed through $wpdb->prepare() or cast with absint(). Results are live analytics and must not be cached.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Keep canonical Code Snippet blocks self-unlinked. */
function intelligent_code_assistant_normalize_canonical_code_example_block( $post_id, $post ) {
	if ( 'code_snippet' !== $post->post_type || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
		return;
	}
	$blocks = parse_blocks( $post->post_content );
	if ( 1 !== count( $blocks ) || 'ica/intelligent-code-assistant' !== ( $blocks[0]['blockName'] ?? '' ) || 0 === absint( $blocks[0]['attrs']['codeExampleId'] ?? 0 ) ) {
		return;
	}
	$blocks[0]['attrs']['codeExampleId'] = 0;
	remove_action( 'save_post_code_snippet', 'intelligent_code_assistant_normalize_canonical_code_example_block', 20 );
	wp_update_post( array( 'ID' => $post_id, 'post_content' => serialize_blocks( $blocks ) ) );
	add_action( 'save_post_code_snippet', 'intelligent_code_assistant_normalize_canonical_code_example_block', 20, 2 );
}

remove_action( 'save_post_code_snippet', 'intelligent_code_assistant_bind_canonical_code_example_block', 10 );
add_action( 'save_post_code_snippet', 'intelligent_code_assistant_normalize_canonical_code_example_block', 20, 2 );

/**
 * Check parsed blocks recursively for a reference to a canonical Code Snippet.
 *
 * @param array[] $blocks          Parsed blocks.
 * @param int     $code_example_id Canonical Code Snippet ID.
 * @return bool
 */
function intelligent_code_assistant_blocks_reference_code_example( $blocks, $code_example_id ) {
	foreach ( $blocks as $block ) {
		if (
			'ica/intelligent-code-assistant' === ( $block['blockName'] ?? '' ) &&
			$code_example_id === absint( $block['attrs']['codeExampleId'] ?? 0 )
		) {
			return true;
		}

		if (
			! empty( $block['innerBlocks'] ) &&
			intelligent_code_assistant_blocks_reference_code_example( $block['innerBlocks'], $code_example_id )
		) {
			return true;
		}
	}

	return false;
}

/**
 * Find published articles that reference a canonical Code Snippet.
 *
 * Analytics only tells us where readers have interacted. Reference counts must
 * come from article content so a snippet used in an article with zero activity
 * is still recognised by Code Snippet Insights.
 *
 * @param int $code_example_id Canonical Code Snippet ID.
 * @return int[]
 */
function intelligent_code_assistant_get_code_example_article_ids( $code_example_id ) {
	global $wpdb;

	$code_example_id = absint( $code_example_id );
	if ( ! $code_example_id ) {
		return array();
	}

	$public_post_types = get_post_types( array( 'public' => true ), 'names' );
	unset( $public_post_types['attachment'], $public_post_types['code_snippet'] );

	if ( ! $public_post_types ) {
		return array();
	}

	$post_type_placeholders = implode( ', ', array_fill( 0, count( $public_post_types ), '%s' ) );
	$like                   = '%"codeExampleId":' . $wpdb->esc_like( (string) $code_example_id ) . '%';
	$args                   = array_merge( array_values( $public_post_types ), array( 'publish', $like ) );
	$sql                    = "SELECT ID, post_content FROM {$wpdb->posts}
		WHERE post_type IN ({$post_type_placeholders})
		AND post_status = %s
		AND post_content LIKE %s";

	$candidates = $wpdb->get_results( $wpdb->prepare( $sql, $args ), ARRAY_A );
	$article_ids = array();

	foreach ( $candidates as $candidate ) {
		if ( intelligent_code_assistant_blocks_reference_code_example( parse_blocks( $candidate['post_content'] ), $code_example_id ) ) {
			$article_ids[] = absint( $candidate['ID'] );
		}
	}

	return array_values( array_unique( array_filter( $article_ids ) ) );
}

/** Build deterministic analytics for one semantic Code Snippet. */
function intelligent_code_assistant_get_code_example_analytics_summary( $code_example_id, $range = null ) {
	global $wpdb;
	$code_example_id = absint( $code_example_id );
	$table_name      = $wpdb->prefix . 'ica_analytics';
	$events          = array_fill_keys( array( 'copy_code', 'explain_code', 'explain_line', 'ask_question', 'knowledge_check', 'mark_complete' ), 0 );
	$summary         = array(
		'codeExampleId' => $code_example_id,
		'totalInteractions' => 0,
		'events' => $events,
		'articles' => array(),
		'explainedLines' => array(),
		'questions' => array(),
		'knowledgeChecks' => array( 'attempts' => 0, 'correct' => 0, 'incorrect' => 0, 'correctRate' => 0 ),
	);
	if ( ! $code_example_id || 'code_snippet' !== get_post_type( $code_example_id ) || in_array( get_post_status( $code_example_id ), array( 'trash', 'auto-draft' ), true ) ) {
		return $summary;
	}
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT analytics.post_id, analytics.block_id, analytics.event_type, analytics.metadata
			FROM {$table_name} AS analytics
			INNER JOIN {$wpdb->posts} AS article ON article.ID = analytics.post_id
			WHERE analytics.code_example_id = %d
				AND analytics.post_id > 0
				AND article.post_type <> 'revision'
				AND article.post_status NOT IN ('trash', 'auto-draft')",
			$code_example_id
		) . ( is_array( $range ) ? intelligent_code_assistant_range_sql( $range ) : '' ) . ' ORDER BY analytics.id ASC',
		ARRAY_A
	);
	$articles = array();
	$lines = array();
	$questions = array();
	foreach ( $rows as $row ) {
		$event = sanitize_key( $row['event_type'] ?? '' );
		if ( ! isset( $events[ $event ] ) ) { continue; }
		$summary['totalInteractions']++;
		$summary['events'][ $event ]++;
		$post_id = absint( $row['post_id'] ?? 0 );
		if ( $post_id ) {
			if ( ! isset( $articles[ $post_id ] ) ) {
				/* translators: %s, %d: values inserted into the message (names or counts). */
				$articles[ $post_id ] = array( 'postId' => $post_id, 'title' => get_the_title( $post_id ) ?: sprintf( __( 'Post #%d', 'intelligent-code-assistant' ), $post_id ), 'interactions' => 0, 'events' => $events );
			}
			$articles[ $post_id ]['interactions']++;
			$articles[ $post_id ]['events'][ $event ]++;
		}
		$metadata = json_decode( (string) ( $row['metadata'] ?? '' ), true );
		$metadata = is_array( $metadata ) ? $metadata : array();
		if ( 'explain_line' === $event && ! empty( $metadata['lineNumber'] ) ) {
			$line = absint( $metadata['lineNumber'] );
			if ( $line ) {
				if ( ! isset( $lines[ $line ] ) ) { $lines[ $line ] = array( 'lineNumber' => $line, 'count' => 0 ); }
				$lines[ $line ]['count']++;
			}
		}
		if ( 'ask_question' === $event && ! empty( $metadata['question'] ) ) {
			$question = trim( sanitize_textarea_field( $metadata['question'] ) );
			$key = strtolower( $question );
			if ( $question ) {
				if ( ! isset( $questions[ $key ] ) ) { $questions[ $key ] = array( 'question' => $question, 'count' => 0 ); }
				$questions[ $key ]['count']++;
			}
		}
		if ( 'knowledge_check' === $event ) {
			$summary['knowledgeChecks']['attempts']++;
			if ( ! empty( $metadata['correct'] ) ) { $summary['knowledgeChecks']['correct']++; } else { $summary['knowledgeChecks']['incorrect']++; }
		}
	}
	if ( $summary['knowledgeChecks']['attempts'] ) {
		$summary['knowledgeChecks']['correctRate'] = (int) round( ( $summary['knowledgeChecks']['correct'] / $summary['knowledgeChecks']['attempts'] ) * 100 );
	}
	// Include every published article that references this snippet, even when
	// that article has not generated an analytics event yet.
	foreach ( intelligent_code_assistant_get_code_example_article_ids( $code_example_id ) as $post_id ) {
		if ( ! isset( $articles[ $post_id ] ) ) {
			$articles[ $post_id ] = array(
				'postId'       => $post_id,
				/* translators: %s, %d: values inserted into the message (names or counts). */
				'title'        => get_the_title( $post_id ) ?: sprintf( __( 'Post #%d', 'intelligent-code-assistant' ), $post_id ),
				'interactions' => 0,
				'events'       => $events,
			);
		}
	}

	$summary['articles'] = array_values( $articles );
	$summary['explainedLines'] = array_values( $lines );
	$summary['questions'] = array_values( $questions );
	usort( $summary['articles'], static fn( $a, $b ) => $b['interactions'] <=> $a['interactions'] );
	usort( $summary['explainedLines'], static fn( $a, $b ) => $b['count'] <=> $a['count'] );
	usort( $summary['questions'], static fn( $a, $b ) => $b['count'] <=> $a['count'] );
	return $summary;
}

/** Register concept-level Reader Insights. */
function intelligent_code_assistant_register_code_example_insights_page() {
	add_submenu_page( 'intelligent-code-assistant', __( 'Code Snippet Insights', 'intelligent-code-assistant' ), __( 'Code Snippet Insights', 'intelligent-code-assistant' ), 'edit_posts', 'intelligent-code-assistant-code-examples', 'intelligent_code_assistant_render_code_example_insights_page' );
}
add_action( 'admin_menu', 'intelligent_code_assistant_register_code_example_insights_page', 20 );

/** Render the Code Snippet Insights overview. */
function intelligent_code_assistant_render_code_example_insights_page() {
	if ( ! current_user_can( 'edit_posts' ) ) { wp_die( esc_html__( 'You are not allowed to view reader insights.', 'intelligent-code-assistant' ) ); }
	$id = isset( $_GET['code_example_id'] ) ? absint( wp_unslash( $_GET['code_example_id'] ) ) : 0;
	if ( $id ) { intelligent_code_assistant_render_code_example_insights_detail( $id ); return; }
	global $wpdb;
	$table = $wpdb->prefix . 'ica_analytics';
	$range = intelligent_code_assistant_get_insights_range();
	$rows  = $wpdb->get_results(
		"SELECT analytics.code_example_id, COUNT(*) interactions,
			COUNT(DISTINCT analytics.post_id) articles,
			SUM(analytics.event_type = 'ask_question') questions,
			SUM(analytics.event_type = 'explain_line') line_explains,
			MAX(analytics.created_at) last_activity
		FROM {$table} AS analytics
		INNER JOIN {$wpdb->posts} AS snippet ON snippet.ID = analytics.code_example_id
		INNER JOIN {$wpdb->posts} AS article ON article.ID = analytics.post_id
		WHERE analytics.code_example_id > 0
			AND analytics.post_id > 0
			AND snippet.post_type = 'code_snippet'
			AND snippet.post_status NOT IN ('trash', 'auto-draft')
			AND article.post_type <> 'revision'
			AND article.post_status NOT IN ('trash', 'auto-draft')" . intelligent_code_assistant_range_sql( $range ) . '
		GROUP BY analytics.code_example_id
		ORDER BY interactions DESC',
		ARRAY_A
	); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

	$visible = array();
	foreach ( (array) $rows as $row ) {
		$eid = absint( $row['code_example_id'] );
		if ( 'code_snippet' === get_post_type( $eid ) && ! in_array( get_post_status( $eid ), array( 'trash', 'auto-draft' ), true ) && current_user_can( 'edit_post', $eid ) ) {
			$visible[] = $row;
		}
	}

	$sum = static function ( $key ) use ( $visible ) { return (int) array_sum( wp_list_pluck( $visible, $key ) ); };
	$questions = intelligent_code_assistant_get_top_questions( $range, 6 );
	$series    = intelligent_code_assistant_get_daily_series( $range );
	?>
	<div class="wrap ica-insights-workspace ica-code-example-insights">
		<header class="ica-page-header ica-page-header--overview ica-page-header--brand"><?php intelligent_code_assistant_render_admin_brand(); ?></header>
		<section class="ica-detail-intro ica-detail-intro--overview"><span class="ica-detail-kicker"><?php esc_html_e( 'Analytics', 'intelligent-code-assistant' ); ?></span><h1><?php esc_html_e( 'Code Snippet Insights', 'intelligent-code-assistant' ); ?></h1></section>
		<p class="ica-page-intro"><?php esc_html_e( 'Concept-level interaction data aggregated across every article that references the same canonical Code Snippet. Counts are actions, not unique readers.', 'intelligent-code-assistant' ); ?></p>

		<div class="ica-dash-toolbar">
			<?php intelligent_code_assistant_render_range_filter( array( 'page' => 'intelligent-code-assistant-code-examples' ), $range ); ?>
		</div>

		<?php if ( $visible ) : ?>
			<?php
			intelligent_code_assistant_render_stat_cards(
				array(
					array( 'label' => __( 'Snippets with activity', 'intelligent-code-assistant' ), 'value' => count( $visible ) ),
					array( 'label' => __( 'Interactions', 'intelligent-code-assistant' ), 'value' => $sum( 'interactions' ) ),
					array( 'label' => __( 'Reader questions', 'intelligent-code-assistant' ), 'value' => $sum( 'questions' ) ),
					array( 'label' => __( 'Line explanations', 'intelligent-code-assistant' ), 'value' => $sum( 'line_explains' ) ),
				)
			);
			?>
			<div class="ica-insights-grid">
				<section class="ica-card ica-insights-section">
					<?php intelligent_code_assistant_render_card_heading( __( 'Interactions over time', 'intelligent-code-assistant' ) ); ?>
					<?php intelligent_code_assistant_render_trend_chart( $series ); ?>
				</section>
				<section class="ica-card ica-insights-section">
					<?php intelligent_code_assistant_render_card_heading( __( 'Most asked questions', 'intelligent-code-assistant' ) ); ?>
					<?php intelligent_code_assistant_render_question_list( $questions ); ?>
				</section>
			</div>
			<section class="ica-insights-section" aria-labelledby="ica-code-example-activity-heading">
				<div class="ica-section-heading"><h2 id="ica-code-example-activity-heading"><?php esc_html_e( 'Code Snippet activity', 'intelligent-code-assistant' ); ?></h2><span class="ica-section-count"><?php echo esc_html( count( $visible ) ); ?></span></div>
				<div class="ica-table-wrap"><table class="widefat striped ica-insights-table"><thead><tr><th><?php esc_html_e( 'Code Snippet', 'intelligent-code-assistant' ); ?></th><th><?php esc_html_e( 'Interactions', 'intelligent-code-assistant' ); ?></th><th><?php esc_html_e( 'Articles', 'intelligent-code-assistant' ); ?></th><th><?php esc_html_e( 'Questions', 'intelligent-code-assistant' ); ?></th><th><?php esc_html_e( 'Line explains', 'intelligent-code-assistant' ); ?></th><th><?php esc_html_e( 'Last activity', 'intelligent-code-assistant' ); ?></th><th><?php esc_html_e( 'Actions', 'intelligent-code-assistant' ); ?></th></tr></thead><tbody>
				<?php foreach ( $visible as $row ) : $eid = absint( $row['code_example_id'] ); $url = add_query_arg( array( 'page' => 'intelligent-code-assistant-code-examples', 'code_example_id' => $eid, 'range' => $range['key'] ), admin_url( 'admin.php' ) ); $article_count = count( intelligent_code_assistant_get_code_example_article_ids( $eid ) ); ?>
					/* translators: %s, %d: values inserted into the message (names or counts). */
					<tr><td><strong><?php echo esc_html( get_the_title( $eid ) ?: sprintf( __( 'Code Snippet #%d', 'intelligent-code-assistant' ), $eid ) ); ?></strong></td><td><?php echo esc_html( number_format_i18n( (int) $row['interactions'] ) ); ?></td><td><?php echo esc_html( $article_count ); ?></td><td><?php echo esc_html( number_format_i18n( (int) $row['questions'] ) ); ?></td><td><?php echo esc_html( number_format_i18n( (int) $row['line_explains'] ) ); ?></td><td><?php echo esc_html( $row['last_activity'] ? mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $row['last_activity'] ) : '—' ); ?></td><td><a class="ica-action-link" href="<?php echo esc_url( $url ); ?>"><?php esc_html_e( 'View insights', 'intelligent-code-assistant' ); ?></a></td></tr>
				<?php endforeach; ?></tbody></table></div>
			</section>
		<?php else : ?>
			<div class="ica-empty-state"><h2><?php esc_html_e( 'No Code Snippet activity in this period', 'intelligent-code-assistant' ); ?></h2><p><?php esc_html_e( 'Try a longer date range, or check back once readers use canonical Code Snippets in published articles.', 'intelligent-code-assistant' ); ?></p></div>
		<?php endif; ?>
	</div>
	<?php
}

/** Render one Code Snippet's concept-level analytics. */
function intelligent_code_assistant_render_code_example_insights_detail( $id ) {
	$post = get_post( $id );
	if ( ! $post || 'code_snippet' !== $post->post_type || in_array( $post->post_status, array( 'trash', 'auto-draft' ), true ) || ! current_user_can( 'edit_post', $id ) ) { wp_die( esc_html__( 'You are not allowed to view insights for this Code Snippet.', 'intelligent-code-assistant' ) ); }
	$range     = intelligent_code_assistant_get_insights_range();
	$s         = intelligent_code_assistant_get_code_example_analytics_summary( $id, $range );
	$series    = intelligent_code_assistant_get_daily_series( $range, array( 'code_example_id' => $id ) );
	$questions = intelligent_code_assistant_get_top_questions( $range, 10, array( 'code_example_id' => $id ) );
	$back      = add_query_arg( array( 'page' => 'intelligent-code-assistant-code-examples', 'range' => $range['key'] ), admin_url( 'admin.php' ) );
	$with_activity = count( array_filter( $s['articles'], static fn( $a ) => $a['interactions'] > 0 ) );
	?>
	<div class="wrap ica-insights-workspace ica-code-example-insights ica-insights-detail">
		<header class="ica-page-header ica-page-header--detail ica-page-header--banner"><nav class="ica-back-nav"><a href="<?php echo esc_url( $back ); ?>">&larr; <?php esc_html_e( 'Back to Code Snippet Insights', 'intelligent-code-assistant' ); ?></a></nav><div class="ica-header-summary"><a class="button" href="<?php echo esc_url( get_edit_post_link( $id ) ); ?>"><?php esc_html_e( 'Edit Code Snippet', 'intelligent-code-assistant' ); ?></a></div></header>
		/* translators: %s, %d: values inserted into the message (names or counts). */
		<section class="ica-detail-intro"><span class="ica-detail-kicker"><?php esc_html_e( 'Code Snippet Insights', 'intelligent-code-assistant' ); ?></span><h1><?php echo esc_html( get_the_title( $id ) ?: sprintf( __( 'Code Snippet #%d', 'intelligent-code-assistant' ), $id ) ); ?></h1><p><?php printf( esc_html__( '%1$d recorded interactions across %2$d article(s) in this period. These are actions, not unique readers.', 'intelligent-code-assistant' ), (int) $s['totalInteractions'], $with_activity ); ?></p></section>

		<div class="ica-dash-toolbar">
			<?php intelligent_code_assistant_render_range_filter( array( 'page' => 'intelligent-code-assistant-code-examples', 'code_example_id' => $id ), $range ); ?>
		</div>

		<?php
		intelligent_code_assistant_render_stat_cards(
			array(
				array( 'label' => __( 'Interactions', 'intelligent-code-assistant' ), 'value' => (int) $s['totalInteractions'] ),
				array( 'label' => __( 'Articles', 'intelligent-code-assistant' ), 'value' => count( $s['articles'] ) ),
				array( 'label' => __( 'Questions', 'intelligent-code-assistant' ), 'value' => (int) $s['events']['ask_question'] ),
				array( 'label' => __( 'Line explains', 'intelligent-code-assistant' ), 'value' => (int) $s['events']['explain_line'] ),
				array( 'label' => __( 'Correct rate', 'intelligent-code-assistant' ), 'value' => (int) $s['knowledgeChecks']['correctRate'] . '%' ),
			)
		);
		?>

		<section class="ica-card ica-insights-section">
			<?php intelligent_code_assistant_render_card_heading( __( 'Interactions over time', 'intelligent-code-assistant' ) ); ?>
			<?php intelligent_code_assistant_render_trend_chart( $series ); ?>
		</section>

		<section class="ica-insights-section"><div class="ica-section-heading"><h2><?php esc_html_e( 'Articles using this snippet', 'intelligent-code-assistant' ); ?></h2><span class="ica-section-count"><?php echo esc_html( count( $s['articles'] ) ); ?></span></div>
			<?php if ( $s['articles'] ) : ?><div class="ica-table-wrap"><table class="widefat striped ica-insights-table"><thead><tr><th><?php esc_html_e( 'Article', 'intelligent-code-assistant' ); ?></th><th><?php esc_html_e( 'Interactions', 'intelligent-code-assistant' ); ?></th><th><?php esc_html_e( 'Questions', 'intelligent-code-assistant' ); ?></th><th><?php esc_html_e( 'Line explains', 'intelligent-code-assistant' ); ?></th></tr></thead><tbody><?php foreach ( $s['articles'] as $a ) : ?><tr><td><strong><?php echo esc_html( $a['title'] ); ?></strong></td><td><?php echo esc_html( (int) $a['interactions'] ); ?></td><td><?php echo esc_html( (int) $a['events']['ask_question'] ); ?></td><td><?php echo esc_html( (int) $a['events']['explain_line'] ); ?></td></tr><?php endforeach; ?></tbody></table></div><?php else : ?><div class="ica-empty-state ica-empty-state--compact"><p><?php esc_html_e( 'No article interactions have been recorded for this snippet in this period.', 'intelligent-code-assistant' ); ?></p></div><?php endif; ?>
		</section>
		<div class="ica-insights-grid">
			/* translators: %s, %d: values inserted into the message (names or counts). */
			<section class="ica-card ica-insights-section"><?php intelligent_code_assistant_render_card_heading( __( 'Most explained lines', 'intelligent-code-assistant' ) ); ?><?php if ( $s['explainedLines'] ) : ?><table class="widefat striped ica-insights-table ica-insights-table--compact"><tbody><?php foreach ( array_slice( $s['explainedLines'], 0, 10 ) as $line ) : ?><tr><td><?php printf( esc_html__( 'Line %d', 'intelligent-code-assistant' ), (int) $line['lineNumber'] ); ?></td><td class="ica-count-cell"><strong><?php echo esc_html( (int) $line['count'] ); ?></strong></td></tr><?php endforeach; ?></tbody></table><?php else : ?><div class="ica-empty-state ica-empty-state--compact"><p><?php esc_html_e( 'No line explanations recorded.', 'intelligent-code-assistant' ); ?></p></div><?php endif; ?></section>
			<section class="ica-card ica-insights-section"><?php intelligent_code_assistant_render_card_heading( __( 'Common questions', 'intelligent-code-assistant' ) ); ?><?php intelligent_code_assistant_render_question_list( $questions ); ?></section>
		</div>
	</div>
	<?php
}

add_action( 'rest_api_init', function () {
	register_rest_route( 'intelligent-code-assistant/v1', '/code-example-analytics-summary', array(
		'methods' => WP_REST_Server::READABLE,
		'callback' => function( WP_REST_Request $request ) { return rest_ensure_response( intelligent_code_assistant_get_code_example_analytics_summary( absint( $request->get_param( 'codeExampleId' ) ) ) ); },
		'permission_callback' => function( WP_REST_Request $request ) { $id = absint( $request->get_param( 'codeExampleId' ) ); return $id && current_user_can( 'edit_post', $id ); },
		'args' => array( 'codeExampleId' => array( 'required' => true, 'type' => 'integer', 'minimum' => 1, 'sanitize_callback' => 'absint' ) ),
	) );
} );
