<?php
/**
 * CI-only HTTP adapter for the owned disposable draft. Never packaged.
 *
 * Exercises a restricted synthetic form protocol at real classic admin,
 * Heartbeat and core REST URLs. NOT a complete WordPress or Avada save-route
 * interceptor. Unknown AJAX actions, plugin routes and nonparticipating
 * writers are outside this experiment.
 */
use AvadaMcp\Foundation\DraftWriteGate;
use AvadaMcp\Tests\LocalDraftEditExperiment as Edit;

if(PHP_SAPI!=='cli-server'||wp_get_environment_type()!=='local'||
    !in_array($_SERVER['REMOTE_ADDR']??'', ['127.0.0.1','::1'],true)||
    !defined('CLASSIC_AVADA_MCP_LOCAL_DRAFT_SCOPE')||
    !is_string(getenv('MCP_CI_GENERATION_FILE'))){return;}
$fixture=filter_var(getenv('MCP_CI_HTTP_EDITOR_ID'),FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
$source=getenv('GITHUB_WORKSPACE');
if(!$fixture||!is_string($source)||!is_file($source.'/tests/integration/LocalDraftEditExperiment.php')){return;}
define('CLASSIC_AVADA_MCP_CI_HTTP_ENTRY',true);
define('CLASSIC_AVADA_MCP_CI_EDIT_FIXTURE',$fixture);
require_once $source.'/tests/integration/LocalDraftEditExperiment.php';
add_filter('theme_page_templates',static function(array $templates):array{
    $templates['100-width.php']='Synthetic full-width fixture';return $templates;
});

function ci_editor_http_authorized():bool{
    return DraftWriteGate::authorized()&&current_user_can('edit_post',CLASSIC_AVADA_MCP_CI_EDIT_FIXTURE);
}
function ci_editor_http_status(array $result):int{
    return match($result['status']??null){
        'saved','revision_only','lock_refreshed','opened'=>200,
        'conflict'=>409,
        'needs_review','rolled_back'=>500,
        'refused'=>403,
        default=>400,
    };
}
function ci_editor_http_token($value):array{
    if(!is_string($value)||strlen($value)>4096){return [];}
    $decoded=json_decode($value,true,16);
    if(!is_array($decoded)||($decoded['page_id']??null)!==CLASSIC_AVADA_MCP_CI_EDIT_FIXTURE){return [];}
    return $decoded;
}
function ci_editor_http_submit($token,string $mode,$body,$nonce,$template='100-width.php'):array{
    if(!ci_editor_http_authorized()||!is_string($body)||!is_string($nonce)||!is_string($template)){
        return ['status'=>'refused','reason'=>'invalid_or_unauthorized_submission'];
    }
    return Edit::editor_submit(ci_editor_http_token($token),$mode,$body,$nonce,$template);
}
function ci_editor_http_send(array $result):void{
    wp_send_json($result,ci_editor_http_status($result));
}

// Only this synthetic editor-load action can issue a new snapshot. It returns
// the matching fixture body for a fresh load/reconciliation. Heartbeat and
// save errors never issue another token or echo the submitted unsaved body.
add_action('wp_ajax_classic_avada_ci_open',static function(){
    if(!ci_editor_http_authorized()){ci_editor_http_send(['status'=>'refused']);}
    try{
        $id=CLASSIC_AVADA_MCP_CI_EDIT_FIXTURE;
        $loaded=Edit::editor_load($id);
        // Body, template and signed baseline come from the same capture.
        // No claim of real form rendering here.
        ci_editor_http_send(['status'=>'opened']+$loaded+[
            'nonce'=>wp_create_nonce('update-post_'.$id),
            'heartbeat_nonce'=>wp_create_nonce('heartbeat-nonce'),
            'rest_nonce'=>wp_create_nonce('wp_rest'),
            'fusion_nonce'=>wp_create_nonce('fusion_load_nonce')]);
    }catch(Throwable $e){ci_editor_http_send(['status'=>'refused','reason'=>'editor_open_failed']);}
});

// Actual classic form URL, restricted test form shape. Intercept before
// post.php can call edit_post and write its early metadata fields.
add_action('admin_init',static function(){
    global $pagenow;
    if($pagenow!=='post.php'||($_SERVER['REQUEST_METHOD']??'')!=='POST'||
        (int)($_POST['post_ID']??0)!==CLASSIC_AVADA_MCP_CI_EDIT_FIXTURE){return;}
    $form=wp_unslash($_POST);
    if(($form['action']??null)!=='editpost'){ci_editor_http_send(['status'=>'refused']);}
    ci_editor_http_send(ci_editor_http_submit($form['classic_avada_ci_token']??null,'manual',
        $form['content']??null,$form['_wpnonce']??null,$form['page_template']??'100-width.php'));
},0);

// Actual authenticated Heartbeat endpoint, but our CI protocol intercepts
// one lock refresh, autosave, or the reviewed combined payload for the
// SAME fixture before the core callbacks dispatch. Other payloads remain
// outside this restricted synthetic form contract.
add_action('wp_ajax_heartbeat',static function(){
    $data=wp_unslash((array)($_POST['data']??[]));
    $lock=$data['wp-refresh-post-lock']??null;
    $auto=$data['wp_autosave']??null;
    $id=CLASSIC_AVADA_MCP_CI_EDIT_FIXTURE;
    $lock_target=is_array($lock)&&(int)($lock['post_id']??0)===$id;
    $auto_target=is_array($auto)&&(int)($auto['post_id']??0)===$id;
    if(!$lock_target&&!$auto_target){return;}
    if(!ci_editor_http_authorized()||!wp_verify_nonce((string)($_POST['_nonce']??''),'heartbeat-nonce')||
        ($lock!==null&&!$lock_target)||($auto!==null&&!$auto_target)||
        array_diff(array_keys($data),['wp-refresh-post-lock','wp_autosave','classic-avada-ci-token','classic-avada-ci-nonce'])!==[]){

        ci_editor_http_send(['status'=>'refused','reason'=>'heartbeat_scope_or_nonce_invalid']);
    }
    $token=ci_editor_http_token($data['classic-avada-ci-token']??null);
    $nonce=$data['classic-avada-ci-nonce']??null;
    if(!is_string($nonce)){ci_editor_http_send(['status'=>'refused']);}
    if($lock_target&&$auto_target){
        $result=ci_editor_http_submit($data['classic-avada-ci-token']??null,'combined_heartbeat',$auto['content']??null,$nonce);
    }else{
        $result=$lock_target?Edit::editor_heartbeat($token,$nonce):
            ci_editor_http_submit($data['classic-avada-ci-token']??null,'classic_autosave',$auto['content']??null,$nonce);
    }
    ci_editor_http_send($result);
},0);

// The licensed action names are used here solely as synthetic fixtures.
// The vendor callbacks are absent. The independent template action is
// refused even with a fresh token/nonce; no separate mutation may follow
// an unverified autosave.
add_action('wp_ajax_update_page_template_post_meta',static function(){
    ci_editor_http_send(['status'=>'refused','reason'=>'compound_transition_required']);
},0);

$compound_entry=static function(string $mode){
    $form=wp_unslash($_POST);
    $keys=['action','post_id','fusion_load_nonce','classic_avada_ci_token','_wpnonce','post_content','request_id',
        'layout','page_template','metadata_hash'];
    // Explicit failure injection exists only in this isolated CI adapter.
    $keys[]='ci_fault';
    if(!ci_editor_http_authorized()||(int)($form['post_id']??0)!==CLASSIC_AVADA_MCP_CI_EDIT_FIXTURE||
        array_diff(array_keys($form),$keys)!==[]||
        !is_string($form['fusion_load_nonce']??null)||!wp_verify_nonce($form['fusion_load_nonce'],'fusion_load_nonce')||
        !is_string($form['post_content']??null)||!is_string($form['_wpnonce']??null)||
        !is_string($form['request_id']??null)||!preg_match('/^[a-f0-9]{32}$/D',$form['request_id'])){
        ci_editor_http_send(['status'=>'refused','reason'=>'invalid_compound_submission']);
    }
    $fault=$form['ci_fault']??'';
    if(!in_array($fault,['','after_content','after_metadata','metadata_mismatch'],true)){
        ci_editor_http_send(['status'=>'refused','reason'=>'unknown_fixture_fault']);
    }
    if($fault!==''){
        add_action('classic_avada_ci_compound_step',static function($step,$id,$actual_mode)use($fault,$mode){
            if($actual_mode!==$mode||$id!==CLASSIC_AVADA_MCP_CI_EDIT_FIXTURE){return;}
            if($fault===$step){throw new RuntimeException('synthetic_compound_failure');}
            if($fault==='metadata_mismatch'&&$step==='after_metadata'){
                update_post_meta($id,'_wp_page_template','unexpected-fixture-template');
            }
        },99,3);
    }
    $template=$form['page_template']??null;
    $layout=$form['layout']??null;
    $intent=$form['metadata_hash']??null;
    if(!is_string($template)||!is_string($layout)||!is_string($intent)){
        ci_editor_http_send(['status'=>'refused','reason'=>'invalid_compound_metadata']);
    }
    $out=Edit::editor_submit(ci_editor_http_token($form['classic_avada_ci_token']??null),$mode,
        $form['post_content'],$form['_wpnonce'],$template,$layout,$intent);
    ci_editor_http_send($out+['request_id'=>$form['request_id']]);
};
add_action('wp_ajax_classic_avada_ci_transition',static function()use($compound_entry){$compound_entry('live_transition');},0);
add_action('wp_ajax_fusion_app_save_post_content',static function()use($compound_entry){$compound_entry('live_save');},0);

// Run only after core route authentication, argument validation and
// permission_callback. The scoped native controller invocation uses
// rest_do_request internally; allow that ONE nested invocation to run.
add_filter('rest_dispatch_request',static function($result,$request,$route,$handler){
    static $inside=false;
    if($inside||$result!==null||!in_array($request->get_method(),['POST','PUT','PATCH','DELETE'],true)){return $result;}
    $id=CLASSIC_AVADA_MCP_CI_EDIT_FIXTURE;
    $base='/wp/v2/pages/'.$id;
    // Core passes its registered route pattern as $route, not the resolved
    // request path. Compare the actual scoped request path.
    $route=$request->get_route();
    if(!in_array($route,[$base,$base.'/autosaves'],true)){return $result;}
    if(!in_array($request->get_method(),['POST','PUT','PATCH'],true)||!ci_editor_http_authorized()){
        return new WP_REST_Response(['status'=>'refused'],403);
    }
    $input=$request->get_json_params();
    if(!is_array($input)||array_diff(array_keys($input),['content','template'])!==[]){
        return new WP_REST_Response(['status'=>'refused','reason'=>'unsupported_fixture_form'],403);
    }
    $inside=true;
    try{
        $out=ci_editor_http_submit($request->get_header('x-classic-avada-ci-token'),
            $route===$base?'rest_update':'rest_autosave',$input['content']??null,
            $request->get_header('x-classic-avada-ci-nonce'),$input['template']??'100-width.php');
        return new WP_REST_Response($out,ci_editor_http_status($out));
    }finally{$inside=false;}
},10,4);
