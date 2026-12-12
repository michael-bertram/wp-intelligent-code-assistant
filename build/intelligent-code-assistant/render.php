<?php
/**
 * Render Template: Intelligent Code Assistant block.
 *
 * Provides the code presentation UI and optional inline AI assistant
 * for technical tutorial content.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Load Prism only on pages that actually render this block.
if ( function_exists( 'intelligent_code_assistant_enqueue_prism' ) ) {
	intelligent_code_assistant_enqueue_prism();
}

( static function ( $attributes, $content, $block ) {
$persistent_id = ! empty( $attributes['id'] )
	? $attributes['id']
	: wp_unique_id( 'ica-code-' );

$show_badge                = $attributes['showLanguageBadge'] ?? true;
$code_example_id           = isset( $attributes['codeExampleId'] ) ? absint( $attributes['codeExampleId'] ) : 0;
$code_lang                 = isset( $attributes['codeLanguage'] ) ? sanitize_text_field( $attributes['codeLanguage'] ) : '';
$filename                  = isset( $attributes['filename'] ) ? sanitize_file_name( $attributes['filename'] ) : '';
$is_dark                   = $attributes['isDarkMode'] ?? false;
$is_compact                = $attributes['isCompact'] ?? false;
$font_size                 = $attributes['fontSize'] ?? '14px';
$max_height                = $attributes['maxHeight'] ?? 'none';
$show_lines                = $attributes['showLineNumbers'] ?? false;
$highlight_lines           = $attributes['highlightLines'] ?? '';
$enable_ai_assistant       = $attributes['enableAIAssistant'] ?? false;
$assistant_accent          = isset( $attributes['assistantAccentColor'] ) ? sanitize_hex_color( $attributes['assistantAccentColor'] ) : '';
$assistant_dim_page        = $attributes['assistantDimPage'] ?? true;
$assistant_suggestions     = $attributes['assistantSuggestions'] ?? true;
$starter_questions         = array();

if ( ! empty( $attributes['assistantStarterQuestions'] ) && is_string( $attributes['assistantStarterQuestions'] ) ) {
	foreach ( preg_split( '/\R+/', $attributes['assistantStarterQuestions'] ) as $starter_question ) {
		$starter_question = sanitize_text_field( $starter_question );

		if ( '' !== $starter_question ) {
			$starter_questions[] = mb_substr( $starter_question, 0, 160 );
		}

		if ( 3 === count( $starter_questions ) ) {
			break;
		}
	}
}

$tutorial_context_override = isset( $attributes['tutorialContextOverride'] )
	? sanitize_textarea_field( $attributes['tutorialContextOverride'] )
	: '';
$generated_explanation       = isset( $attributes['generatedExplanation'] ) ? sanitize_textarea_field( $attributes['generatedExplanation'] ) : '';
$generated_line_explanations = isset( $attributes['generatedLineExplanations'] ) && is_array( $attributes['generatedLineExplanations'] ) ? $attributes['generatedLineExplanations'] : array();
$generated_knowledge_check   = isset( $attributes['generatedKnowledgeCheck'] ) && is_array( $attributes['generatedKnowledgeCheck'] ) ? $attributes['generatedKnowledgeCheck'] : array();

$generated_line_explanations = array_map( 'sanitize_textarea_field', $generated_line_explanations );
$generated_check_options     = isset( $generated_knowledge_check['options'] ) && is_array( $generated_knowledge_check['options'] )
	? array_values( array_map( 'sanitize_text_field', $generated_knowledge_check['options'] ) )
	: array();

$theme_class   = $is_dark ? 'dark-theme' : '';
$compact_class = $is_compact ? 'is-compact' : '';
$lines_class   = $show_lines ? 'has-line-numbers' : '';

$accent_style  = $assistant_accent ? sprintf( ' --ica-accent: %s;', $assistant_accent ) : '';
$inline_styles = sprintf(
	'style="--editor-code-font-size: %s; --panel-max-height: %s;%s"',
	esc_attr( $font_size ),
	esc_attr( $max_height ),
	esc_attr( $accent_style )
);

$inner_blocks = $block->parsed_block['innerBlocks'] ?? array();
$title_html   = '';
$content_html = '';

foreach ( $inner_blocks as $inner_block ) {
	if ( isset( $inner_block['blockName'] ) && 'ica/code-header' === $inner_block['blockName'] ) {
		$title_html = render_block( $inner_block );
	} elseif ( isset( $inner_block['blockName'] ) && 'ica/code-content' === $inner_block['blockName'] ) {
		$content_html = render_block( $inner_block );
	}
}

$code_title = trim( wp_strip_all_tags( $title_html ) );
if ( '' === $filename && '' !== $code_title ) {
    $filename = $code_title;
}

$character_count = 0;
$line_count       = 1;
$raw_code_text    = '';

if ( ! empty( $content_html ) ) {
	$clean_breaks = preg_replace( '/<br\s*\/?>/i', "\n", $content_html );
	$clean_breaks = preg_replace( '/<\/p><p>/i', "\n", $clean_breaks );
	$clean_breaks = preg_replace( '/<\/div><div>/i', "\n", $clean_breaks );

	$raw_code_text = str_replace(
		"\r",
		'',
		html_entity_decode( strip_tags( $clean_breaks ), ENT_QUOTES | ENT_HTML5, 'UTF-8' )
	);
	$character_count = strlen( $raw_code_text );

	$count_lines = explode( "\n", $raw_code_text );
	while ( ! empty( $count_lines ) && '' === end( $count_lines ) ) {
		array_pop( $count_lines );
	}
	$line_count = ! empty( $count_lines ) ? count( $count_lines ) : 1;
}

$code_lines = explode( "\n", $raw_code_text );

$prism_lang_map = array(
	'PHP'        => 'php',
	'JavaScript' => 'javascript',
	'JS'         => 'javascript',
	'CSS'        => 'css',
	'HTML'       => 'markup',
	'JSON'       => 'json',
	'SQL'        => 'sql',
	'Bash'       => 'bash',
);

$selected_lang = $prism_lang_map[ $code_lang ] ?? 'plaintext';
?>

<div
	data-wp-interactive="ica"
	data-wp-init="callbacks.initTask"
	data-wp-class--complete="context.isComplete"
	data-ai-assistant-enabled="<?php echo $enable_ai_assistant ? 'true' : 'false'; ?>"
	data-ai-assistant-dim="<?php echo $assistant_dim_page ? 'true' : 'false'; ?>"
	<?php echo $inline_styles; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	<?php
	echo get_block_wrapper_attributes(
		array(
			'class' => esc_attr(
				trim(
					"wp-block-ica-intelligent-code-assistant-editor $theme_class $compact_class $lines_class"
				)
			),
		)
	);
	?>
	<?php
	echo wp_interactivity_data_wp_context(
		array(
			'id'                       => $persistent_id,
			'isOpen'                   => false,
			'openText'                 => '+',
			'closeText'                => '-',
			'toggleText'               => '+',
			'isComplete'               => false,
			'isCopied'                 => false,
			'aiAssistantEnabled'       => $enable_ai_assistant,
			'aiAssistantOpen'          => false,
			'aiAssistantView'          => 'menu',
			'isExplaining'             => false,
			'isAnalyzingExplanation'   => false,
			'explanationText'          => $generated_explanation,
			'explanationItems'         => array_values( array_filter( array_map( 'trim', preg_split( '/\\R+/', $generated_explanation ) ) ) ),
			'explanationError'         => '',
			'selectedLineNumber'       => 0,
			'selectedLineText'         => '',
			'isExplainingLine'         => false,
			'isAnalyzingLine'          => false,
			'lineExplanation'          => '',
			'lineExplanationError'     => '',
			'generatedLineExplanations'=> $generated_line_explanations,
			'generatedLineExplanationsJson' => wp_json_encode( $generated_line_explanations ),
			'activeCodeText'           => $raw_code_text,
			'rawCodeText'              => $raw_code_text,
			'postId'                   => get_the_ID(),
			'codeExampleId'            => $code_example_id,
			'codeLanguage'             => $code_lang,
			'codeFilename'             => $filename,
			'codeTitle'                => $code_title,
			'tutorialContext'          => $tutorial_context_override,
			'highlightLines'           => $highlight_lines,
			'completeText'             => esc_html__( 'Done', 'intelligent-code-assistant' ),
			'isAskingCode'             => false,
			'isSubmittingQuestion'     => false,
			'codeQuestion'             => '',
			'codeAnswer'               => '',
			'codeQuestionError'        => '',
			'suggestedQuestions'       => array(),
			'suggestionsEnabled'       => (bool) $assistant_suggestions,
			'starterQuestions'         => $starter_questions,
			'readerTheme'              => 'auto',
			'readerTextSize'           => 'md',
			'isAnswerCopied'           => false,
			'isLoadingSuggestions'     => false,
			'suggestionsLoaded'        => false,
			'isAssistantExpanded'      => false,
			'expandLabel'              => __( 'Expand Code Assistant', 'intelligent-code-assistant' ),
			'collapseLabel'            => __( 'Reduce Code Assistant size', 'intelligent-code-assistant' ),
			'isCheckingUnderstanding'  => false,
			'isGeneratingCheck'        => false,
			'checkQuestion'            => isset( $generated_knowledge_check['question'] ) ? sanitize_text_field( $generated_knowledge_check['question'] ) : '',
			'checkOptions'             => $generated_check_options,
			'checkOption0'             => $generated_check_options[0] ?? '',
			'checkOption1'             => $generated_check_options[1] ?? '',
			'checkOption2'             => $generated_check_options[2] ?? '',
			'checkCorrectAnswer'       => isset( $generated_knowledge_check['correctAnswer'] ) ? absint( $generated_knowledge_check['correctAnswer'] ) : null,
			'checkExplanation'         => isset( $generated_knowledge_check['explanation'] ) ? sanitize_textarea_field( $generated_knowledge_check['explanation'] ) : '',
			'selectedCheckAnswer'      => null,
			'hasAnsweredCheck'         => false,
			'isCheckCorrect'           => false,
			'checkError'               => '',
		)
	);
	?>
>
	<div class="editor-combined-container">

		<div class="code-header">
			<div class="code-title-container">
				<div class="code-title">
					<?php
					if ( ! empty( trim( strip_tags( $title_html ) ) ) ) {
						echo wp_kses_post( $title_html );
					} elseif ( '' !== $filename ) {
						echo '<h3>' . esc_html( $filename ) . '</h3>';
					} else {
						echo '<h3>' . esc_html__( 'Untitled Snippet', 'intelligent-code-assistant' ) . '</h3>';
					}
					?>
				</div>

				<?php if ( true === $show_badge && '' !== $code_lang ) : ?>
					<span class="code-badge lang-<?php echo esc_attr( strtolower( $code_lang ) ); ?>">
						<?php echo esc_html( $code_lang ); ?>
					</span>
				<?php endif; ?>
			</div>

			<div class="code-actions">
				<button
					class="copy-button"
					type="button"
					data-wp-on--click="actions.copyToClipboard"
					data-wp-class--copied="context.isCopied"
					aria-label="<?php esc_attr_e( 'Copy code to clipboard', 'intelligent-code-assistant' ); ?>"
				>
					<svg class="icon-copy" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
						<rect x="9" y="9" width="13" height="13" rx="2" ry="2"></rect>
						<path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"></path>
					</svg>
					<svg class="icon-check" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
						<polyline points="20 6 9 17 4 12"></polyline>
					</svg>
				</button>

				<button
					class="toggle-button"
					type="button"
					data-wp-on--click="actions.toggleOpen"
					aria-label="<?php esc_attr_e( 'Toggle code visibility', 'intelligent-code-assistant' ); ?>"
				>
					<span data-wp-text="context.toggleText"></span>
				</button>
			</div>
		</div>

		<div class="editor-inner-blocks-wrapper" data-wp-class--active="context.isOpen">
			<div class="panel-scroll-container">
				<div class="panel-content-flex-wrapper">

					<?php if ( $show_lines ) : ?>
						<div class="line-numbers-gutter" aria-hidden="true">
							<?php for ( $i = 1; $i <= $line_count; $i++ ) : ?>
								<span><?php echo esc_html( $i ); ?></span>
							<?php endfor; ?>
						</div>
					<?php endif; ?>

					<div class="panel-content">
						<pre class="code-lines"><?php foreach ( $code_lines as $index => $line ) : ?><code
							class="code-line language-<?php echo esc_attr( $selected_lang ); ?>"
							data-line-number="<?php echo esc_attr( $index + 1 ); ?>"
							tabindex="0"
						><?php echo esc_html( $line ); ?></code><?php endforeach; ?></pre>

						<?php if ( $enable_ai_assistant ) : ?>
							<div class="line-ai-actions" data-wp-bind--hidden="!context.selectedLineNumber">
								<span class="selected-line-label">
									<?php esc_html_e( 'Selected:', 'intelligent-code-assistant' ); ?>
									<strong>
										<?php esc_html_e( 'Line', 'intelligent-code-assistant' ); ?>
										<span data-wp-text="context.selectedLineNumber"></span>
									</strong>
								</span>

								<button
									type="button"
									class="explain-line-button"
									data-wp-on--click="actions.explainLine"
									data-wp-bind--disabled="context.isAnalyzingLine"
								>
									<span data-wp-bind--hidden="context.isAnalyzingLine">
										<?php esc_html_e( 'Explain this line', 'intelligent-code-assistant' ); ?>
									</span>
									<span data-wp-bind--hidden="!context.isAnalyzingLine">
										<?php esc_html_e( 'Opening explanation…', 'intelligent-code-assistant' ); ?>
									</span>
								</button>
							</div>
						<?php endif; ?>
					</div>
				</div>
			</div>
		</div>

		<?php if ( $enable_ai_assistant ) : ?>
			<div
				class="code-explanation-drawer ai-assistant-drawer"
				data-wp-bind--hidden="!context.aiAssistantOpen"
				data-wp-class--is-expanded="context.isAssistantExpanded"
				data-wp-bind--data-reader-theme="context.readerTheme"
				data-wp-bind--data-reader-size="context.readerTextSize"
				data-reader-theme="auto"
				data-reader-size="md"
			>
				<div class="explanation-inner ai-assistant-inner">
					<div class="explanation-header ai-assistant-header">
						<div class="explanation-title">
							<span class="ai-sparkle-icon" aria-hidden="true">✦</span>
							<span><?php esc_html_e( 'Code Assistant', 'intelligent-code-assistant' ); ?></span>
						</div>

						<div class="ai-assistant-header-actions">
							<button
								type="button"
								class="explanation-close-btn ai-assistant-pref-btn"
								data-wp-on--click="actions.cycleReaderTheme"
								data-wp-bind--aria-label="state.readerThemeLabel"
								data-wp-bind--title="state.readerThemeLabel"
								aria-label="<?php esc_attr_e( 'Theme: match code block', 'intelligent-code-assistant' ); ?>"
								title="<?php esc_attr_e( 'Theme: match code block', 'intelligent-code-assistant' ); ?>"
							>
								<svg width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><circle cx="8" cy="8" r="5.5"/><path d="M8 2.5a5.5 5.5 0 0 1 0 11z" fill="currentColor"/></svg>
							</button>

							<button
								type="button"
								class="explanation-close-btn ai-assistant-pref-btn ai-assistant-size-btn"
								data-wp-on--click="actions.cycleReaderTextSize"
								data-wp-bind--aria-label="state.readerTextSizeLabel"
								data-wp-bind--title="state.readerTextSizeLabel"
								aria-label="<?php esc_attr_e( 'Text size: medium', 'intelligent-code-assistant' ); ?>"
								title="<?php esc_attr_e( 'Text size: medium', 'intelligent-code-assistant' ); ?>"
							>
								<span aria-hidden="true"><small>A</small><strong>A</strong></span>
							</button>

							<button
								type="button"
								class="explanation-close-btn ai-assistant-expand-btn"
								data-wp-on--click="actions.toggleAssistantExpanded"
								data-wp-bind--aria-pressed="context.isAssistantExpanded"
								data-wp-bind--aria-label="state.expandToggleLabel"
								data-wp-bind--title="state.expandToggleLabel"
								aria-pressed="false"
								aria-label="<?php esc_attr_e( 'Expand Code Assistant', 'intelligent-code-assistant' ); ?>"
								title="<?php esc_attr_e( 'Expand Code Assistant', 'intelligent-code-assistant' ); ?>"
							>
								<span data-wp-bind--hidden="context.isAssistantExpanded" aria-hidden="true">
									<svg width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" focusable="false"><path d="M9.5 2.5h4v4M6.5 13.5h-4v-4M13.5 2.5l-4.5 4.5M2.5 13.5L7 9"/></svg>
								</span>
								<span data-wp-bind--hidden="!context.isAssistantExpanded" hidden aria-hidden="true">
									<svg width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" focusable="false"><path d="M13.5 6.5h-4v-4M2.5 9.5h4v4M9.5 6.5l4-4M6.5 9.5l-4 4"/></svg>
								</span>
							</button>

							<button
								type="button"
								class="explanation-close-btn"
								data-wp-on--click="actions.closeAssistant"
								aria-label="<?php esc_attr_e( 'Close Code Assistant', 'intelligent-code-assistant' ); ?>"
							>&times;</button>
						</div>
					</div>

					<div class="ai-assistant-view" data-wp-bind--hidden="!state.isAssistantMenu">
						<p><?php esc_html_e( 'What would you like help with?', 'intelligent-code-assistant' ); ?></p>
						<div class="code-footer-actions">
							<button type="button" class="explain-button" data-wp-on--click="actions.explainCode">
								<?php esc_html_e( 'Explain this code', 'intelligent-code-assistant' ); ?>
							</button>
							<?php if ( ! function_exists( 'intelligent_code_assistant_reader_ai_available_to_current_user' ) || intelligent_code_assistant_reader_ai_available_to_current_user() ) : ?>
							<button type="button" class="ask-code-button" data-wp-on--click="actions.showAskCode">
								<?php esc_html_e( 'Ask about this code', 'intelligent-code-assistant' ); ?>
							</button>
							<?php endif; ?>
							<button type="button" class="check-understanding-button" data-wp-on--click="actions.generateUnderstandingCheck">
								<?php esc_html_e( 'Check understanding', 'intelligent-code-assistant' ); ?>
							</button>
							<button
								type="button"
								class="explain-line-button"
								data-wp-on--click="actions.explainLine"
								data-wp-bind--hidden="!context.selectedLineNumber"
							>
								<?php esc_html_e( 'Explain selected line', 'intelligent-code-assistant' ); ?>
							</button>
						</div>
					</div>

					<div class="ai-assistant-view" data-wp-bind--hidden="!state.isAssistantExplain">
						<button type="button" class="explanation-close-btn" data-wp-on--click="actions.showAssistantMenu">
							← <?php esc_html_e( 'Back', 'intelligent-code-assistant' ); ?>
						</button>
						<h3><?php esc_html_e( 'Explain this code', 'intelligent-code-assistant' ); ?></h3>

						<div
							class="explanation-loading-container"
							data-wp-bind--hidden="!context.isAnalyzingExplanation"
							data-wp-class--is-hidden="!context.isAnalyzingExplanation"
							aria-live="polite"
						>
							<div class="spinner-status-bar">
								<span class="spinner-icon" aria-hidden="true"></span>
								<span class="spinner-text"><?php esc_html_e( 'Analyzing code logic with AI…', 'intelligent-code-assistant' ); ?></span>
							</div>
						</div>

						<div
							class="explanation-content"
							data-wp-bind--hidden="context.isAnalyzingExplanation || !context.explanationItems.length"
						>
							<div class="explanation-formatted-list">
								<template data-wp-each="context.explanationItems">
									<div class="explanation-bullet-item">
										<span class="bullet-badge" aria-hidden="true"></span>
										<div class="bullet-text" data-wp-text="context.item"></div>
									</div>
								</template>
							</div>
						</div>

						<div class="explanation-error-card" data-wp-bind--hidden="!context.explanationError" role="alert">
							<span data-wp-text="context.explanationError"></span>
						</div>
					</div>

					<div class="ai-assistant-view" data-wp-bind--hidden="!state.isAssistantExplainLine">
						<button type="button" class="explanation-close-btn" data-wp-on--click="actions.showAssistantMenu">
							← <?php esc_html_e( 'Back', 'intelligent-code-assistant' ); ?>
						</button>
						<h3>
							<?php esc_html_e( 'Explain line', 'intelligent-code-assistant' ); ?>
							<span data-wp-text="context.selectedLineNumber"></span>
						</h3>

						<div class="line-explanation-loading" data-wp-bind--hidden="!context.isAnalyzingLine">
							<span class="spinner-icon" aria-hidden="true"></span>
							<?php esc_html_e( 'Explaining selected line…', 'intelligent-code-assistant' ); ?>
						</div>

						<div class="line-explanation-content" data-wp-bind--hidden="context.isAnalyzingLine || !context.lineExplanation">
							<p data-wp-text="context.lineExplanation"></p>
						</div>

						<div class="line-explanation-error" data-wp-bind--hidden="!context.lineExplanationError" role="alert">
							<p data-wp-text="context.lineExplanationError"></p>
						</div>
					</div>

					<div class="ai-assistant-view" data-wp-bind--hidden="!state.isAssistantAsk">
						<button type="button" class="explanation-close-btn" data-wp-on--click="actions.showAssistantMenu">
							← <?php esc_html_e( 'Back', 'intelligent-code-assistant' ); ?>
						</button>
						<h3><?php esc_html_e( 'Ask about this code', 'intelligent-code-assistant' ); ?></h3>

						<div class="ask-code-suggestions-loading" role="status" data-wp-bind--hidden="!context.isLoadingSuggestions" hidden>
							<?php esc_html_e( 'Thinking of questions you could ask…', 'intelligent-code-assistant' ); ?>
						</div>

						<div class="ask-code-suggestions" data-wp-bind--hidden="!context.suggestedQuestions.length" hidden>
							<p class="ask-code-suggestions-label"><span aria-hidden="true">✦</span> <?php esc_html_e( 'Try asking', 'intelligent-code-assistant' ); ?></p>
							<div class="ask-code-suggestion-list">
								<template data-wp-each="context.suggestedQuestions">
									<button
										type="button"
										class="ask-code-suggestion"
										data-wp-on--click="actions.askSuggestedQuestion"
										data-wp-bind--disabled="context.isSubmittingQuestion"
										data-wp-text="context.item"
									></button>
								</template>
							</div>
						</div>

						<label for="<?php echo esc_attr( $persistent_id . '-question' ); ?>" class="ask-code-label">
							<?php esc_html_e( 'What would you like to know?', 'intelligent-code-assistant' ); ?>
						</label>

						<textarea
							id="<?php echo esc_attr( $persistent_id . '-question' ); ?>"
							class="ask-code-input"
							rows="3"
							data-wp-on--input="actions.handleCodeQuestionInput"
							data-wp-bind--value="context.codeQuestion"
							placeholder="<?php esc_attr_e( 'For example: Why is wp_unslash() needed here?', 'intelligent-code-assistant' ); ?>"
						></textarea>

						<div class="ask-code-actions">
							<button
								type="button"
								class="ask-code-submit"
								data-wp-on--click="actions.submitCodeQuestion"
								data-wp-bind--disabled="context.isSubmittingQuestion"
							>
								<span data-wp-bind--hidden="context.isSubmittingQuestion"><?php esc_html_e( 'Ask AI', 'intelligent-code-assistant' ); ?></span>
								<span data-wp-bind--hidden="!context.isSubmittingQuestion"><?php esc_html_e( 'Thinking…', 'intelligent-code-assistant' ); ?></span>
							</button>
						</div>

						<div class="ask-code-response" data-wp-bind--hidden="!context.codeAnswer">
							<div class="ask-code-response-head">
								<div class="ask-code-response-title"><?php esc_html_e( 'Answer', 'intelligent-code-assistant' ); ?></div>
								<button type="button" class="ask-code-copy-answer" data-wp-on--click="actions.copyAnswer">
									<span data-wp-bind--hidden="context.isAnswerCopied"><?php esc_html_e( 'Copy answer', 'intelligent-code-assistant' ); ?></span>
									<span data-wp-bind--hidden="!context.isAnswerCopied" hidden><?php esc_html_e( 'Copied', 'intelligent-code-assistant' ); ?></span>
								</button>
							</div>
							<p data-wp-text="context.codeAnswer"></p>
						</div>

						<div class="ask-code-error" role="alert" data-wp-bind--hidden="!context.codeQuestionError">
							<p data-wp-text="context.codeQuestionError"></p>
						</div>
					</div>

					<div class="ai-assistant-view" data-wp-bind--hidden="!state.isAssistantCheck">
						<button type="button" class="explanation-close-btn" data-wp-on--click="actions.showAssistantMenu">
							← <?php esc_html_e( 'Back', 'intelligent-code-assistant' ); ?>
						</button>
						<h3><?php esc_html_e( 'Check your understanding', 'intelligent-code-assistant' ); ?></h3>

						<div class="understanding-check-loading" data-wp-bind--hidden="!context.isGeneratingCheck">
							<?php esc_html_e( 'Creating a question from this code…', 'intelligent-code-assistant' ); ?>
						</div>

						<div class="understanding-check-content" data-wp-bind--hidden="!context.checkQuestion">
							<p class="understanding-check-question" data-wp-text="context.checkQuestion"></p>

							<div class="understanding-check-options" role="group" aria-label="<?php esc_attr_e( 'Choose an answer', 'intelligent-code-assistant' ); ?>">
								<button type="button" class="understanding-check-option" data-answer-index="0" data-wp-on--click="actions.selectCheckAnswer" data-wp-bind--disabled="context.hasAnsweredCheck" data-wp-class--is-correct="state.isCheckOption0Correct" data-wp-class--is-incorrect="state.isCheckOption0Incorrect">
									<span><?php echo esc_html( $generated_check_options[0] ?? '' ); ?></span>
								</button>
								<button type="button" class="understanding-check-option" data-answer-index="1" data-wp-on--click="actions.selectCheckAnswer" data-wp-bind--disabled="context.hasAnsweredCheck" data-wp-class--is-correct="state.isCheckOption1Correct" data-wp-class--is-incorrect="state.isCheckOption1Incorrect">
									<span><?php echo esc_html( $generated_check_options[1] ?? '' ); ?></span>
								</button>
								<button type="button" class="understanding-check-option" data-answer-index="2" data-wp-on--click="actions.selectCheckAnswer" data-wp-bind--disabled="context.hasAnsweredCheck" data-wp-class--is-correct="state.isCheckOption2Correct" data-wp-class--is-incorrect="state.isCheckOption2Incorrect">
									<span><?php echo esc_html( $generated_check_options[2] ?? '' ); ?></span>
								</button>
							</div>

							<div class="understanding-check-feedback" data-wp-bind--hidden="!context.hasAnsweredCheck" aria-live="polite">
								<div class="understanding-check-correct" data-wp-bind--hidden="!context.isCheckCorrect"><strong><?php esc_html_e( 'Correct!', 'intelligent-code-assistant' ); ?></strong></div>
								<div class="understanding-check-incorrect" data-wp-bind--hidden="context.isCheckCorrect"><strong><?php esc_html_e( 'Not quite.', 'intelligent-code-assistant' ); ?></strong></div>
								<p class="understanding-check-explanation" data-wp-text="context.checkExplanation"></p>
							</div>
						</div>

						<div class="understanding-check-error" role="alert" data-wp-bind--hidden="!context.checkError">
							<p data-wp-text="context.checkError"></p>
						</div>
					</div>
				</div>
			</div>
		<?php endif; ?>

		<div class="code-footer">
			<div class="code-analytics-meta">
				<span>
					<?php
					echo esc_html(
						sprintf(
							/* translators: %s, %d: values inserted into the message (names or counts). */
							_n( '%d line', '%d lines', $line_count, 'intelligent-code-assistant' ),
							$line_count
						)
					);
					?>
				</span>
				<span class="meta-divider">•</span>
				<span>
					<?php
					echo esc_html(
						sprintf(
							/* translators: %s, %d: values inserted into the message (names or counts). */
							__( '%s chars', 'intelligent-code-assistant' ),
							number_format( $character_count )
						)
					);
					?>
				</span>
			</div>

			<div class="code-footer-actions">
				<?php if ( $enable_ai_assistant ) : ?>
					<div class="ai-assistant-attention">
						<button
							type="button"
							class="explain-button ai-assistant-button"
							data-wp-on--click="actions.openAssistant"
							data-wp-class--active="context.aiAssistantOpen"
						>
							<span aria-hidden="true">✦</span>
							<span><?php esc_html_e( 'Code Assistant', 'intelligent-code-assistant' ); ?></span>
						</button>
					</div>
				<?php endif; ?>

				<button
					type="button"
					class="complete-toggle-btn"
					data-wp-on--click="actions.toggleComplete"
					data-wp-class--is-completed="context.isComplete"
				>
					<span data-wp-text="context.completeText"></span>
				</button>
			</div>
		</div>
	</div>
</div>
<?php
} )( $attributes, $content, $block );
