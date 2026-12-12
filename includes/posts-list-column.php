<?php
/**
 * Posts list table column showing whether a post contains Intelligent Code blocks.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Count Intelligent Code blocks in a list of parsed blocks.
 *
 * Nested blocks are included, and synced patterns (core/block references) are
 * resolved so a block that only appears through a pattern is still counted.
 *
 * @param array $blocks   Parsed blocks from parse_blocks().
 * @param array $visited  Synced pattern IDs already followed, to avoid loops.
 * @return int
 */
function intelligent_code_assistant_count_blocks( array $blocks, array $visited = array() ) {
	$count = 0;

	foreach ( $blocks as $block ) {
		$name = isset( $block['blockName'] ) ? $block['blockName'] : '';

		if ( 'ica/intelligent-code-assistant' === $name ) {
			++$count;
		} elseif ( 'core/block' === $name && ! empty( $block['attrs']['ref'] ) ) {
			$ref = absint( $block['attrs']['ref'] );
			if ( $ref && ! in_array( $ref, $visited, true ) ) {
				$pattern = get_post( $ref );
				if ( $pattern && 'wp_block' === $pattern->post_type ) {
					$count += intelligent_code_assistant_count_blocks(
						parse_blocks( $pattern->post_content ),
						array_merge( $visited, array( $ref ) )
					);
				}
			}
		}

		if ( ! empty( $block['innerBlocks'] ) ) {
			$count += intelligent_code_assistant_count_blocks( $block['innerBlocks'], $visited );
		}
	}

	return $count;
}

/**
 * Number of Intelligent Code blocks in a post's content.
 *
 * @param int|WP_Post $post Post ID or object.
 * @return int
 */
function intelligent_code_assistant_get_post_block_count( $post ) {
	static $cache = array();

	$post = get_post( $post );
	if ( ! $post ) {
		return 0;
	}

	if ( isset( $cache[ $post->ID ] ) ) {
		return $cache[ $post->ID ];
	}

	$content = (string) $post->post_content;

	// Cheap pre-check so most posts never need to be parsed.
	$count = 0;
	if ( false !== strpos( $content, 'wp:ica/intelligent-code-assistant' ) || false !== strpos( $content, 'wp:block ' ) ) {
		$count = intelligent_code_assistant_count_blocks( parse_blocks( $content ) );
	}

	$cache[ $post->ID ] = $count;

	return $count;
}

/**
 * Post types that receive the column.
 *
 * Code Snippet records are skipped: each one is locked to a single Intelligent
 * Code block, so the column would be "yes" on every row.
 *
 * @return string[]
 */
function intelligent_code_assistant_posts_column_post_types() {
	$post_types = array();

	foreach ( get_post_types( array( 'show_ui' => true ), 'names' ) as $post_type ) {
		if ( 'code_snippet' !== $post_type && post_type_supports( $post_type, 'editor' ) ) {
			$post_types[] = $post_type;
		}
	}

	/**
	 * Filter the post types that show the Intelligent Code column.
	 *
	 * @param string[] $post_types Post type slugs.
	 */
	return (array) apply_filters( 'intelligent_code_assistant_posts_column_post_types', $post_types );
}

/** Attach the column to each eligible post type's list table. */
function intelligent_code_assistant_register_posts_column() {
	foreach ( intelligent_code_assistant_posts_column_post_types() as $post_type ) {
		add_filter( "manage_{$post_type}_posts_columns", 'intelligent_code_assistant_add_posts_column' );
		add_action( "manage_{$post_type}_posts_custom_column", 'intelligent_code_assistant_render_posts_column', 10, 2 );
	}
}
add_action( 'admin_init', 'intelligent_code_assistant_register_posts_column' );

/**
 * Insert the column directly after the title.
 *
 * @param array $columns Existing list table columns.
 * @return array
 */
function intelligent_code_assistant_add_posts_column( $columns ) {
	$label  = __( 'Intelligent Code', 'intelligent-code-assistant' );
	$result = array();
	$added  = false;

	foreach ( $columns as $key => $title ) {
		$result[ $key ] = $title;
		if ( 'title' === $key ) {
			$result['ica_code_blocks'] = $label;
			$added                     = true;
		}
	}

	if ( ! $added ) {
		$result['ica_code_blocks'] = $label;
	}

	return $result;
}

/**
 * Render the column cell.
 *
 * @param string $column  Column key.
 * @param int    $post_id Post ID.
 */
function intelligent_code_assistant_render_posts_column( $column, $post_id ) {
	if ( 'ica_code_blocks' !== $column ) {
		return;
	}

	$count = intelligent_code_assistant_get_post_block_count( $post_id );

	if ( $count > 0 ) {
		$label = sprintf(
			/* translators: %d: number of Intelligent Code blocks in the post. */
			_n( 'Contains %d Intelligent Code block', 'Contains %d Intelligent Code blocks', $count, 'intelligent-code-assistant' ),
			$count
		);
		printf(
			'<span class="ica-posts-column ica-posts-column--yes" title="%1$s"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span> <span aria-hidden="true">%2$s</span><span class="screen-reader-text">%3$s</span></span>',
			esc_attr( $label ),
			esc_html( number_format_i18n( $count ) ),
			esc_html( $label )
		);
		return;
	}

	printf(
		'<span class="ica-posts-column ica-posts-column--no"><span aria-hidden="true">&mdash;</span><span class="screen-reader-text">%s</span></span>',
		esc_html__( 'No Intelligent Code blocks', 'intelligent-code-assistant' )
	);
}

/** Keep the column compact and style the indicator on list screens. */
function intelligent_code_assistant_posts_column_styles() {
	$screen = get_current_screen();
	if ( ! $screen || 'edit' !== $screen->base || ! in_array( $screen->post_type, intelligent_code_assistant_posts_column_post_types(), true ) ) {
		return;
	}
	?>
	<style>
		.fixed .column-ica_code_blocks { width: 9em; }
		.ica-posts-column--yes { color: #1a7f37; font-weight: 600; white-space: nowrap; }
		.ica-posts-column--yes .dashicons { vertical-align: middle; }
		.ica-posts-column--no { color: #787c82; }
	</style>
	<?php
}
add_action( 'admin_head', 'intelligent_code_assistant_posts_column_styles' );
