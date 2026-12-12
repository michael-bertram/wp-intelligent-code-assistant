<?php
/**
 * Shared data helpers and components for the Intelligent Code admin dashboards.
 *
 * The Overview, Reader Insights and Code Snippet Insights screens all show the
 * same kinds of things: a date range, headline numbers, a trend over time and a
 * list of what readers asked. Keeping the queries and markup here means the
 * screens stay consistent and the date range applies the same way everywhere.
 *
 * @package IntelligentCodeAssistant
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Queries target the plugin's own analytics table or core tables; table names come from $wpdb and every user-supplied value is passed through $wpdb->prepare() or cast with absint(). Results are live analytics and must not be cached.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Current time in the site's timezone as a Unix-style timestamp.
 *
 * Analytics rows are stored with current_time( 'mysql' ), which is local time,
 * so date maths has to use the same clock.
 *
 * @return int
 */
function intelligent_code_assistant_local_now() {
	return time() + (int) round( (float) get_option( 'gmt_offset' ) * HOUR_IN_SECONDS );
}

/**
 * Resolve the date range requested in the URL.
 *
 * @return array{key:string,days:int,since:string,label:string}
 */
function intelligent_code_assistant_get_insights_range() {
	$options = array(
		'7'   => array( 7, __( 'Last 7 days', 'intelligent-code-assistant' ) ),
		'30'  => array( 30, __( 'Last 30 days', 'intelligent-code-assistant' ) ),
		'90'  => array( 90, __( 'Last 90 days', 'intelligent-code-assistant' ) ),
		'all' => array( 0, __( 'All time', 'intelligent-code-assistant' ) ),
	);

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display filter.
	$key = isset( $_GET['range'] ) ? sanitize_key( wp_unslash( $_GET['range'] ) ) : '30';
	if ( ! isset( $options[ $key ] ) ) {
		$key = '30';
	}

	$days  = $options[ $key ][0];
	$since = '';

	if ( $days > 0 ) {
		$since = gmdate( 'Y-m-d 00:00:00', intelligent_code_assistant_local_now() - ( $days - 1 ) * DAY_IN_SECONDS );
	}

	return array(
		'key'   => $key,
		'days'  => $days,
		'since' => $since,
		'label' => $options[ $key ][1],
	);
}

/**
 * SQL condition limiting analytics rows to the selected range.
 *
 * @param array  $range  Range from intelligent_code_assistant_get_insights_range().
 * @param string $column Fully qualified created_at column.
 * @return string Prepared SQL starting with " AND", or an empty string.
 */
function intelligent_code_assistant_range_sql( $range, $column = 'analytics.created_at' ) {
	global $wpdb;

	if ( empty( $range['since'] ) ) {
		return '';
	}

	return $wpdb->prepare( " AND {$column} >= %s", $range['since'] ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Column is a fixed identifier from this plugin.
}

/**
 * Render the 7 / 30 / 90 days / all time switcher.
 *
 * @param array $args  Query args that identify the current screen (page, post_id…).
 * @param array $range Selected range.
 */
function intelligent_code_assistant_render_range_filter( $args, $range ) {
	$items = array(
		'7'   => __( '7 days', 'intelligent-code-assistant' ),
		'30'  => __( '30 days', 'intelligent-code-assistant' ),
		'90'  => __( '90 days', 'intelligent-code-assistant' ),
		'all' => __( 'All time', 'intelligent-code-assistant' ),
	);
	?>
	<nav class="ica-dash-range" aria-label="<?php esc_attr_e( 'Date range', 'intelligent-code-assistant' ); ?>">
		<?php foreach ( $items as $key => $label ) : ?>
			<a
				href="<?php echo esc_url( add_query_arg( array_merge( $args, array( 'range' => $key ) ), admin_url( 'admin.php' ) ) ); ?>"
				class="<?php echo $key === $range['key'] ? 'is-active' : ''; ?>"
				<?php echo $key === $range['key'] ? 'aria-current="true"' : ''; ?>
			><?php echo esc_html( $label ); ?></a>
		<?php endforeach; ?>
	</nav>
	<?php
}

/**
 * Build the daily interaction series for a chart.
 *
 * @param array $range   Selected range.
 * @param array $filters Optional 'post_id' or 'code_example_id' to narrow to one item.
 * @return array{points:array<int,array{date:string,count:int}>,total:int}
 */
function intelligent_code_assistant_get_daily_series( $range, $filters = array() ) {
	global $wpdb;

	$table = $wpdb->prefix . 'ica_analytics';
	$extra = '';

	if ( ! empty( $filters['post_id'] ) ) {
		$extra .= $wpdb->prepare( ' AND analytics.post_id = %d', absint( $filters['post_id'] ) );
	}
	if ( ! empty( $filters['code_example_id'] ) ) {
		$extra .= $wpdb->prepare( ' AND analytics.code_example_id = %d', absint( $filters['code_example_id'] ) );
	}

	$rows = $wpdb->get_results(
		"SELECT DATE(analytics.created_at) AS day, COUNT(*) AS total
		FROM {$table} AS analytics
		INNER JOIN {$wpdb->posts} AS content ON content.ID = analytics.post_id
		WHERE analytics.post_id > 0
			AND content.post_type <> 'revision'
			AND content.post_status NOT IN ('trash', 'auto-draft')
			" . intelligent_code_assistant_range_sql( $range ) . $extra . '
		GROUP BY DATE(analytics.created_at)
		ORDER BY day ASC',
		ARRAY_A
	); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names come from $wpdb; values are prepared above.

	$counts = array();
	foreach ( (array) $rows as $row ) {
		$counts[ (string) $row['day'] ] = (int) $row['total'];
	}

	$today = gmdate( 'Y-m-d', intelligent_code_assistant_local_now() );
	$max   = 180; // Longest stretch drawn, so "All time" stays readable.

	if ( $range['days'] > 0 ) {
		$length = min( $range['days'], $max );
	} elseif ( $counts ) {
		$first  = array_key_first( $counts );
		$length = (int) floor( ( strtotime( $today ) - strtotime( $first ) ) / DAY_IN_SECONDS ) + 1;
		$length = max( 7, min( $length, $max ) );
	} else {
		$length = 30;
	}

	$points = array();
	$total  = 0;
	$end_ts = strtotime( $today . ' 00:00:00 UTC' );

	for ( $i = $length - 1; $i >= 0; $i-- ) {
		$date     = gmdate( 'Y-m-d', $end_ts - $i * DAY_IN_SECONDS );
		$count    = $counts[ $date ] ?? 0;
		$total   += $count;
		$points[] = array(
			'date'  => $date,
			'count' => $count,
		);
	}

	return array(
		'points' => $points,
		'total'  => $total,
	);
}

/**
 * Render a bar chart of interactions per day as inline SVG.
 *
 * No script or library is needed. Each bar carries a tooltip, and the chart has
 * a text summary for screen readers.
 *
 * @param array $series Result of intelligent_code_assistant_get_daily_series().
 */
function intelligent_code_assistant_render_trend_chart( $series ) {
	$points = $series['points'];
	$total  = (int) $series['total'];

	if ( ! $points || ! $total ) {
		?>
		<div class="ica-empty-state ica-empty-state--compact">
			<p><?php esc_html_e( 'No reader activity in this period yet.', 'intelligent-code-assistant' ); ?></p>
		</div>
		<?php
		return;
	}

	$width   = 760;
	$height  = 200;
	$left    = 40;
	$right   = 8;
	$top     = 12;
	$bottom  = 26;
	$plot_w  = $width - $left - $right;
	$plot_h  = $height - $top - $bottom;
	$count   = count( $points );
	$counts  = wp_list_pluck( $points, 'count' );
	$max     = max( 1, max( $counts ) );
	$peak    = array_search( $max, $counts, true );
	$slot    = $plot_w / $count;
	$bar_w   = max( 1.5, $slot * ( $count > 60 ? 0.78 : 0.62 ) );
	$ticks   = array_values( array_unique( array( 0, (int) ceil( $max / 2 ), $max ) ) );
	$summary = sprintf(
		/* translators: 1: total interactions, 2: number of days, 3: busiest day, 4: interactions on that day. */
		__( '%1$s interactions over %2$d days. Busiest day: %3$s with %4$s.', 'intelligent-code-assistant' ),
		number_format_i18n( $total ),
		$count,
		date_i18n( 'M j', strtotime( $points[ $peak ]['date'] ) ),
		number_format_i18n( $max )
	);
	$label_at = array( 0, (int) floor( ( $count - 1 ) / 2 ), $count - 1 );
	?>
	<svg class="ica-dash-chart" viewBox="0 0 <?php echo (int) $width; ?> <?php echo (int) $height; ?>" role="img" aria-label="<?php echo esc_attr( $summary ); ?>" preserveAspectRatio="xMidYMid meet">
		<title><?php echo esc_html( $summary ); ?></title>
		<?php foreach ( $ticks as $tick ) : $y = $top + $plot_h - ( $tick / $max ) * $plot_h; ?>
			<line class="ica-dash-chart__grid" x1="<?php echo (int) $left; ?>" x2="<?php echo (int) ( $width - $right ); ?>" y1="<?php echo esc_attr( round( $y, 1 ) ); ?>" y2="<?php echo esc_attr( round( $y, 1 ) ); ?>" />
			<text class="ica-dash-chart__tick" x="<?php echo (int) ( $left - 8 ); ?>" y="<?php echo esc_attr( round( $y + 4, 1 ) ); ?>" text-anchor="end"><?php echo esc_html( number_format_i18n( $tick ) ); ?></text>
		<?php endforeach; ?>
		<?php
		foreach ( $points as $index => $point ) :
			$bar_h = $point['count'] > 0 ? max( 2, ( $point['count'] / $max ) * $plot_h ) : 0;
			$x     = $left + $index * $slot + ( $slot - $bar_w ) / 2;
			?>
			<rect class="ica-dash-chart__bar<?php echo 0 === $point['count'] ? ' is-empty' : ''; ?>" x="<?php echo esc_attr( round( $x, 2 ) ); ?>" y="<?php echo esc_attr( round( $top + $plot_h - $bar_h, 2 ) ); ?>" width="<?php echo esc_attr( round( $bar_w, 2 ) ); ?>" height="<?php echo esc_attr( round( $bar_h, 2 ) ); ?>" rx="2">
				/* translators: %s, %d: values inserted into the message (names or counts). */
				<title><?php echo esc_html( sprintf( /* translators: 1: date, 2: interaction count. */ _n( '%1$s: %2$s interaction', '%1$s: %2$s interactions', $point['count'], 'intelligent-code-assistant' ), date_i18n( 'M j, Y', strtotime( $point['date'] ) ), number_format_i18n( $point['count'] ) ) ); ?></title>
			</rect>
		<?php endforeach; ?>
		<?php foreach ( array_unique( $label_at ) as $index ) : ?>
			<text class="ica-dash-chart__label" x="<?php echo esc_attr( round( $left + $index * $slot + $slot / 2, 1 ) ); ?>" y="<?php echo (int) ( $height - 6 ); ?>" text-anchor="<?php echo 0 === $index ? 'start' : ( $count - 1 === $index ? 'end' : 'middle' ); ?>"><?php echo esc_html( date_i18n( 'M j', strtotime( $points[ $index ]['date'] ) ) ); ?></text>
		<?php endforeach; ?>
	</svg>
	<?php
}

/**
 * Render a row of headline number cards.
 *
 * @param array<int,array{label:string,value:string|int,note?:string}> $stats Cards.
 */
function intelligent_code_assistant_render_stat_cards( $stats ) {
	?>
	<div class="ica-stat-grid ica-dash-stats">
		<?php foreach ( $stats as $stat ) : ?>
			<div class="ica-stat-card">
				<strong><?php echo esc_html( is_int( $stat['value'] ) ? number_format_i18n( $stat['value'] ) : $stat['value'] ); ?></strong>
				<span><?php echo esc_html( $stat['label'] ); ?></span>
				<?php if ( ! empty( $stat['note'] ) ) : ?>
					<small><?php echo esc_html( $stat['note'] ); ?></small>
				<?php endif; ?>
			</div>
		<?php endforeach; ?>
	</div>
	<?php
}

/**
 * Event totals for the whole site in a date range.
 *
 * @param array $range Selected range.
 * @return array<string,int>
 */
function intelligent_code_assistant_get_event_totals( $range ) {
	global $wpdb;

	$table = $wpdb->prefix . 'ica_analytics';
	$row   = $wpdb->get_row(
		"SELECT
			COUNT(*) AS total_interactions,
			COUNT(DISTINCT analytics.post_id) AS articles_with_activity,
			SUM(analytics.event_type = 'copy_code') AS copy_code,
			SUM(analytics.event_type = 'explain_code') AS explain_code,
			SUM(analytics.event_type = 'explain_line') AS explain_line,
			SUM(analytics.event_type = 'ask_question') AS ask_question,
			SUM(analytics.event_type = 'knowledge_check') AS knowledge_check,
			SUM(analytics.event_type = 'mark_complete') AS mark_complete
		FROM {$table} AS analytics
		INNER JOIN {$wpdb->posts} AS content ON content.ID = analytics.post_id
		WHERE analytics.post_id > 0
			AND content.post_type <> 'revision'
			AND content.post_status NOT IN ('trash', 'auto-draft')" . intelligent_code_assistant_range_sql( $range ),
		ARRAY_A
	); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

	$keys   = array( 'total_interactions', 'articles_with_activity', 'copy_code', 'explain_code', 'explain_line', 'ask_question', 'knowledge_check', 'mark_complete' );
	$totals = array();

	foreach ( $keys as $key ) {
		$totals[ $key ] = (int) ( $row[ $key ] ?? 0 );
	}

	return $totals;
}

/**
 * Per-article activity in a date range, most active first.
 *
 * @param array $range Selected range.
 * @param int   $limit Maximum rows, or 0 for all.
 * @return array[]
 */
function intelligent_code_assistant_get_article_rows( $range, $limit = 0 ) {
	global $wpdb;

	$table = $wpdb->prefix . 'ica_analytics';
	$sql   = "SELECT analytics.post_id, COUNT(*) AS interactions,
			SUM(analytics.event_type = 'copy_code') AS copies,
			SUM(analytics.event_type = 'explain_code') AS explanations,
			SUM(analytics.event_type = 'explain_line') AS explained_lines,
			SUM(analytics.event_type = 'ask_question') AS questions,
			SUM(analytics.event_type = 'knowledge_check') AS knowledge_checks,
			SUM(analytics.event_type = 'mark_complete') AS completion_actions,
			MAX(analytics.created_at) AS last_activity
		FROM {$table} AS analytics
		INNER JOIN {$wpdb->posts} AS content ON content.ID = analytics.post_id
		WHERE analytics.post_id > 0
			AND content.post_type <> 'revision'
			AND content.post_status NOT IN ('trash', 'auto-draft')" . intelligent_code_assistant_range_sql( $range ) . '
		GROUP BY analytics.post_id
		ORDER BY interactions DESC';

	if ( $limit > 0 ) {
		// Fetch extra rows: the caller drops articles the user cannot edit.
		$sql .= ' LIMIT ' . ( absint( $limit ) * 4 );
	}

	$rows = (array) $wpdb->get_results( $sql, ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

	$visible = array();
	foreach ( $rows as $row ) {
		$post_id = absint( $row['post_id'] );
		if ( ! $post_id || ! get_post( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			continue;
		}
		$visible[] = $row;

		if ( $limit > 0 && count( $visible ) >= $limit ) {
			break;
		}
	}

	return $visible;
}

/**
 * Most asked reader questions in a date range.
 *
 * Questions are matched ignoring case. Each result also says how many of the
 * askings came from a suggested-question chip rather than being typed.
 *
 * @param array $range   Selected range.
 * @param int   $limit   Maximum questions to return.
 * @param array $filters Optional 'post_id' or 'code_example_id'.
 * @return array<int,array{question:string,count:int,suggested:int}>
 */
function intelligent_code_assistant_get_top_questions( $range, $limit = 5, $filters = array() ) {
	global $wpdb;

	$table = $wpdb->prefix . 'ica_analytics';
	$extra = '';

	if ( ! empty( $filters['post_id'] ) ) {
		$extra .= $wpdb->prepare( ' AND analytics.post_id = %d', absint( $filters['post_id'] ) );
	}
	if ( ! empty( $filters['code_example_id'] ) ) {
		$extra .= $wpdb->prepare( ' AND analytics.code_example_id = %d', absint( $filters['code_example_id'] ) );
	}

	// Newest 2,000 questions is plenty for a "most asked" list and keeps this fast.
	$rows = (array) $wpdb->get_results(
		"SELECT analytics.metadata
		FROM {$table} AS analytics
		INNER JOIN {$wpdb->posts} AS content ON content.ID = analytics.post_id
		WHERE analytics.event_type = 'ask_question'
			AND analytics.post_id > 0
			AND content.post_type <> 'revision'
			AND content.post_status NOT IN ('trash', 'auto-draft')" . intelligent_code_assistant_range_sql( $range ) . $extra . '
		ORDER BY analytics.id DESC
		LIMIT 2000',
		ARRAY_A
	); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

	$questions = array();

	foreach ( $rows as $row ) {
		$metadata = json_decode( (string) ( $row['metadata'] ?? '' ), true );
		if ( ! is_array( $metadata ) || empty( $metadata['question'] ) || ! is_string( $metadata['question'] ) ) {
			continue;
		}

		$question = trim( sanitize_textarea_field( $metadata['question'] ) );
		if ( '' === $question ) {
			continue;
		}

		$key = function_exists( 'mb_strtolower' ) ? mb_strtolower( $question ) : strtolower( $question );
		if ( ! isset( $questions[ $key ] ) ) {
			$questions[ $key ] = array(
				'question'  => $question,
				'count'     => 0,
				'suggested' => 0,
			);
		}

		++$questions[ $key ]['count'];
		if ( isset( $metadata['source'] ) && 'suggested' === $metadata['source'] ) {
			++$questions[ $key ]['suggested'];
		}
	}

	$questions = array_values( $questions );
	usort(
		$questions,
		static function ( $a, $b ) {
			return $b['count'] <=> $a['count'];
		}
	);

	return array_slice( $questions, 0, max( 1, (int) $limit ) );
}

/**
 * Total questions and how many used a suggestion, for the headline card.
 *
 * @param array $range Selected range.
 * @return array{total:int,suggested:int}
 */
function intelligent_code_assistant_get_question_sources( $range ) {
	global $wpdb;

	$table = $wpdb->prefix . 'ica_analytics';
	$rows  = (array) $wpdb->get_results(
		"SELECT analytics.metadata
		FROM {$table} AS analytics
		INNER JOIN {$wpdb->posts} AS content ON content.ID = analytics.post_id
		WHERE analytics.event_type = 'ask_question'
			AND analytics.post_id > 0
			AND content.post_type <> 'revision'
			AND content.post_status NOT IN ('trash', 'auto-draft')" . intelligent_code_assistant_range_sql( $range ) . '
		ORDER BY analytics.id DESC
		LIMIT 5000',
		ARRAY_A
	); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

	$suggested = 0;
	foreach ( $rows as $row ) {
		$metadata = json_decode( (string) ( $row['metadata'] ?? '' ), true );
		if ( is_array( $metadata ) && isset( $metadata['source'] ) && 'suggested' === $metadata['source'] ) {
			++$suggested;
		}
	}

	return array(
		'total'     => count( $rows ),
		'suggested' => $suggested,
	);
}

/**
 * How many Code Snippets have reader assistance, and which still need it.
 *
 * Explanations are saved as a block attribute, so a snippet that has none has
 * no "generatedExplanation" key in its content. This is a quick content check,
 * not a full block parse, so it stays cheap on large sites.
 *
 * @param int $limit Snippets to list as needing attention.
 * @return array{total:int,ready:int,missing:array<int,array{id:int,title:string}>}
 */
function intelligent_code_assistant_get_snippet_readiness( $limit = 5 ) {
	global $wpdb;

	$statuses     = "'publish', 'draft', 'pending', 'private', 'future'";
	$has_assist   = $wpdb->esc_like( '"generatedExplanation":"' );
	$total        = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'code_snippet' AND post_status IN ({$statuses})" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$ready        = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'code_snippet' AND post_status IN ({$statuses}) AND post_content LIKE %s", '%' . $has_assist . '%' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$missing      = array();

	if ( $total > $ready ) {
		$rows = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ID, post_title FROM {$wpdb->posts} WHERE post_type = 'code_snippet' AND post_status IN ({$statuses}) AND post_content NOT LIKE %s ORDER BY post_modified DESC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				'%' . $has_assist . '%',
				max( 1, (int) $limit )
			),
			ARRAY_A
		);

		foreach ( $rows as $row ) {
			$id = absint( $row['ID'] );
			if ( ! current_user_can( 'edit_post', $id ) ) {
				continue;
			}
			$missing[] = array(
				'id'    => $id,
				/* translators: %s, %d: values inserted into the message (names or counts). */
				'title' => '' !== trim( (string) $row['post_title'] ) ? $row['post_title'] : sprintf( /* translators: %d: post ID. */ __( 'Code Snippet #%d', 'intelligent-code-assistant' ), $id ),
			);
		}
	}

	return array(
		'total'   => $total,
		'ready'   => $ready,
		'missing' => $missing,
	);
}

/**
 * Render a ranked list of reader questions.
 *
 * @param array[] $questions Result of intelligent_code_assistant_get_top_questions().
 */
function intelligent_code_assistant_render_question_list( $questions ) {
	if ( ! $questions ) {
		?>
		<div class="ica-empty-state ica-empty-state--compact"><p><?php esc_html_e( 'No reader questions in this period.', 'intelligent-code-assistant' ); ?></p></div>
		<?php
		return;
	}

	$top = max( 1, (int) $questions[0]['count'] );
	?>
	<ol class="ica-dash-ranked">
		<?php foreach ( $questions as $question ) : ?>
			<li>
				<div class="ica-dash-ranked__text">
					<span><?php echo esc_html( $question['question'] ); ?></span>
					<?php if ( ! empty( $question['suggested'] ) ) : ?>
						<span class="ica-badge" title="<?php esc_attr_e( 'Asked using a suggested question', 'intelligent-code-assistant' ); ?>"><?php esc_html_e( 'Suggested', 'intelligent-code-assistant' ); ?></span>
					<?php endif; ?>
				</div>
				<div class="ica-dash-ranked__meter" aria-hidden="true"><span style="width:<?php echo esc_attr( max( 4, round( ( $question['count'] / $top ) * 100 ) ) ); ?>%"></span></div>
				<strong class="ica-dash-ranked__count"><?php echo esc_html( number_format_i18n( $question['count'] ) ); ?></strong>
			</li>
		<?php endforeach; ?>
	</ol>
	<?php
}

/**
 * Link that downloads a CSV for the current range.
 *
 * @param string $type  'articles' or 'questions'.
 * @param array  $range Selected range.
 * @return string
 */
function intelligent_code_assistant_get_export_url( $type, $range ) {
	return wp_nonce_url(
		add_query_arg(
			array(
				'action' => 'intelligent_code_assistant_export_insights',
				'type'   => $type,
				'range'  => $range['key'],
			),
			admin_url( 'admin-post.php' )
		),
		'intelligent_code_assistant_export_insights'
	);
}

/**
 * Stop spreadsheet apps treating text as a formula.
 *
 * Reader questions are typed by the public, so a cell that starts with "=" or
 * similar must not be able to run in Excel or Sheets when an editor opens the file.
 *
 * @param mixed $value Cell value.
 * @return mixed
 */
function intelligent_code_assistant_csv_cell( $value ) {
	if ( ! is_string( $value ) || '' === $value ) {
		return $value;
	}

	if ( in_array( $value[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
		return "'" . $value;
	}

	return $value;
}

/** Download insights as CSV. */
function intelligent_code_assistant_handle_export_insights() {
	if ( ! current_user_can( 'edit_posts' ) ) {
		wp_die( esc_html__( 'You are not allowed to export insights.', 'intelligent-code-assistant' ), 403 );
	}

	check_admin_referer( 'intelligent_code_assistant_export_insights' );

	$type  = isset( $_GET['type'] ) ? sanitize_key( wp_unslash( $_GET['type'] ) ) : 'articles';
	$range = intelligent_code_assistant_get_insights_range();

	if ( ! in_array( $type, array( 'articles', 'questions' ), true ) ) {
		wp_die( esc_html__( 'Unknown export type.', 'intelligent-code-assistant' ), 400 );
	}

	nocache_headers();
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="intelligent-code-' . $type . '-' . $range['key'] . '-' . gmdate( 'Y-m-d' ) . '.csv"' );

	$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
	fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- UTF-8 byte order mark so Excel reads accents correctly.

	if ( 'questions' === $type ) {
		fputcsv( $out, array( 'Question', 'Times asked', 'Asked using a suggestion' ) );
		foreach ( intelligent_code_assistant_get_top_questions( $range, 500 ) as $question ) {
			fputcsv( $out, array( intelligent_code_assistant_csv_cell( $question['question'] ), $question['count'], $question['suggested'] ) );
		}
	} else {
		fputcsv( $out, array( 'Article', 'Post ID', 'Interactions', 'Code copies', 'Code explanations', 'Line explanations', 'Reader questions', 'Knowledge checks', 'Completion actions', 'Last activity' ) );
		foreach ( intelligent_code_assistant_get_article_rows( $range ) as $row ) {
			$post_id = absint( $row['post_id'] );
			fputcsv(
				$out,
				array(
					intelligent_code_assistant_csv_cell( wp_strip_all_tags( get_the_title( $post_id ) ) ),
					$post_id,
					(int) $row['interactions'],
					(int) $row['copies'],
					(int) $row['explanations'],
					(int) $row['explained_lines'],
					(int) $row['questions'],
					(int) $row['knowledge_checks'],
					(int) $row['completion_actions'],
					$row['last_activity'],
				)
			);
		}
	}

	fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
	exit;
}
add_action( 'admin_post_intelligent_code_assistant_export_insights', 'intelligent_code_assistant_handle_export_insights' );
