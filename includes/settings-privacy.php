<?php
/**
 * Site settings for visitor AI use and reader analytics, plus privacy tools.
 *
 * Existing sites keep their current behaviour (visitor AI on, analytics on, no
 * automatic deletion). A fresh install starts with visitor AI and analytics
 * off, so nothing reaches an AI provider or is stored until the site owner
 * turns it on here.
 *
 * @package IntelligentCodeAssistant
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Queries target the plugin's own analytics table or core tables; table names come from $wpdb and every user-supplied value is passed through $wpdb->prepare() or cast with absint(). Results are live analytics and must not be cached.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * On a fresh install, start with visitor AI and analytics switched off.
 *
 * Runs before the analytics table is created, so a missing schema option still
 * means "never installed".
 */
function intelligent_code_assistant_apply_fresh_install_defaults() {
	if ( false !== get_option( 'ica_analytics_schema_version' ) ) {
		return;
	}

	add_option( 'ica_visitor_ai_enabled', '0' );
	add_option( 'ica_analytics_enabled', '0' );
	add_option( 'ica_analytics_retention_days', '365' );
}
add_action( 'activate_' . plugin_basename( dirname( __DIR__ ) . '/intelligent-code-assistant.php' ), 'intelligent_code_assistant_apply_fresh_install_defaults', 5 );

/**
 * Whether anonymous visitors may use AI features (Ask about this code and suggested questions).
 *
 * Logged-in editors can always use them. Sites can still override this with
 * the `intelligent_code_assistant_authorize_reader_ai_requests` filter.
 *
 * @return bool
 */
function intelligent_code_assistant_visitor_ai_enabled() {
	$enabled = '1' === (string) get_option( 'ica_visitor_ai_enabled', '1' );

	/** This filter is documented in intelligent-code-assistant.php. */
	return (bool) apply_filters( 'intelligent_code_assistant_authorize_reader_ai_requests', $enabled );
}

/**
 * Whether the current visitor should see reader AI features.
 *
 * @return bool
 */
function intelligent_code_assistant_reader_ai_available_to_current_user() {
	return intelligent_code_assistant_visitor_ai_enabled() || current_user_can( 'edit_posts' );
}

/**
 * Whether reader analytics are being recorded.
 *
 * @return bool
 */
function intelligent_code_assistant_analytics_enabled() {
	return (bool) apply_filters( 'intelligent_code_assistant_analytics_enabled', '1' === (string) get_option( 'ica_analytics_enabled', '1' ) );
}

/**
 * Refuse reader AI requests from visitors when the site has them switched off,
 * and quietly drop analytics events when analytics are off.
 */
add_filter(
	'rest_pre_dispatch',
	function ( $result, $server, $request ) {
		if ( null !== $result || ! $request instanceof WP_REST_Request || 'POST' !== $request->get_method() ) {
			return $result;
		}

		$route = $request->get_route();

		if ( in_array( $route, array( '/intelligent-code-assistant/v1/ask-code', '/intelligent-code-assistant/v1/suggest-questions' ), true ) && ! intelligent_code_assistant_reader_ai_available_to_current_user() ) {
			return new WP_Error(
				'visitor_ai_disabled',
				__( 'AI answers are turned off on this site.', 'intelligent-code-assistant' ),
				array( 'status' => 403 )
			);
		}

		if ( '/intelligent-code-assistant/v1/analytics-event' === $route && ! intelligent_code_assistant_analytics_enabled() ) {
			return new WP_REST_Response( array( 'recorded' => false ), 202 );
		}

		return $result;
	},
	5,
	3
);

/** Register the settings. */
function intelligent_code_assistant_register_settings() {
	register_setting(
		'intelligent_code_assistant_settings',
		'ica_visitor_ai_enabled',
		array(
			'type'              => 'string',
			'sanitize_callback' => static function ( $value ) {
				return $value ? '1' : '0';
			},
			'default'           => '1',
		)
	);
	register_setting(
		'intelligent_code_assistant_settings',
		'ica_analytics_enabled',
		array(
			'type'              => 'string',
			'sanitize_callback' => static function ( $value ) {
				return $value ? '1' : '0';
			},
			'default'           => '1',
		)
	);
	register_setting(
		'intelligent_code_assistant_settings',
		'ica_analytics_retention_days',
		array(
			'type'              => 'string',
			'sanitize_callback' => static function ( $value ) {
				return (string) min( 3650, absint( $value ) );
			},
			'default'           => '0',
		)
	);
}
add_action( 'admin_init', 'intelligent_code_assistant_register_settings' );

/** Add the Settings screen under the Intelligent Code menu. */
function intelligent_code_assistant_add_settings_page() {
	add_submenu_page(
		'intelligent-code-assistant',
		__( 'Settings', 'intelligent-code-assistant' ),
		__( 'Settings', 'intelligent-code-assistant' ),
		'manage_options',
		'intelligent-code-assistant-settings',
		'intelligent_code_assistant_render_settings_page'
	);
}
add_action( 'admin_menu', 'intelligent_code_assistant_add_settings_page', 30 );

/** Render the Settings screen. */
function intelligent_code_assistant_render_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to change these settings.', 'intelligent-code-assistant' ) );
	}

	$visitor_ai = '1' === (string) get_option( 'ica_visitor_ai_enabled', '1' );
	$analytics  = '1' === (string) get_option( 'ica_analytics_enabled', '1' );
	$retention  = (int) get_option( 'ica_analytics_retention_days', 0 );
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Intelligent Code settings', 'intelligent-code-assistant' ); ?></h1>
		<form method="post" action="options.php">
			<?php settings_fields( 'intelligent_code_assistant_settings' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Visitor AI', 'intelligent-code-assistant' ); ?></th>
					<td>
						<input type="hidden" name="ica_visitor_ai_enabled" value="0" />
						<label>
							<input type="checkbox" name="ica_visitor_ai_enabled" value="1" <?php checked( $visitor_ai ); ?> />
							<?php esc_html_e( 'Let visitors use "Ask about this code" and suggested questions', 'intelligent-code-assistant' ); ?>
						</label>
						<p class="description"><?php esc_html_e( 'Each question is sent to the AI provider your site uses and counts towards that provider\'s usage or credits. Requests are rate limited. When this is off, visitors do not see the Ask option; explanations and knowledge checks that editors have already generated keep working. If you use page caching, clear it after changing this.', 'intelligent-code-assistant' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Reader analytics', 'intelligent-code-assistant' ); ?></th>
					<td>
						<input type="hidden" name="ica_analytics_enabled" value="0" />
						<label>
							<input type="checkbox" name="ica_analytics_enabled" value="1" <?php checked( $analytics ); ?> />
							<?php esc_html_e( 'Record how readers use code blocks (powers the Intelligent Code dashboard)', 'intelligent-code-assistant' ); ?>
						</label>
						<p class="description"><?php esc_html_e( 'Stores the action (such as copy or question), the article, the code block and, for questions, the question text. It does not store names, email addresses, IP addresses or cookies.', 'intelligent-code-assistant' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="ica_analytics_retention_days"><?php esc_html_e( 'Keep analytics for', 'intelligent-code-assistant' ); ?></label></th>
					<td>
						<input type="number" min="0" max="3650" id="ica_analytics_retention_days" name="ica_analytics_retention_days" value="<?php echo esc_attr( $retention ); ?>" class="small-text" />
						<?php esc_html_e( 'days', 'intelligent-code-assistant' ); ?>
						<p class="description"><?php esc_html_e( 'Older events are deleted automatically each day. Use 0 to keep them until you delete the plugin.', 'intelligent-code-assistant' ); ?></p>
					</td>
				</tr>
			</table>
			<?php submit_button(); ?>
		</form>
	</div>
	<?php
}

/**
 * Add a Settings link on the Plugins screen.
 *
 * @param string[] $links Existing action links.
 * @return string[]
 */
function intelligent_code_assistant_plugin_action_links( $links ) {
	$url = admin_url( 'admin.php?page=intelligent-code-assistant-settings' );
	array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'intelligent-code-assistant' ) . '</a>' );
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( dirname( __DIR__ ) . '/intelligent-code-assistant.php' ), 'intelligent_code_assistant_plugin_action_links' );

/** Delete analytics older than the retention period. */
function intelligent_code_assistant_prune_analytics() {
	global $wpdb;

	$days = (int) get_option( 'ica_analytics_retention_days', 0 );
	if ( $days < 1 ) {
		return;
	}

	$table  = $wpdb->prefix . 'ica_analytics';
	$cutoff = gmdate( 'Y-m-d H:i:s', intelligent_code_assistant_local_now() - $days * DAY_IN_SECONDS );

	$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE created_at < %s", $cutoff ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name comes from $wpdb->prefix.
}
add_action( 'intelligent_code_assistant_prune_analytics', 'intelligent_code_assistant_prune_analytics' );

/** Make sure the daily clean-up is scheduled. */
function intelligent_code_assistant_schedule_prune() {
	if ( ! wp_next_scheduled( 'intelligent_code_assistant_prune_analytics' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'intelligent_code_assistant_prune_analytics' );
	}
}
add_action( 'init', 'intelligent_code_assistant_schedule_prune' );

/** Suggest wording for the site's privacy policy page. */
function intelligent_code_assistant_add_privacy_policy_content() {
	if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
		return;
	}

	$content  = '<h3>' . esc_html__( 'Intelligent Code Assistant', 'intelligent-code-assistant' ) . '</h3>';
	$content .= '<p class="privacy-policy-tutorial">' . esc_html__( 'Suggested text. Edit it to match your settings.', 'intelligent-code-assistant' ) . '</p>';
	$content .= '<p>' . esc_html__( 'Code blocks on this site include an optional assistant. When a visitor asks a question about a piece of code, the question and the code are sent to the AI provider this site uses, which then processes them under its own privacy policy. We do not send names, email addresses or other account details with the question.', 'intelligent-code-assistant' ) . '</p>';
	$content .= '<p>' . esc_html__( 'If reader analytics are switched on, we record which actions readers take on code blocks (for example copying code or asking a question), the article and code block involved and, for questions, the text of the question. We do not store names, email addresses, IP addresses or cookies for this. To limit abuse we keep a short-lived, one-way hashed fingerprint of the visitor\'s network address and browser for a few minutes to rate limit requests. A reader\'s progress marks and display preferences are kept in their own browser storage.', 'intelligent-code-assistant' ) . '</p>';

	wp_add_privacy_policy_content( __( 'Intelligent Code Assistant', 'intelligent-code-assistant' ), wp_kses_post( $content ) );
}
add_action( 'admin_init', 'intelligent_code_assistant_add_privacy_policy_content' );
