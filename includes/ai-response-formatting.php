<?php
/**
 * Shared presentation assets for semantic AI response formatting.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Cache-busting version for a bundled asset.
 *
 * Uses the file's modification time so browsers and page caches fetch the new
 * file after every plugin update, instead of reusing a hard-coded version.
 *
 * @param string $relative_path Path inside the plugin, e.g. assets/app.js.
 * @return string
 */
if ( ! function_exists( 'intelligent_code_assistant_asset_version' ) ) {
	function intelligent_code_assistant_asset_version( $relative_path ) {
		$file  = dirname( __DIR__ ) . '/' . ltrim( $relative_path, '/' );
		$mtime = is_readable( $file ) ? filemtime( $file ) : false;

		return $mtime ? (string) $mtime : '2.1.0';
	}
}

/**
 * Enqueue semantic AI response formatting on the public site.
 */
add_action(
	'wp_enqueue_scripts',
	function () {
		$plugin_file = dirname( __DIR__ ) . '/intelligent-code-assistant.php';
		$version     = intelligent_code_assistant_asset_version( 'assets/ai-response-formatting.js' );

		wp_enqueue_style(
			'intelligent-code-assistant-ai-response-formatting',
			plugin_dir_url( $plugin_file ) . 'assets/ai-response-formatting.css',
			array(),
			$version
		);

		wp_enqueue_script(
			'intelligent-code-assistant-ai-response-formatting',
			plugin_dir_url( $plugin_file ) . 'assets/ai-response-formatting.js',
			array(),
			$version,
			true
		);
	}
);

/**
 * Reuse the same formatter inside the Reader Insights editorial screen.
 */
add_action(
	'admin_enqueue_scripts',
	function ( $hook_suffix ) {
		if ( 'toplevel_page_intelligent-code-assistant-reader-insights' !== $hook_suffix ) {
			return;
		}

		$plugin_file = dirname( __DIR__ ) . '/intelligent-code-assistant.php';
		$version     = intelligent_code_assistant_asset_version( 'assets/ai-response-formatting.js' );

		wp_enqueue_style(
			'intelligent-code-assistant-ai-response-formatting',
			plugin_dir_url( $plugin_file ) . 'assets/ai-response-formatting.css',
			array(),
			$version
		);

		wp_enqueue_script(
			'intelligent-code-assistant-ai-response-formatting',
			plugin_dir_url( $plugin_file ) . 'assets/ai-response-formatting.js',
			array(),
			$version,
			true
		);
	}
);
