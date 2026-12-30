<?php
declare(strict_types=1);

namespace AvadaMcp\Tests;

use AvadaMcp\Avada\StructuralEditor;
use AvadaMcp\Foundation\ChangeReceipt;
use AvadaMcp\Foundation\DraftWriteGate;
use AvadaMcp\Foundation\DraftWriteLedger;
use AvadaMcp\Foundation\DraftWriter;
use AvadaMcp\Foundation\PageAccess;
use AvadaMcp\Foundation\RegistryInspector;
use RuntimeException;

/**
 * Repository-only native update experiment for disposable WP-CLI CI fixtures.
 * NOT packaged, registered with MCP, or suitable for a licensed/hosted site.
 *
 * All cooperating test paths use a shared post-row lock and version. The
 * repository-only native entry wrapper tests stale submissions, not a live
 * browser/Avada integration. Unwrapped writers, arbitrary hooks, transactions
 * and external side effects remain outside the experiment.
 */
final class LocalDraftEditExperiment {
    private const KIND='ci-existing-draft-text-v2';
    private const EDITOR_KIND='ci-native-editor-session-v1';
    public const CONFLICT='This page has changed since you opened it. Your changes have not been saved. Reload the page to review the latest version before continuing.';
    public const VERSION_PREFIX='_classic_avada_ci_edit_version_';
    private const SETTINGS=['home','siteurl','fusion_options','fusion_builder_settings',
        'fusion_tb_layout_default','show_on_front','page_on_front','page_for_posts'];

    private static function scope(int $id):void {
        if(PHP_SAPI!=='cli'||!defined('WP_CLI')||WP_CLI!==true||
            !defined('CLASSIC_AVADA_MCP_CI_EDIT_FIXTURE')||CLASSIC_AVADA_MCP_CI_EDIT_FIXTURE!==$id||$id<1||
            DraftWriteGate::mode()!=='explicit_local_only'||!DraftWriteGate::authorized()||
            wp_using_ext_object_cache()||!defined('FUSION_BUILDER_VERSION')||FUSION_BUILDER_VERSION!=='3.17.3'){
            throw new RuntimeException('scope_closed');
        }
        if(is_wp_error(PageAccess::get($id,true))){throw new RuntimeException('page_access_denied');}
    }

    private static function rows(string $sql,int $limit):array {
        global $wpdb;
        $rows=$wpdb->get_results($sql,ARRAY_A);
        if($wpdb->last_error!==''||!is_array($rows)||count($rows)>$limit||strlen(serialize($rows))>524288){
            throw new RuntimeException('storage_unavailable_or_unbounded');
        }
        return $rows;
    }

    private static function query(string $sql):void {
        global $wpdb;
        if($wpdb->query($sql)===false||$wpdb->last_error!==''){throw new RuntimeException('transaction_command_failed');}
    }

    private static function capture(int $id,bool $locking=false,bool $allow_editor_lock=false):array {
        global $wpdb;
        $lock=$locking?' FOR UPDATE':'';
        $posts=self::rows($wpdb->prepare("SELECT * FROM {$wpdb->posts} WHERE ID=%d LIMIT 2".$lock,$id),1);
        $p=$posts[0]??null;
        if(!is_array($p)||$p['post_type']!=='page'||$p['post_status']!=='draft'||
            (int)$p['post_author']!==get_current_user_id()||(int)$p['post_parent']!==0||$p['post_password']!==''||
            strlen($p['post_content'])>131072){
            throw new RuntimeException('not_owned_unpublished_fixture');
        }
        $meta=self::rows($wpdb->prepare("SELECT meta_id,meta_key,meta_value FROM {$wpdb->postmeta} WHERE post_id=%d ORDER BY meta_id LIMIT 65".$lock,$id),64);
        $values=[];
        foreach($meta as $row){$values[$row['meta_key']][]=$row['meta_value'];}
        // Reject any editor lock, including one's own or a stale lock. Do not
        // remove or refresh it. The CI experiment needs an unattended draft.
        if(!$allow_editor_lock&&isset($values['_edit_lock'])){throw new RuntimeException('editor_lock_present');}
        $marker=$values[DraftWriter::MARKER]??[];
        if(($values['fusion_builder_status']??[])!==['active']||count($marker)!==1||
            !preg_match('/^_classic_avada_mcp_draft_v1_[a-f0-9]{64}$/D',$marker[0])||
            count($values['_fusion']??[])>1||count($values['_wp_page_template']??[])>1){
            throw new RuntimeException('builder_or_ownership_metadata_invalid');
        }
        $records=self::rows($wpdb->prepare("SELECT option_name,option_value,autoload FROM {$wpdb->options} WHERE option_name=%s LIMIT 2".$lock,$marker[0]),1);
        $record=isset($records[0])?json_decode($records[0]['option_value'],true):null;
        if(!is_array($record)||($record['state']??null)!=='completed'||($record['reason']??null)!=='verified'||
            ($record['owner']??null)!==get_current_user_id()||($record['post_id']??null)!==$id||
            !is_string($record['plan_hash']??null)||!preg_match('/^[a-f0-9]{64}$/D',$record['plan_hash'])||
            DraftWriteLedger::key($record['plan_hash'])!==$marker[0]||$records[0]['autoload']!=='no'){
            throw new RuntimeException('creation_reservation_not_verified');
        }
        $revisions=self::rows($wpdb->prepare("SELECT * FROM {$wpdb->posts} WHERE post_parent=%d AND post_type='revision' ORDER BY ID LIMIT 33".$lock,$id),32);
        $revision_meta=[];
        foreach($revisions as $revision){
            $rid=(int)$revision['ID'];
            $revision_meta[$rid]=self::rows($wpdb->prepare("SELECT meta_id,meta_key,meta_value FROM {$wpdb->postmeta} WHERE post_id=%d ORDER BY meta_id LIMIT 65".$lock,$rid),64);
        }
        $names=implode(',',array_fill(0,count(self::SETTINGS),'%s'));
        $settings=self::rows($wpdb->prepare("SELECT option_name,option_value,autoload FROM {$wpdb->options} WHERE option_name IN ($names) ORDER BY option_name LIMIT 9".$lock,...self::SETTINGS),8);
        $origins=array_column($settings,'option_value','option_name');
        $scope=CLASSIC_AVADA_MCP_LOCAL_DRAFT_SCOPE;
        foreach(['home','siteurl'] as $name){
            if(!isset($origins[$name])||rtrim($origins[$name],'/')!==rtrim($scope[$name],'/')){throw new RuntimeException('raw_origin_mismatch');}
        }
        $versions=self::rows($wpdb->prepare("SELECT option_name,option_value,autoload FROM {$wpdb->options} WHERE option_name=%s LIMIT 2".$lock,self::VERSION_PREFIX.$id),1);
        if(count($versions)!==1||!preg_match('/^[1-9][0-9]{0,8}$/D',$versions[0]['option_value'])||
            !in_array($versions[0]['autoload'],['no','off'],true)){
            throw new RuntimeException('version_state_invalid');
        }
        $state=['post'=>$p,'meta'=>$meta,'record'=>$records,'revisions'=>$revisions,'revision_meta'=>$revision_meta,'settings'=>$settings,'version'=>$versions[0]];
        if(strlen(serialize($state))>1048576){throw new RuntimeException('snapshot_budget_exceeded');}
        return $state;
    }

    private static function fingerprint(array $state):string {
        return ChangeReceipt::snapshot(self::KIND,[hash('sha256',serialize($state))]);
    }

    private static function proposal(array $state,array $op):array {
        if(count($op)!==3||($op['op']??null)!=='replace_text'||!is_int($op['target']??null)||
            !is_string($op['text']??null)||trim($op['text'])===''){
            throw new RuntimeException('only_one_nonempty_text_replacement');
        }
        $registry=new RegistryInspector();
        $sizes=[];$hints=[];
        foreach(['fusion_title','fusion_text'] as $tag){
            $s=$registry->element_schema($tag);
            if(!is_array($s)||($s['render_shortcode_registered']??false)!==true){throw new RuntimeException('native_schema_missing');}
            $hints[$tag]=$s['stored_attribute_hints']??[];
            if($tag==='fusion_title'){
                foreach($s['fields'] as $field){
                    if($field['id']!=='size'){continue;}
                    foreach($field['details']['choices']??[] as $choice){$sizes[]=$choice['value'];}
                }
            }
        }
        $source=$state['post']['post_content'];
        $editor=new StructuralEditor($source,['fusion_title','fusion_text'],$sizes,$hints);
        $p=$editor->preview(hash('sha256',$source),[$op]);
        if($p['source']===$source||strlen($p['source'])>131072){throw new RuntimeException('no_change_or_size_limit');}
        return $p;
    }

    public static function preview(int $id,array $op):array {
        self::scope($id);
        // Two independent captures reject observed drift. The commit-side
        // locking read, not this preview, is the final comparison boundary.
        $a=self::capture($id);
        $p=self::proposal($a,$op);
        $b=self::capture($id);
        if($a!==$b){throw new RuntimeException('preview_state_changed');}
        $snapshot=self::fingerprint($a);
        return ['page_id'=>$id,'snapshot'=>$snapshot,'after_hash'=>$p['after_hash'],'operation'=>$op,
            'receipt'=>ChangeReceipt::issue(self::KIND,$id,$snapshot,$p['after_hash'],[$op]),'confirm'=>true];
    }

    private static function transactional_tables():void {
        global $wpdb;
        foreach([$wpdb->posts,$wpdb->postmeta,$wpdb->options] as $table){
            $rows=self::rows($wpdb->prepare("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s LIMIT 2",$table),1);
            if(($rows[0]['ENGINE']??null)!=='InnoDB'){throw new RuntimeException('transactional_tables_required');}
        }
        if((string)$wpdb->get_var('SELECT @@autocommit')!=='1'||$wpdb->last_error!==''){
            throw new RuntimeException('normal_autocommit_required');
        }
        // The test harness owns a fresh WP-CLI request with no outer
        // transaction. This is NOT a general-purpose transaction manager.
    }

    public static function apply(array $proof):array {
        $id=$proof['page_id']??null;
        $started=false;$attempted=false;$before=null;
        try{
            if(!is_int($id)||count($proof)!==6||($proof['confirm']??null)!==true||
                !is_string($proof['snapshot']??null)||!is_string($proof['after_hash']??null)||
                !is_array($proof['operation']??null)||!is_array($proof['receipt']??null)){
                throw new RuntimeException('invalid_proof');
            }
            self::scope($id);
            if(!ChangeReceipt::verify($proof['receipt'],self::KIND,$id,$proof['snapshot'],$proof['after_hash'],[$proof['operation']])){
                throw new RuntimeException('invalid_receipt');
            }
            self::transactional_tables();
            self::query('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            self::query('START TRANSACTION');
            $started=true;
            self::query('SAVEPOINT classic_avada_ci_edit');
            // The first locking read obtains the current post row, waiting
            // for earlier transactions. Lock selected metadata, revisions
            // and settings before comparing the complete scoped fingerprint.
            $before=self::capture($id,true);
            if(!hash_equals($proof['snapshot'],self::fingerprint($before))){throw new RuntimeException('stale_snapshot');}
            $p=self::proposal($before,$proof['operation']);
            if(!hash_equals($proof['after_hash'],$p['after_hash'])||
                !ChangeReceipt::verify($proof['receipt'],self::KIND,$id,$proof['snapshot'],$p['after_hash'],[$proof['operation']])){
                throw new RuntimeException('proposal_changed');
            }
            clean_post_cache($id);
            self::scope($id);
            $post=get_post($id);
            $keep=wp_revisions_to_keep($post);
            if(!wp_revisions_enabled($post)||($keep>=0&&$keep<=count($before['revisions']))){
                throw new RuntimeException('revision_retention_insufficient');
            }
            if(self::capture($id,true)!==$before||$post->post_content!==$before['post']['post_content']){
                throw new RuntimeException('state_changed_before_save');
            }

            $guard_seen=false;
            $guard=static function($data,$postarr,$original,$update)use($id,$p,$before,&$guard_seen){
                // Do not intercept the native revision insert or unrelated
                // requests. The late filter is not a general hook sandbox.
                if((int)($original['ID']??0)!==$id){return $data;}
                $guard_seen=true;
                if(!$update||wp_unslash($data['post_content']??'')!==$p['source']){
                    throw new RuntimeException('native_preinsert_content_changed');
                }
                foreach(['post_type','post_status','post_author','post_parent','post_password','post_title','post_excerpt','post_name','post_date','post_date_gmt'] as $name){
                    if((string)wp_unslash((string)($data[$name]??''))!==(string)$before['post'][$name]){
                        throw new RuntimeException('native_preinsert_identity_changed');
                    }
                }
                return $data;
            };
            add_filter('wp_insert_post_data',$guard,PHP_INT_MAX,4);
            $attempted=true;
            try{
                $updated=wp_update_post(wp_slash(['ID'=>$id,'post_content'=>$p['source'],'edit_date'=>true]),true);
            }finally{remove_filter('wp_insert_post_data',$guard,PHP_INT_MAX);}
            if(is_wp_error($updated)||(int)$updated!==$id||!$guard_seen){throw new RuntimeException('native_update_failed');}
            $after=self::capture($id,true);
            self::verify_update($before,$after,$p['source']);
            $after=self::advance_version($id,$after,false);
            // A lost savepoint is evidence that a hook changed the
            // transaction boundary; never call that a verified commit.
            self::query('RELEASE SAVEPOINT classic_avada_ci_edit');
            self::query('COMMIT');
            $started=false;
            clean_post_cache($id);
            if(self::capture($id)!==$after||get_post($id)->post_content!==$p['source']){
                return ['status'=>'needs_review','reason'=>'post_commit_verification_failed'];
            }
            return ['status'=>'updated','source_hash'=>$p['after_hash'],'revision_count'=>count($after['revisions']),
                'selected_storage_verified'=>true,'semantic_equivalence_verified'=>false,'version'=>(int)$after['version']['option_value']];
        }catch(\Throwable $e){
            $reason=$e instanceof RuntimeException&&preg_match('/^[a-z_]{1,80}$/D',$e->getMessage())?$e->getMessage():'experiment_interrupted';
            if($started){
                try{
                    self::query('ROLLBACK');$started=false;
                    if($attempted&&$before!==null){
                        clean_post_cache($id);
                        // A successful rollback response is insufficient:
                        // compare actual scoped rows and the cached post.
                        if(self::capture($id)===$before&&get_post($id)->post_content===$before['post']['post_content']){
                            return ['status'=>'rolled_back','reason'=>$reason,'selected_storage_verified'=>true];
                        }
                        return ['status'=>'needs_review','reason'=>'rollback_state_mismatch'];
                    }
                }catch(\Throwable $ignored){return ['status'=>'needs_review','reason'=>'rollback_unverified'];}
            }
            return ['status'=>$attempted?'needs_review':'refused','reason'=>$reason];
        }
    }

    /** The version row is private to this CI experiment. All participating
     * parent writes advance it in the SAME transaction as post/meta changes.
     * It is deliberately excluded from ordinary WP option cache reads. */
    private static function advance_version(int $id,array $state,bool $allow_lock):array {
        global $wpdb;
        $old=$state['version']['option_value'];
        if((int)$old>=999999999){throw new RuntimeException('version_limit_reached');}
        $next=(string)((int)$old+1);
        $n=$wpdb->query($wpdb->prepare("UPDATE {$wpdb->options} SET option_value=%s WHERE option_name=%s AND BINARY option_value=%s",
            $next,self::VERSION_PREFIX.$id,$old));
        if($n!==1||$wpdb->last_error!==''){throw new RuntimeException('version_compare_failed');}
        $state['version']['option_value']=$next;
        if(self::capture($id,true,$allow_lock)!==$state){throw new RuntimeException('version_verification_failed');}
        return $state;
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
        self::scope($id);
        $a=self::capture($id,false,true);
        $b=self::capture($id,false,true);
        if($a!==$b){throw new RuntimeException('editor_open_state_changed');}
        $snapshot=self::editor_fingerprint($a);$version=(int)$a['version']['option_value'];
        return ['page_id'=>$id,'snapshot'=>$snapshot,'version'=>$version,
            'receipt'=>ChangeReceipt::issue(self::EDITOR_KIND,$id,$snapshot,$snapshot,[$version])];
    }

    /** Test-only entry boundary wrapping the WHOLE native operation,
     * including the metadata writes that edit_post makes before wp_update_post.
     * This is not registered with WordPress/Avada's live HTTP routes. */
    public static function editor_submit(array $token,string $mode,string $content,string $nonce,string $template='100-width.php'):array {
        $id=$token['page_id']??null;$started=false;$before=null;$attempted=false;$rollback_verified=false;
        try{
            if(!is_int($id)||count($token)!==4||!is_string($token['snapshot']??null)||
                !is_int($token['version']??null)||$token['version']<1||!is_array($token['receipt']??null)||
                !in_array($mode,['manual','classic_autosave','rest_autosave'],true)||
                strlen($content)>131072||preg_match('//u',$content)!==1||
                !in_array($template,['100-width.php','default'],true)){
                throw new RuntimeException('invalid_editor_submission');
            }
            self::scope($id);
            if(!wp_verify_nonce($nonce,'update-post_'.$id)||
                !ChangeReceipt::verify($token['receipt'],self::EDITOR_KIND,$id,$token['snapshot'],$token['snapshot'],[$token['version']])){
                throw new RuntimeException('invalid_editor_proof');
            }
            self::transactional_tables();
            self::query('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            self::query('START TRANSACTION');$started=true;
            self::query('SAVEPOINT classic_avada_ci_native');
            $before=self::capture($id,true,true);
            if((int)$before['version']['option_value']!==$token['version']){
                throw new RuntimeException('editor_version_conflict');
            }
            if(!hash_equals(self::editor_fingerprint($before),$token['snapshot'])){
                throw new RuntimeException('editor_snapshot_conflict');
            }
            clean_post_cache($id);
            self::scope($id);
            if(self::capture($id,true,true)!==$before||
                !ChangeReceipt::verify($token['receipt'],self::EDITOR_KIND,$id,$token['snapshot'],$token['snapshot'],[$token['version']])){
                throw new RuntimeException('editor_snapshot_conflict');
            }
            if(!function_exists('edit_post')){require_once ABSPATH.'wp-admin/includes/post.php';}
            $other_lock=wp_check_post_lock($id);
            if($mode==='manual'&&$other_lock){throw new RuntimeException('editor_lock_conflict');}
            $revision_only=$mode!=='manual'&&(bool)$other_lock;
            $row=$before['post'];
            $form=['post_id'=>$id,'post_ID'=>$id,'post_type'=>'page','post_status'=>'draft',
                'post_title'=>$row['post_title'],'content'=>$content,'excerpt'=>$row['post_excerpt'],
                'post_author'=>(int)$row['post_author'],'post_parent'=>(int)$row['post_parent'],
                'comment_status'=>$row['comment_status'],'ping_status'=>$row['ping_status'],
                '_wpnonce'=>$nonce];
            if($mode==='manual'){$form['page_template']=$template;}
            $attempted=true;
            if($mode==='manual'){
                $native=edit_post(wp_slash($form));
            }elseif($mode==='classic_autosave'){
                $native=wp_autosave($form);
            }else{
                // Real core REST route dispatch inside the authenticated CLI
                // process. This tests controller behavior, not HTTP auth or
                // transport middleware/token propagation in a browser.
                $request=new \WP_REST_Request('POST','/wp/v2/pages/'.$id.'/autosaves');
                // Limit response to the ID so the preview-only synthetic
                // shortcode handlers are not invoked to render REST fields.
                // Core's actual autosave persistence still runs.
                $request->set_param('_fields','id');
                $request->set_param('title',$row['post_title']);
                $request->set_param('content',$content);
                $request->set_param('excerpt',$row['post_excerpt']);
                $response=rest_do_request($request);
                if($response->is_error()){throw new RuntimeException('native_autosave_failed');}
                $native=$response->get_data()['id']??null;
            }
            if(is_wp_error($native)||!is_int($native)||$native<1){throw new RuntimeException('native_editor_operation_failed');}
            $after=self::capture($id,true,true);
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
            self::query('RELEASE SAVEPOINT classic_avada_ci_native');
            self::query('COMMIT');$started=false;
            clean_post_cache($id);
            if(self::capture($id,false,true)!==$after){return ['status'=>'needs_review','reason'=>'editor_post_commit_mismatch'];}
            return ['status'=>$revision_only?'revision_only':'saved','version'=>(int)$after['version']['option_value'],
                'parent_updated'=>!$revision_only,'revision_id'=>$revision_only?$native:null];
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
            if(in_array($reason,['editor_version_conflict','editor_snapshot_conflict','editor_lock_conflict'],true)){
                return ['status'=>'conflict','reason'=>$reason,'http_status'=>409,'message'=>self::CONFLICT];
            }
            // Do not label an exception after commit or an unobserved
            // transaction outcome a successful rollback.
            return ['status'=>$attempted?($rollback_verified?'rolled_back':'needs_review'):'refused','reason'=>$reason];
        }
    }

    private static function verify_native_parent(array $before,array $after):void {
        foreach(['record','settings','version'] as $key){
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
        foreach(['post','meta','record','settings','version'] as $key){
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

    private static function verify_update(array $before,array $after,string $source):void {
        $a=$before['post'];$b=$after['post'];
        if($b['post_content']!==$source){throw new RuntimeException('stored_content_mismatch');}
        foreach(['post_content','post_modified','post_modified_gmt'] as $name){unset($a[$name],$b[$name]);}
        if($a!==$b){throw new RuntimeException('unexpected_post_fields_changed');}
        foreach(['meta','record','settings','version'] as $key){
            if($before[$key]!==$after[$key]){throw new RuntimeException('unexpected_metadata_or_settings_changed');}
        }
        $old=array_column($before['revisions'],null,'ID');
        $new=array_column($after['revisions'],null,'ID');
        foreach($old as $id=>$revision){
            if(($new[$id]??null)!==$revision||$after['revision_meta'][$id]!==$before['revision_meta'][$id]){
                throw new RuntimeException('existing_revision_changed');
            }
        }
        $added=array_values(array_diff_key($new,$old));
        if(count($added)!==1||$added[0]['post_content']!==$source||$added[0]['post_status']!=='inherit'||
            (int)$added[0]['post_parent']!==(int)$before['post']['ID']){
            throw new RuntimeException('new_native_revision_unverified');
        }
    }
}
