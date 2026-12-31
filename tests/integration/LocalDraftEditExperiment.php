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
 * Repository-only update experiment for owned, disposable local drafts.
 * Never package this file. The optional lab bootstrap lives outside src/.
 *
 * All cooperating test paths use a shared post-row lock and version. The
 * repository-only native entry wrapper tests stale submissions, not a live
 * browser/Avada integration. Unwrapped writers, arbitrary hooks, transactions
 * and external side effects remain outside the experiment.
 */
final class LocalDraftEditExperiment {
    private const KIND='ci-existing-draft-text-v3';
    private const EDIT='lab-draft-structure-v1';
    private const REVERT='lab-draft-revert-v1';
    private const EDITOR_KIND='ci-native-editor-session-v3';
    private const ROW_BYTES=524288;
    private const SNAPSHOT_BYTES=1048576;
    private const REVERT_MARGIN=4096;
    private static ?string $generation=null;
    public const CONFLICT='This page has changed since you opened it. Your changes have not been saved. Reload the page to review the latest version before continuing.';
    public const VERSION_PREFIX='_classic_avada_ci_edit_version_';
    private const SETTINGS=['home','siteurl','fusion_options','fusion_builder_settings',
        'fusion_tb_layout_default','show_on_front','page_on_front','page_for_posts'];

    private static function scope(int $id):void {
        $cli=PHP_SAPI==='cli'&&defined('WP_CLI')&&WP_CLI===true;
        $http=PHP_SAPI==='cli-server'&&defined('CLASSIC_AVADA_MCP_CI_HTTP_ENTRY')&&CLASSIC_AVADA_MCP_CI_HTTP_ENTRY===true&&
            in_array($_SERVER['REMOTE_ADDR']??'', ['127.0.0.1','::1'],true);
        if((!$cli&&!$http)||
            !defined('CLASSIC_AVADA_MCP_CI_EDIT_FIXTURE')||CLASSIC_AVADA_MCP_CI_EDIT_FIXTURE!==$id||$id<1||
            DraftWriteGate::mode()!=='explicit_local_only'||!DraftWriteGate::authorized()||
            wp_using_ext_object_cache()||!defined('FUSION_BUILDER_VERSION')||FUSION_BUILDER_VERSION!=='3.17.3'){
            throw new RuntimeException('scope_closed');
        }
        if(is_wp_error(PageAccess::get($id,true))){throw new RuntimeException('page_access_denied');}
    }

    /**
     * A shared external generation lock spans the entire participating
     * operation, including database commit/verification. Rotation uses
     * LOCK_EX on the same private inode outside the disposable web root.
     * This is an explicit operator protocol, NOT automatic restore detection.
     */
    private static function with_generation(callable $fn){
        if(self::$generation!==null){return $fn();}
        $path=getenv('MCP_CI_GENERATION_FILE');$root=realpath(ABSPATH);
        if(!is_string($path)||$path===''||$root===false||realpath($path)!==$path||
            str_starts_with($path,rtrim($root,DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR)||!is_file($path)){
            throw new RuntimeException('external_generation_unavailable');
        }
        $handle=fopen($path,'rb');
        if($handle===false){throw new RuntimeException('external_generation_unavailable');}
        try{
            if(!flock($handle,LOCK_SH)){throw new RuntimeException('external_generation_lock_failed');}
            $st=fstat($handle);clearstatcache(true,$path);$named=stat($path);
            if($st===false||$named===false||($st['mode']&0777)!==0600||$st['nlink']!==1||
                ($st['mode']&0170000)!==0100000||$st['ino']!==$named['ino']||$st['dev']!==$named['dev']){
                throw new RuntimeException('external_generation_invalid_file');
            }
            $bytes=stream_get_contents($handle,66);
            if(!is_string($bytes)||preg_match('/^[a-f0-9]{64}\n$/D',$bytes)!==1){throw new RuntimeException('external_generation_invalid');}
            self::$generation=substr($bytes,0,64);
            return $fn();
        }finally{
            self::$generation=null;
            flock($handle,LOCK_UN);
            fclose($handle);
        }
    }

    private static function rows(string $sql,int $limit):array {
        global $wpdb;
        $rows=$wpdb->get_results($sql,ARRAY_A);
        if($wpdb->last_error!==''||!is_array($rows)||count($rows)>$limit||strlen(serialize($rows))>self::ROW_BYTES){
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
        if(self::$generation===null){throw new RuntimeException('external_generation_not_locked');}
        $state=['post'=>$p,'meta'=>$meta,'record'=>$records,'revisions'=>$revisions,'revision_meta'=>$revision_meta,
            'settings'=>$settings,'version'=>$versions[0],'generation'=>self::$generation];
        if(strlen(serialize($state))>self::SNAPSHOT_BYTES){throw new RuntimeException('snapshot_budget_exceeded');}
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
        return self::structural_proposal($state,[$op]);
    }

    /** Regenerate from storage, never from client-supplied replacement source. */
    private static function structural_proposal(array $state,array $operations):array {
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
        $p=$editor->preview(hash('sha256',$source),$operations);
        if($p['source']===$source||strlen($p['source'])>131072){throw new RuntimeException('no_change_or_size_limit');}
        return $p;
    }

    /** For the local native route guard only. Hold the generation lock for the whole operation. */
    public static function native_snapshot(int $id,bool $locking=false):array {
        self::scope($id);
        return self::with_generation(static fn()=>self::capture($id,$locking,true));
    }

    public static function advance_native_version(int $id,array $state):array {
        self::scope($id);
        return self::with_generation(static function()use($id,$state){
            if(self::capture($id,true,true)!==$state){throw new RuntimeException('native_state_changed');}
            return self::advance_version($id,$state,true);
        });
    }

    public static function preview(int $id,array $op):array {
        return self::with_generation(static fn()=>self::preview_guarded($id,$op));
    }

    private static function preview_guarded(int $id,array $op):array {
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

    /**
     * Signed structural plans are separate from the CI single-title fixture.
     * Source offsets are valid only for the exact inspected bytes. Normalize
     * object key order for transport, never reorder the operation list.
     */
    public static function preview_edits(int $id,string $hash,array $operations):array {
        return self::with_generation(static function()use($id,$hash,$operations){
            self::scope($id);
            $before=self::capture($id);
            if(!hash_equals(hash('sha256',$before['post']['post_content']),$hash)){
                throw new RuntimeException('stale_source');
            }
            $operations=self::ordered_operations($operations);
            $p=self::structural_proposal($before,$operations);
            if(self::capture($id)!==$before){throw new RuntimeException('preview_state_changed');}
            $snapshot=self::fingerprint($before);
            $intent=['source_hash'=>$hash,'operations'=>$operations];
            $proof=['page_id'=>$id,'snapshot'=>$snapshot,'after_hash'=>$p['after_hash'],
                'receipt'=>ChangeReceipt::issue(self::EDIT,$id,$snapshot,$p['after_hash'],$intent)]+$intent;
            return ['status'=>'previewed','proof'=>$proof,'changes'=>$p['changes'],'persisted'=>false,
                'version'=>(int)$before['version']['option_value'],
                'new_revisions'=>self::baseline_revision($before)===null?2:1];
        });
    }

    private static function ordered_operations(array $operations):array {
        if(!array_is_list($operations)||!$operations||count($operations)>20){
            throw new RuntimeException('invalid_operation_count');
        }
        foreach($operations as $i=>$op){
            if(!is_array($op)||count($op)>6||!is_string($op['op']??null)||
                (in_array($op['op'],['insert','replace_text'],true)&&
                (!is_string($op['text']??null)||trim($op['text'])===''))){
                throw new RuntimeException('invalid_operation');
            }
            foreach($op as $v){
                if(!is_int($v)&&(!is_string($v)||strlen($v)>4096)){throw new RuntimeException('invalid_operation_value');}
            }
            ksort($op,SORT_STRING);
            $operations[$i]=$op;
        }
        return $operations;
    }

    /** An original stored body must be recoverable from a real non-autosave revision. */
    private static function baseline_revision(array $state):?int {
        foreach(array_reverse($state['revisions']) as $revision){
            if($revision['post_status']==='inherit'&&!str_contains($revision['post_name'],'-autosave-')&&
                $revision['post_content']===$state['post']['post_content']){
                return (int)$revision['ID'];
            }
        }
        return null;
    }

    // Reject truthy strings and numbers even when called by weakly typed WordPress code.
    public static function apply_edits(array $proof,mixed $confirm):array {
        return self::structural_write(self::EDIT,$proof,$confirm===true);
    }

    public static function revert_edits(array $proof,mixed $confirm):array {
        return self::structural_write(self::REVERT,$proof,$confirm===true);
    }

    private static function structural_write(string $kind,array $proof,bool $confirm):array {
        if(!$confirm){return ['status'=>'refused','reason'=>'confirmation_required'];}
        try{return self::with_generation(static fn()=>self::apply_guarded($proof,$kind));}
        catch(\Throwable $e){return ['status'=>'refused','reason'=>'external_generation_unavailable'];}
    }

    private static function signed_intent(string $kind,array $proof):array {
        if($kind===self::KIND){
            if(count($proof)!==6||($proof['confirm']??null)!==true||!is_array($proof['operation']??null)){
                throw new RuntimeException('invalid_proof');
            }
            return [$proof['operation']];
        }
        if(count($proof)!==6||!is_string($proof['source_hash']??null)||
            !preg_match('/^[a-f0-9]{64}$/D',$proof['source_hash'])||count($proof['receipt'])!==2){
            throw new RuntimeException('invalid_proof');
        }
        if($kind===self::EDIT&&is_array($proof['operations']??null)){
            return ['source_hash'=>$proof['source_hash'],'operations'=>self::ordered_operations($proof['operations'])];
        }
        if($kind===self::REVERT&&is_int($proof['revision_id']??null)&&$proof['revision_id']>0){
            return ['source_hash'=>$proof['source_hash'],'revision_id'=>$proof['revision_id']];
        }
        throw new RuntimeException('invalid_proof');
    }

    /**
     * The inverse native save restores the original parent AND appends a
     * revision of those same bytes. Model the observed native row and its
     * metadata, allowing another 4 KiB each for ID, GUID and encoding growth.
     * Assumes the fixed lab hooks and bounded revision metadata. Revert still
     * runs every capture check if a future hook exceeds this allowance.
     */
    private static function reserve_revert_bytes(array $state,array $added,string $original):void {
        $meta=$state['revision_meta'][(int)$added['ID']];
        $added['post_content']=$original;
        $state['revisions'][]=$added;
        if(strlen(serialize($state['revisions']))+self::REVERT_MARGIN>self::ROW_BYTES||
            strlen(serialize($meta))+self::REVERT_MARGIN>self::ROW_BYTES){
            throw new RuntimeException('revert_revision_budget_exceeded');
        }
        $state['revision_meta'][]=$meta;
        $state['post']['post_content']=$original;
        $state['version']['option_value']=(string)((int)$state['version']['option_value']+1);
        if(strlen(serialize($state))+2*self::REVERT_MARGIN>self::SNAPSHOT_BYTES){
            throw new RuntimeException('revert_snapshot_budget_exceeded');
        }
    }

    /** Only the post-commit result of this exact update can nominate an undo revision. */
    private static function undo_proof(array $after,int $revision,string $priorHash):array {
        $id=(int)$after['post']['ID'];
        $snapshot=self::fingerprint($after);
        $intent=['source_hash'=>hash('sha256',$after['post']['post_content']),'revision_id'=>$revision];
        return ['page_id'=>$id,'snapshot'=>$snapshot,'after_hash'=>$priorHash,
            'receipt'=>ChangeReceipt::issue(self::REVERT,$id,$snapshot,$priorHash,$intent)]+$intent;
    }

    private static function locked_proposal(string $kind,array $before,array $intent):array {
        if($kind===self::KIND){return self::proposal($before,$intent[0]);}
        if(!hash_equals(hash('sha256',$before['post']['post_content']),$intent['source_hash'])){
            throw new RuntimeException('stale_source');
        }
        if($kind===self::EDIT){return self::structural_proposal($before,$intent['operations']);}
        // The verified proof refers to the actual baseline identified while
        // holding the original locks. There is no general restore-by-ID route.
        foreach($before['revisions'] as $row){
            if((int)$row['ID']===$intent['revision_id']&&$row['post_status']==='inherit'&&
                !str_contains($row['post_name'],'-autosave-')&&strlen($row['post_content'])<=131072){
                return ['source'=>$row['post_content'],'after_hash'=>hash('sha256',$row['post_content'])];
            }
        }
        throw new RuntimeException('baseline_revision_missing');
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
        try{return self::with_generation(static fn()=>self::apply_guarded($proof));}
        catch(\Throwable $e){return ['status'=>'refused','reason'=>'external_generation_unavailable'];}
    }

    private static function apply_guarded(array $proof,string $kind=self::KIND):array {
        $id=$proof['page_id']??null;
        $started=false;$attempted=false;$before=null;
        try{
            if(!is_int($id)||!is_string($proof['snapshot']??null)||!is_string($proof['after_hash']??null)||
                !is_array($proof['receipt']??null)){
                throw new RuntimeException('invalid_proof');
            }
            self::scope($id);
            $intent=self::signed_intent($kind,$proof);
            if(!ChangeReceipt::verify($proof['receipt'],$kind,$id,$proof['snapshot'],$proof['after_hash'],$intent)){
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
            do_action('classic_avada_ci_before_lock','mcp',$id);
            $before=self::capture($id,true);
            if(!hash_equals($proof['snapshot'],self::fingerprint($before))){throw new RuntimeException('stale_snapshot');}
            $p=self::locked_proposal($kind,$before,$intent);
            if(!hash_equals($proof['after_hash'],$p['after_hash'])||
                !ChangeReceipt::verify($proof['receipt'],$kind,$id,$proof['snapshot'],$p['after_hash'],$intent)){
                throw new RuntimeException('proposal_changed');
            }
            clean_post_cache($id);
            self::scope($id);
            $post=get_post($id);
            $keep=wp_revisions_to_keep($post);
            $revision=$kind===self::EDIT?self::baseline_revision($before):null;
            $seed=$kind===self::EDIT&&$revision===null;
            // Do not spend the final revision slot on an edit that could
            // never be reverted without pruning existing history.
            $needed=count($before['revisions'])+($seed?2:1)+($kind===self::EDIT?1:0);
            if(!wp_revisions_enabled($post)||$needed>32||($keep>=0&&$keep<$needed)){
                throw new RuntimeException('revision_retention_insufficient');
            }
            if($kind===self::EDIT&&(int)$before['version']['option_value']>=999999998){
                throw new RuntimeException('insufficient_version_space_for_revert');
            }
            if(self::capture($id,true)!==$before||$post->post_content!==$before['post']['post_content']){
                throw new RuntimeException('state_changed_before_save');
            }

            do_action('classic_avada_ci_after_validation','mcp',$id);
            $preUpdate=$before;
            if($seed){
                // wp_update_post normally saves the NEW content as a revision.
                // On a brand-new fixture we first need the exact old bytes.
                // Keep the original capture intact for the rollback comparison.
                $attempted=true;
                $added=wp_save_post_revision($id);
                $preUpdate=self::capture($id,true);
                $revision=self::baseline_revision($preUpdate);
                if(!is_int($added)||$revision!==$added||$preUpdate['post']!==$before['post']){
                    throw new RuntimeException('baseline_revision_unverified');
                }
                self::verify_update($before,$preUpdate,$before['post']['post_content']);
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
            $added=self::verify_update($preUpdate,$after,$p['source']);
            $after=self::advance_version($id,$after,false);
            $revert=null;
            if($kind===self::EDIT){
                self::reserve_revert_bytes($after,$added,$before['post']['post_content']);
                $revert=self::undo_proof($after,$revision,$intent['source_hash']);
            }
            // A lost savepoint is evidence that a hook changed the
            // transaction boundary; never call that a verified commit.
            self::query('RELEASE SAVEPOINT classic_avada_ci_edit');
            self::query('COMMIT');
            $started=false;
            clean_post_cache($id);
            if(self::capture($id)!==$after||get_post($id)->post_content!==$p['source']){
                return ['status'=>'needs_review','reason'=>'post_commit_verification_failed'];
            }
            $result=['status'=>$kind===self::REVERT?'reverted':'updated','source_hash'=>$p['after_hash'],
                'revision_count'=>count($after['revisions']),'selected_storage_verified'=>true,
                'semantic_equivalence_verified'=>false,'version'=>(int)$after['version']['option_value']];
            if($revert!==null){$result['revert_proof']=$revert;}
            return $result;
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

    private static function verify_update(array $before,array $after,string $source):array {
        $a=$before['post'];$b=$after['post'];
        if($b['post_content']!==$source){throw new RuntimeException('stored_content_mismatch');}
        foreach(['post_content','post_modified','post_modified_gmt'] as $name){unset($a[$name],$b[$name]);}
        if($a!==$b){throw new RuntimeException('unexpected_post_fields_changed');}
        foreach(['meta','record','settings','version','generation'] as $key){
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
        return $added[0];
    }
}
