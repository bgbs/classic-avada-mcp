<?php
declare(strict_types=1);

namespace AvadaMcp\Tests;

use AvadaMcp\Foundation\ChangeReceipt;
use AvadaMcp\Foundation\DraftWriteGate;
use AvadaMcp\Lab\DraftEngine;
use RuntimeException;

require_once dirname(__DIR__,2).'/lab/licensed/DraftEngine.php';

/** Synthetic routes and race barriers stay outside both plugin packages. */
final class LocalDraftEditExperiment extends DraftEngine {
    private const EDITOR_KIND='ci-native-editor-session-v3';
    public const VERSION_PREFIX='_classic_avada_ci_edit_version_';

    protected static function configuration():array {
        if(!defined('CLASSIC_AVADA_MCP_LOCAL_DRAFT_SCOPE')||!defined('CLASSIC_AVADA_MCP_CI_EDIT_FIXTURE')){
            throw new RuntimeException('scope_closed');
        }
        return CLASSIC_AVADA_MCP_LOCAL_DRAFT_SCOPE+[
            'page_ids'=>[CLASSIC_AVADA_MCP_CI_EDIT_FIXTURE],
            'generation_file'=>getenv('MCP_CI_GENERATION_FILE'),
        ];
    }

    protected static function authorized(int $id):bool {
        $cli=PHP_SAPI==='cli'&&defined('WP_CLI')&&WP_CLI===true;
        $http=PHP_SAPI==='cli-server'&&defined('CLASSIC_AVADA_MCP_CI_HTTP_ENTRY')&&CLASSIC_AVADA_MCP_CI_HTTP_ENTRY===true&&
            in_array($_SERVER['REMOTE_ADDR']??'', ['127.0.0.1','::1'],true);
        return ($cli||$http)&&CLASSIC_AVADA_MCP_CI_EDIT_FIXTURE===$id&&
            DraftWriteGate::mode()==='explicit_local_only'&&DraftWriteGate::authorized();
    }

    /** Keep existing single-text scenarios on the same structural writer. */
    public static function preview(int $id,array $op):array {
        if(($op['op']??null)!=='replace_text'){throw new RuntimeException('only_one_nonempty_text_replacement');}
        $source=self::native_snapshot($id)['post']['post_content'];
        $proof=self::preview_edits($id,hash('sha256',$source),[$op])['proof'];
        unset($proof['operations']);
        return $proof+['operation'=>$op,'confirm'=>true];
    }

    public static function apply(array $proof):array {
        if(count($proof)!==7||($proof['confirm']??null)!==true||
            ($proof['operation']['op']??null)!=='replace_text'||isset($proof['operations'])){
            return ['status'=>'refused','reason'=>'invalid_proof'];
        }
        $proof['operations']=[$proof['operation']];
        unset($proof['operation'],$proof['confirm']);
        $barrier=static fn(int $id)=>do_action('classic_avada_ci_before_lock','mcp',$id);
        add_action('classic_avada_before_draft_lock',$barrier);
        try{$result=self::apply_edits($proof,true);}
        finally{remove_action('classic_avada_before_draft_lock',$barrier);}
        unset($result['revert_proof']);
        return $result;
    }

    protected static function validate_before_save(int $id,array $before,\WP_Post $post):void {
        parent::validate_before_save($id,$before,$post);
        do_action('classic_avada_ci_after_validation','mcp',$id);
    }

    // Editor snapshots exclude only normal lock/last-editor bookkeeping and
    // revision rows, which may change during isolated autosave. All other
    // parent bytes, settings, ledger and version remain part of the proof.
    private static function editor_fingerprint(array $state):string {
        unset($state['revisions'],$state['revision_meta']);
        $state['meta']=array_values(array_filter($state['meta'],static fn($r)=>!in_array($r['meta_key'],['_edit_lock','_edit_last'],true)));
        return ChangeReceipt::snapshot(self::EDITOR_KIND,[hash('sha256',serialize($state))]);
    }

    /** Models a native editor load in the disposable test harness. No real
     * browser form integration, token injection, or native lock modification. */
    public static function editor_open(int $id):array {
        return self::editor_load($id)['token'];
    }

    /** Read the body and selected form field from the SAME raw snapshot
     * that produced the token. A separate cached post read could bind stale
     * form content to a newer token. No live editor screen is opened. */
    public static function editor_load(int $id):array {
        return self::with_generation(static fn()=>self::editor_load_guarded($id));
    }

    private static function editor_load_guarded(int $id):array {
        self::scope($id);
        $a=self::capture($id,false,true);
        $b=self::capture($id,false,true);
        if($a!==$b){throw new RuntimeException('editor_open_state_changed');}
        $snapshot=self::editor_fingerprint($a);$version=(int)$a['version']['option_value'];
        $generation=$a['generation'];
        $template='default';
        foreach($a['meta'] as $row){if($row['meta_key']==='_wp_page_template'){$template=$row['meta_value'];}}
        // A fresh cryptographically random load identity is bound into the
        // receipt, even when two tabs load exactly the same database state.
        $session=bin2hex(random_bytes(16));
        return ['token'=>['page_id'=>$id,'snapshot'=>$snapshot,'version'=>$version,'generation'=>$generation,
            'session_id'=>$session,
            'receipt'=>ChangeReceipt::issue(self::EDITOR_KIND,$id,$snapshot,$snapshot,[$version,$generation,$session])],
            'content'=>$a['post']['post_content'],'template'=>$template,
            'metadata'=>self::project_compound_metadata(self::compound_current_metadata($a))];
    }

    /** Test-only entry boundary wrapping the WHOLE native operation,
     * including the metadata writes that edit_post makes before wp_update_post.
     * This is not registered with WordPress/Avada's live HTTP routes. */
    private static function valid_editor_proof(array $token,string $nonce):bool {
        $id=$token['page_id']??null;
        return is_int($id)&&count($token)===6&&is_string($token['snapshot']??null)&&
            is_int($token['version']??null)&&$token['version']>0&&is_string($token['generation']??null)&&
            preg_match('/^[a-f0-9]{64}$/D',$token['generation'])===1&&is_string($token['session_id']??null)&&
            preg_match('/^[a-f0-9]{32}$/D',$token['session_id'])===1&&is_array($token['receipt']??null)&&
            wp_verify_nonce($nonce,'update-post_'.$id)&&
            ChangeReceipt::verify($token['receipt'],self::EDITOR_KIND,$id,$token['snapshot'],$token['snapshot'],[$token['version'],$token['generation'],$token['session_id']]);
    }

    private static function assert_editor_snapshot(array $token,array $state):void {
        if(!hash_equals($state['generation'],$token['generation'])){throw new RuntimeException('editor_generation_conflict');}
        if((int)$state['version']['option_value']!==$token['version']){throw new RuntimeException('editor_version_conflict');}
        if(!hash_equals(self::editor_fingerprint($state),$token['snapshot'])){throw new RuntimeException('editor_snapshot_conflict');}
    }

    private static function conflict(string $reason):array {
        return ['status'=>'conflict','reason'=>$reason,'http_status'=>409,'message'=>self::CONFLICT,
            'reload_required'=>true,'preserve_local_work'=>true];
    }

    public static function editor_submit(array $token,string $mode,string $content,string $nonce,string $template='100-width.php',?string $layout=null,?string $intent_hash=null):array {
        try{return self::with_generation(static fn()=>self::editor_submit_guarded($token,$mode,$content,$nonce,$template,$layout,$intent_hash));}
        catch(\Throwable $e){return ['status'=>'refused','reason'=>'external_generation_unavailable'];}
    }

    private static function editor_submit_guarded(array $token,string $mode,string $content,string $nonce,string $template,?string $layout,?string $intent_hash):array {
        $id=$token['page_id']??null;$started=false;$before=null;$attempted=false;$rollback_verified=false;
        try{
            $compound=in_array($mode,['live_transition','live_save'],true);
            if(!is_int($id)||!in_array($mode,['manual','classic_autosave','rest_autosave','rest_update','combined_heartbeat','live_transition','live_save'],true)||
                strlen($content)>131072||preg_match('//u',$content)!==1||
                !in_array($template,['100-width.php','default'],true)||
                ($mode==='live_transition'&&$template!=='100-width.php')||
                ($compound?(!in_array($layout,['wide','boxed'],true)||!is_string($intent_hash)||
                    preg_match('/^[a-f0-9]{64}$/D',$intent_hash)!==1):($layout!==null||$intent_hash!==null))){
                throw new RuntimeException('invalid_editor_submission');
            }
            self::scope($id);
            if(!self::valid_editor_proof($token,$nonce)){
                throw new RuntimeException('invalid_editor_proof');
            }
            self::transactional_tables();
            self::query('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            self::query('START TRANSACTION');$started=true;
            self::query('SAVEPOINT classic_avada_ci_native');
            do_action('classic_avada_ci_before_lock','native',$id);
            $before=self::capture($id,true,true);
            self::assert_editor_snapshot($token,$before);
            clean_post_cache($id);
            self::scope($id);
            if(self::capture($id,true,true)!==$before||!self::valid_editor_proof($token,$nonce)){
                throw new RuntimeException('editor_snapshot_conflict');
            }
            if(!function_exists('edit_post')){require_once ABSPATH.'wp-admin/includes/post.php';}
            $other_lock=wp_check_post_lock($id);
            $autosave=in_array($mode,['classic_autosave','rest_autosave','combined_heartbeat'],true);
            if(!$autosave&&$other_lock){throw new RuntimeException('editor_lock_conflict');}
            $revision_only=$autosave&&(bool)$other_lock;
            do_action('classic_avada_ci_after_validation','native',$id);
            $row=$before['post'];
            $form=['post_id'=>$id,'post_ID'=>$id,'post_type'=>'page','post_status'=>'draft',
                'post_title'=>$row['post_title'],'content'=>$content,'excerpt'=>$row['post_excerpt'],
                'post_author'=>(int)$row['post_author'],'post_parent'=>(int)$row['post_parent'],
                'comment_status'=>$row['comment_status'],'ping_status'=>$row['ping_status'],
                '_wpnonce'=>$nonce];
            if($mode==='manual'){$form['page_template']=$template;}
            $expected_meta=$compound?self::compound_metadata($before,$mode,$template,$layout):null;
            if($compound){
                $projected=self::project_compound_metadata($expected_meta);
                // No forced template or preserved Page Options can be silently
                // substituted for the user's submitted metadata intention.
                if($projected===null||$projected['pageOptions']['layout']!==$layout||
                    !hash_equals(self::metadata_hash($projected),$intent_hash)){
                    throw new RuntimeException('compound_intent_mismatch');
                }
            }
            $attempted=true;
            if($mode==='manual'){
                $native=edit_post(wp_slash($form));
            }elseif(in_array($mode,['classic_autosave','combined_heartbeat','live_transition'],true)){
                // Transition requires a parent save, not a revision-only
                // autosave. The other-user lock was refused above.
                $native=wp_autosave($form);
            }elseif($mode==='live_save'){
                // Synthetic Live Builder-shaped update. No vendor handler
                // or arbitrary post_details/meta_values/global options.
                $native=wp_update_post(wp_slash(['ID'=>$id,'post_content'=>$content,'edit_date'=>true]),true);
            }else{
                // Real core REST route dispatch inside the authenticated CLI
                // process. This tests controller behavior, not HTTP auth or
                // transport middleware/token propagation in a browser.
                $request=new \WP_REST_Request('POST','/wp/v2/pages/'.$id.($mode==='rest_autosave'?'/autosaves':''));
                // Limit response to the ID so the preview-only synthetic
                // shortcode handlers are not invoked to render REST fields.
                // Core's actual autosave persistence still runs.
                $request->set_param('_fields','id');
                $request->set_param('title',$row['post_title']);
                $request->set_param('content',$content);
                $request->set_param('excerpt',$row['post_excerpt']);
                if($mode==='rest_update'){$request->set_param('template',$template);}
                $response=rest_do_request($request);
                if($response->is_error()){throw new RuntimeException('native_autosave_failed');}
                $native=$response->get_data()['id']??null;
            }
            if(is_wp_error($native)||!is_int($native)||$native<1){throw new RuntimeException('native_editor_operation_failed');}
            if($compound){
                if($native!==$id){throw new RuntimeException('compound_parent_save_required');}
                // Verify the entire parent and unchanged scoped metadata
                // after the content step BEFORE the template/options step.
                $middle=self::capture($id,true,true);
                if($middle['post']['post_content']!==$content){throw new RuntimeException('compound_content_mismatch');}
                self::verify_native_parent($before,$middle);
                self::verify_compound_metadata($middle,self::compound_current_metadata($before));
                do_action('classic_avada_ci_compound_step','after_content',$id,$mode);
                // Fixture policy: 100-width.php on transition. The native
                // installation's option-derived template still needs review.
                update_post_meta($id,'_wp_page_template',$template);
                if($mode==='live_save'){
                    // Only the explicitly reviewed synthetic layout field
                    // may change; preserve the other stored fixture value.
                    update_post_meta($id,'_fusion',wp_slash(['layout'=>$layout,'unrelated_fixture'=>'preserve']));
                }
                do_action('classic_avada_ci_compound_step','after_metadata',$id,$mode);
            }
            $after=self::capture($id,true,true);
            if($compound){self::verify_compound_metadata($after,$expected_meta);}
            if($revision_only){
                self::verify_isolated_autosave($before,$after,$id,$native,$content);
            }else{
                if($native!==$id||$after['post']['post_content']!==$content||
                    $after['post']['post_title']!==$row['post_title']){
                    throw new RuntimeException('native_parent_save_mismatch');
                }
                self::verify_native_parent($before,$after);
                $after=self::advance_version($id,$after,true);
            }
            $lock_response=null;
            if($mode==='combined_heartbeat'){
                if($revision_only){
                    // Do not take over an active other-user lock. The isolated
                    // autosave has preserved the parent, including its lock.
                    $lock_response=['lock_conflict'=>true];
                }else{
                    // The native classic edit path already refreshed its lock
                    // within the parent save. No second heartbeat write.
                    $locks=array_values(array_filter($after['meta'],static fn($r)=>$r['meta_key']==='_edit_lock'));
                    if(count($locks)!==1||!preg_match('/^[0-9]+:'.get_current_user_id().'$/D',$locks[0]['meta_value'])){
                        throw new RuntimeException('combined_lock_unverified');
                    }
                    $lock_response=['new_lock'=>$locks[0]['meta_value']];
                }
            }
            self::query('RELEASE SAVEPOINT classic_avada_ci_native');
            self::query('COMMIT');$started=false;
            clean_post_cache($id);
            if(self::capture($id,false,true)!==$after){return ['status'=>'needs_review','reason'=>'editor_post_commit_mismatch'];}
            $result=['status'=>$revision_only?'revision_only':'saved','version'=>(int)$after['version']['option_value'],
                'parent_updated'=>!$revision_only,'revision_id'=>$revision_only?$native:null];
            if($lock_response!==null){$result['wp-refresh-post-lock']=$lock_response;}
            if($compound){
                // Derive acknowledgment from independently checked committed
                // bytes, not merely echoing requested metadata or a success bit.
                $metadata=self::project_compound_metadata(self::compound_current_metadata($after));
                if($metadata===null||!hash_equals(self::metadata_hash($metadata),$intent_hash)){
                    return ['status'=>'needs_review','reason'=>'compound_acknowledgment_mismatch'];
                }
                $result+=['protocol'=>'ci-compound-ack-v2','mode'=>$mode,'page_id'=>$id,
                    'session_id'=>$token['session_id'],'generation'=>$token['generation'],
                    'base_snapshot'=>$token['snapshot'],'base_version'=>$token['version'],
                    'source_hash'=>hash('sha256',$after['post']['post_content']),
                    'metadata'=>$metadata,'metadata_hash'=>self::metadata_hash($metadata),
                    'compound_verified'=>true];
                if($mode==='live_transition'){$result['navigation_allowed']=true;}
            }
            return $result;
        }catch(\Throwable $e){
            $reason=$e instanceof RuntimeException&&preg_match('/^[a-z_]{1,80}$/D',$e->getMessage())?$e->getMessage():'editor_operation_interrupted';
            if($started){
                try{
                    self::query('ROLLBACK');$started=false;
                    clean_post_cache($id);
                    if($before!==null&&self::capture($id,false,true)!==$before){return ['status'=>'needs_review','reason'=>'editor_rollback_mismatch'];}
                    $rollback_verified=$before!==null;
                }catch(\Throwable $ignored){return ['status'=>'needs_review','reason'=>'editor_rollback_unverified'];}
            }
            if(in_array($reason,['editor_generation_conflict','editor_version_conflict','editor_snapshot_conflict','editor_lock_conflict'],true)){
                return self::conflict($reason);
            }
            // Do not label an exception after commit or an unobserved
            // transaction outcome a successful rollback.
            return ['status'=>$attempted?($rollback_verified?'rolled_back':'needs_review'):'refused','reason'=>$reason];
        }
    }

    /**
     * Native lock refresh without re-signing an editor-open snapshot. A
     * stale token cannot renew this protected fixture's lock. The native
     * lock function is invoked only after the same locked state comparison.
     */
    public static function editor_heartbeat(array $token,string $nonce):array {
        try{return self::with_generation(static fn()=>self::heartbeat_guarded($token,$nonce));}
        catch(\Throwable $e){return ['status'=>'refused','reason'=>'external_generation_unavailable'];}
    }

    private static function heartbeat_guarded(array $token,string $nonce):array {
        $id=$token['page_id']??null;$started=false;$before=null;
        try{
            if(!is_int($id)){throw new RuntimeException('invalid_editor_proof');}
            self::scope($id);
            if(!self::valid_editor_proof($token,$nonce)){throw new RuntimeException('invalid_editor_proof');}
            self::transactional_tables();
            self::query('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            self::query('START TRANSACTION');$started=true;
            self::query('SAVEPOINT classic_avada_ci_heartbeat');
            $before=self::capture($id,true,true);
            self::assert_editor_snapshot($token,$before);
            clean_post_cache($id);
            self::scope($id);
            if(self::capture($id,true,true)!==$before||!self::valid_editor_proof($token,$nonce)){
                throw new RuntimeException('editor_snapshot_conflict');
            }
            require_once ABSPATH.'wp-admin/includes/post.php';
            require_once ABSPATH.'wp-admin/includes/misc.php';
            if(wp_check_post_lock($id)){throw new RuntimeException('editor_lock_conflict');}
            $response=wp_refresh_post_lock([],['wp-refresh-post-lock'=>['post_id'=>$id]],'page');
            if(!is_string($response['wp-refresh-post-lock']['new_lock']??null)){throw new RuntimeException('lock_refresh_failed');}
            $after=self::capture($id,true,true);
            $without_lock=static function(array $state):array{
                $state['meta']=array_values(array_filter($state['meta'],static fn($r)=>$r['meta_key']!=='_edit_lock'));
                return $state;
            };
            if($without_lock($before)!==$without_lock($after)||
                !hash_equals(self::editor_fingerprint($after),$token['snapshot'])){
                throw new RuntimeException('heartbeat_changed_protected_state');
            }
            self::query('RELEASE SAVEPOINT classic_avada_ci_heartbeat');
            self::query('COMMIT');$started=false;
            clean_post_cache($id);
            if(self::capture($id,false,true)!==$after){return ['status'=>'needs_review','reason'=>'heartbeat_post_commit_mismatch'];}
            return ['status'=>'lock_refreshed','parent_updated'=>false]+$response;
        }catch(\Throwable $e){
            $reason=$e instanceof RuntimeException&&preg_match('/^[a-z_]{1,80}$/D',$e->getMessage())?$e->getMessage():'heartbeat_interrupted';
            if($started){
                try{
                    self::query('ROLLBACK');$started=false;clean_post_cache($id);
                    if($before!==null&&self::capture($id,false,true)!==$before){return ['status'=>'needs_review','reason'=>'heartbeat_rollback_mismatch'];}
                }catch(\Throwable $ignored){return ['status'=>'needs_review','reason'=>'heartbeat_rollback_unverified'];}
            }
            if(in_array($reason,['editor_generation_conflict','editor_version_conflict','editor_snapshot_conflict','editor_lock_conflict'],true)){
                return self::conflict($reason);
            }
            return ['status'=>'refused','reason'=>$reason];
        }
    }

    private static function compound_current_metadata(array $state):array {
        $out=['_fusion'=>[],'_wp_page_template'=>[]];
        foreach($state['meta'] as $row){
            if(array_key_exists($row['meta_key'],$out)){$out[$row['meta_key']][]=$row['meta_value'];}
        }
        return $out;
    }

    /**
     * Complete reviewed form metadata for this synthetic fixture only.
     * Match exact serialized row bytes without unserializing arbitrary data.
     * Active Builder status and preservation of other protected metadata are
     * independently enforced by capture() and verify_native_parent().
     */
    private static function project_compound_metadata(array $raw):?array {
        if(count($raw['_fusion'])!==1||count($raw['_wp_page_template'])!==1||
            !in_array($raw['_wp_page_template'][0],['100-width.php','default'],true)){return null;}
        foreach(['wide','boxed'] as $layout){
            if($raw['_fusion'][0]===serialize(['layout'=>$layout,'unrelated_fixture'=>'preserve'])){
                return ['template'=>$raw['_wp_page_template'][0],'builderStatus'=>'active',
                    'pageOptions'=>['layout'=>$layout,'unrelated_fixture'=>'preserve']];
            }
        }
        return null;
    }

    private static function metadata_hash(array $metadata):string {
        // Ordered, versioned canonical tuple. All values in the reviewed
        // fixture projection are ASCII; JS and PHP serialize identically.
        return hash('sha256',json_encode(['ci-page-meta-v1',$metadata['template'],$metadata['builderStatus'],
            $metadata['pageOptions']['layout'],$metadata['pageOptions']['unrelated_fixture']],
            JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE));
    }

    /** Only the synthetic fixture's exact known metadata schema is allowed.
     * This does not deserialize or validate arbitrary licensed Page Options.
     */
    private static function compound_metadata(array $before,string $mode,string $template,?string $layout):array {
        $current=self::compound_current_metadata($before);
        $allowed=[];
        foreach(['wide','boxed'] as $value){
            $allowed[]=serialize(['layout'=>$value,'unrelated_fixture'=>'preserve']);
        }
        if(count($current['_fusion'])!==1||!in_array($current['_fusion'][0],$allowed,true)||
            count($current['_wp_page_template'])!==1||
            !in_array($current['_wp_page_template'][0],['100-width.php','default'],true)){
            throw new RuntimeException('compound_fixture_metadata_unsupported');
        }
        $current['_wp_page_template']=[$template];
        if($mode==='live_save'){$current['_fusion']=[serialize(['layout'=>$layout,'unrelated_fixture'=>'preserve'])];}
        return $current;
    }

    private static function verify_compound_metadata(array $state,array $expected):void {
        if(self::compound_current_metadata($state)!==$expected){
            throw new RuntimeException('compound_metadata_mismatch');
        }
    }

    private static function verify_native_parent(array $before,array $after):void {
        foreach(['record','settings','version','generation'] as $key){
            if($before[$key]!==$after[$key]){throw new RuntimeException('native_parent_scope_changed');}
        }
        $old=$before['post'];$new=$after['post'];
        foreach(['post_content','post_modified','post_modified_gmt','post_date','post_date_gmt'] as $field){unset($old[$field],$new[$field]);}
        if($old!==$new){throw new RuntimeException('native_parent_identity_changed');}
        $exclude=['_fusion','_wp_page_template','_edit_lock','_edit_last'];
        $remaining=static fn($state)=>array_values(array_filter($state['meta'],static fn($r)=>!in_array($r['meta_key'],$exclude,true)));
        if($remaining($before)!==$remaining($after)){throw new RuntimeException('unexpected_native_parent_metadata');}
        self::verify_prior_revisions($before,$after,false);
    }

    private static function verify_prior_revisions(array $before,array $after,bool $allow_current_autosave):void {
        $new=array_column($after['revisions'],null,'ID');
        foreach($before['revisions'] as $r){
            if($allow_current_autosave&&(int)$r['post_author']===get_current_user_id()&&
                str_contains($r['post_name'],'-autosave-')){continue;}
            $id=$r['ID'];
            if(($new[$id]??null)!==$r||$after['revision_meta'][$id]!==$before['revision_meta'][$id]){
                throw new RuntimeException('native_prior_revision_changed');
            }
        }
    }

    private static function verify_isolated_autosave(array $before,array $after,int $id,int $revision,string $content):void {
        foreach(['post','meta','record','settings','version','generation'] as $key){
            if($before[$key]!==$after[$key]){throw new RuntimeException('autosave_changed_parent');}
        }
        self::verify_prior_revisions($before,$after,true);
        $rows=array_column($after['revisions'],null,'ID');$saved=$rows[$revision]??null;
        $old=array_column($before['revisions'],null,'ID');
        foreach(array_diff_key($rows,$old) as $key=>$added){
            if((int)$key!==$revision){throw new RuntimeException('autosave_unexpected_revision');}
        }
        $own=array_values(array_filter($after['revisions'],static fn($r)=>
            (int)$r['post_author']===get_current_user_id()&&str_contains($r['post_name'],'-autosave-')));
        if(!is_array($saved)||count($own)!==1||(int)$own[0]['ID']!==$revision||
            (int)$saved['post_parent']!==$id||$saved['post_status']!=='inherit'||
            $saved['post_content']!==$content||wp_is_post_autosave($revision)!==$id){
            throw new RuntimeException('isolated_autosave_unverified');
        }
    }

}
