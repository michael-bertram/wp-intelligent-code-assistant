<?php
/**
 * One-time migration from the legacy `wpe/` block namespace to `ica/`.
 *
 * Earlier versions registered blocks as `wpe/intelligent-code-assistant`,
 * `wpe/code-header` and `wpe/code-content`. Existing posts, Code Snippets and
 * revisions store those names, so they are rewritten once, in place.
 *
 * @package Intelligent_Code_Assistant
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Queries target the plugin's own analytics table or core tables; table names come from $wpdb and every user-supplied value is passed through $wpdb->prepare() or cast with absint(). Results are live analytics and must not be cached.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const INTELLIGENT_CODE_ASSISTANT_NAMESPACE_MIGRATION_OPTION = 'ica_block_namespace_migrated';

/**
 * Rewrites legacy block names and wrapper classes in post content.
 *
 * @param string $content Post content.
 * @return string
 */
function intelligent_code_assistant_migrate_content( $content ) {
	$blocks = array( 'intelligent-code-assistant', 'code-header', 'code-content' );
	$pairs  = array();
	foreach ( $blocks as $block ) {
		$pairs[ 'wp:wpe/' . $block ]         = 'wp:ica/' . $block;
		$pairs[ '/wp:wpe/' . $block ]        = '/wp:ica/' . $block;
		$pairs[ 'wp-block-wpe-' . $block ]   = 'wp-block-ica-' . $block;
	}
	return strtr( (string) $content, $pairs );
}

/**
 * Runs the migration once. Idempotent and safe to re-run.
 */
function intelligent_code_assistant_maybe_migrate_namespace() {
	if ( get_option( INTELLIGENT_CODE_ASSISTANT_NAMESPACE_MIGRATION_OPTION ) ) {
		return;
	}
	if ( ! current_user_can( 'manage_options' ) && ! ( defined( 'WP_CLI' ) && WP_CLI ) ) {
		return;
	}

	global $wpdb;

	$ids = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT ID FROM {$wpdb->posts} WHERE post_content LIKE %s OR post_content LIKE %s",
			'%' . $wpdb->esc_like( 'wp:wpe/' ) . '%',
			'%' . $wpdb->esc_like( 'wp-block-wpe-' ) . '%'
		)
	);

	foreach ( (array) $ids as $id ) {
		$content = (string) $wpdb->get_var( $wpdb->prepare( "SELECT post_content FROM {$wpdb->posts} WHERE ID = %d", $id ) );
		$updated = intelligent_code_assistant_migrate_content( $content );
		if ( $updated !== $content ) {
			// Direct write keeps modified dates and revisions untouched.
			$wpdb->update( $wpdb->posts, array( 'post_content' => $updated ), array( 'ID' => (int) $id ) );
			clean_post_cache( (int) $id );
		}
	}

	update_option( INTELLIGENT_CODE_ASSISTANT_NAMESPACE_MIGRATION_OPTION, '1', true );
}
add_action( 'admin_init', 'intelligent_code_assistant_maybe_migrate_namespace' );

/**
 * Front-end safety net until the migration has run: render legacy markup.
 *
 * @param string $content Post content.
 * @return string
 */
function intelligent_code_assistant_legacy_content_filter( $content ) {
	if ( false === strpos( $content, 'wp:wpe/' ) ) {
		return $content;
	}
	return intelligent_code_assistant_migrate_content( $content );
}
add_filter( 'the_content', 'intelligent_code_assistant_legacy_content_filter', 1 );
