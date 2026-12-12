<?php
/** AI interpretation endpoint for concept-level Code Snippet analytics. */
if ( ! defined( 'ABSPATH' ) ) { exit; }
add_action( 'rest_api_init', function () {
	register_rest_route( 'intelligent-code-assistant/v1', '/analyze-code-example-insights', array(
		'methods' => WP_REST_Server::CREATABLE,
		'callback' => function ( WP_REST_Request $request ) {
			$id=absint($request->get_param('codeExampleId'));$post=get_post($id);
			if(!$post||'code_snippet'!==$post->post_type||in_array($post->post_status,array('trash','auto-draft'),true))return new WP_Error('invalid_code_example',__('A valid Code Snippet ID is required.','intelligent-code-assistant'),array('status'=>400));
			/* translators: %s, %d: values inserted into the message (names or counts). */
			$summary=intelligent_code_assistant_get_code_example_analytics_summary($id);$title=get_the_title($id)?:sprintf(__('Code Snippet #%d','intelligent-code-assistant'),$id);
			/* translators: %s, %d: values inserted into the message (names or counts). */
			$result=intelligent_code_assistant_execute_reader_insights_ability(array('articleTitle'=>sprintf(__('Code Snippet: %s (across all referencing articles)','intelligent-code-assistant'),$title),'summary'=>$summary));
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			$result['generatedAt'] = current_time( 'c' );
			$result['analyticsTotalInteractions'] = absint( $summary['totalInteractions'] ?? 0 );
			update_post_meta( $id, '_ica_reader_insights', $result );
			return rest_ensure_response( $result );
		},
		'permission_callback'=>function(WP_REST_Request $request){$id=absint($request->get_param('codeExampleId'));$post=get_post($id);return $id>0&&$post&&'code_snippet'===$post->post_type&&!in_array($post->post_status,array('trash','auto-draft'),true)&&current_user_can('edit_post',$id);},
		'args'=>array('codeExampleId'=>array('required'=>true,'type'=>'integer','minimum'=>1,'sanitize_callback'=>'absint')),
	) );
} );
