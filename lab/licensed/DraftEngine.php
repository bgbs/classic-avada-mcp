<?php
declare(strict_types=1);

namespace AvadaMcp\Lab;

use AvadaMcp\Avada\StructuralEditor;
use AvadaMcp\Foundation\ChangeReceipt;
use AvadaMcp\Foundation\DraftWriteLedger;
use AvadaMcp\Foundation\DraftWriter;
use AvadaMcp\Foundation\PageAccess;
use AvadaMcp\Foundation\RegistryInspector;
use RuntimeException;

/** Internal literal failure codes only. Never echo callback exception text. */
final class DraftStorageError extends RuntimeException {}

/**
 * Shared storage boundary for one authorized, owned draft per operation.
 * The deployment supplies its scope and permission checks. The engine also
 * verifies the raw author, creation ledger, URL options and version row.
 */
abstract class DraftEngine {
    private const SNAPSHOT='owned-draft-state-v2';
    private const EDIT='owned-draft-structure-v2';
    private const REVERT='owned-draft-revert-v2';
    private const ROW_BYTES=524288;
    private const SNAPSHOT_BYTES=1048576;
    private const REVERT_MARGIN=4096;
    private static ?string $generation=null;
    private static ?array $lockedScope=null;
    public const CONFLICT='This page has changed since you opened it. Your changes have not been saved. Reload the page to review the latest version before continuing.';
    public const VERSION_PREFIX='_classic_avada_edit_version_';
    private const SETTINGS=['home','siteurl','fusion_options','fusion_builder_settings',
        'fusion_tb_layout_default','show_on_front','page_on_front','page_for_posts'];

    abstract protected static function configuration():array;
    abstract protected static function authorized(int $id):bool;

    /** Canonical order binds a proof to the entire approved set of pages. */
    private static function normalized_scope():array {
        $scope=static::configuration();
        $ids=$scope['page_ids']??null;
        if(!is_array($ids)||!array_is_list($ids)||!$ids||
            !is_int($scope['blog_id']??null)||$scope['blog_id']<1||
            !is_int($scope['user_id']??null)||$scope['user_id']<1||
            !is_string($scope['generation_file']??null)||$scope['generation_file']===''||
            !is_string($scope['home']??null)||!is_string($scope['siteurl']??null)){
            throw new DraftStorageError('invalid_edit_scope');
        }
        foreach($ids as $id){
            if(!is_int($id)||$id<1){throw new DraftStorageError('invalid_edit_scope');}
        }
        sort($ids,SORT_NUMERIC);
        if(count(array_unique($ids))!==count($ids)){throw new DraftStorageError('invalid_edit_scope');}
        $normalized=[
            'home'=>rtrim($scope['home'],'/'),'siteurl'=>rtrim($scope['siteurl'],'/'),
            'blog_id'=>$scope['blog_id'],'user_id'=>$scope['user_id'],'page_ids'=>$ids,
            'generation_file'=>$scope['generation_file'],
        ];
        if($normalized['home']===''||$normalized['siteurl']===''||
            (self::$lockedScope!==null&&self::$lockedScope!==$normalized)){
            throw new DraftStorageError('edit_scope_changed');
        }
        return $normalized;
    }

    protected static function scope(int $id):void {
        $scope=self::normalized_scope();
        if(!in_array($id,$scope['page_ids'],true)||get_current_user_id()!==$scope['user_id']||
            get_current_blog_id()!==$scope['blog_id']||is_multisite()||wp_using_ext_object_cache()||
            !defined('FUSION_BUILDER_VERSION')||FUSION_BUILDER_VERSION!=='3.17.3'||!static::authorized($id)){
            throw new DraftStorageError('scope_closed');
        }
        if(is_wp_error(PageAccess::get($id,true))){throw new DraftStorageError('page_access_denied');}
    }

    /**
     * A shared external generation lock spans the entire participating
     * operation, including database commit/verification. Rotation uses
     * LOCK_EX on the same private inode outside the disposable web root.
     * This is an explicit operator protocol, NOT automatic restore detection.
     */
    protected static function with_generation(callable $fn){
        if(self::$generation!==null){throw new DraftStorageError('nested_draft_operation');}
        $scope=self::normalized_scope();
        $path=$scope['generation_file'];$root=realpath(ABSPATH);
        if(!is_string($path)||$path===''||$root===false||realpath($path)!==$path||
            str_starts_with($path,rtrim($root,DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR)||!is_file($path)){
            throw new DraftStorageError('external_generation_unavailable');
        }
        $handle=@fopen($path,'rb');
        if($handle===false){throw new DraftStorageError('external_generation_unavailable');}
        try{
            if(!flock($handle,LOCK_SH|LOCK_NB)){throw new DraftStorageError('external_generation_lock_failed');}
            $st=fstat($handle);clearstatcache(true,$path);$named=@stat($path);
            if($st===false||$named===false||($st['mode']&0777)!==0600||$st['nlink']!==1||
                ($st['mode']&0170000)!==0100000||$st['ino']!==$named['ino']||$st['dev']!==$named['dev']){
                throw new DraftStorageError('external_generation_invalid_file');
            }
            $bytes=stream_get_contents($handle,66);
            if(!is_string($bytes)||preg_match('/^[a-f0-9]{64}\n$/D',$bytes)!==1){throw new DraftStorageError('external_generation_invalid');}
            self::$lockedScope=$scope;
            self::$generation=substr($bytes,0,64);
            return $fn();
        }finally{
            self::$generation=null;
            self::$lockedScope=null;
            flock($handle,LOCK_UN);
            fclose($handle);
        }
    }

    private static function rows(string $sql,int $limit):array {
        global $wpdb;
        $rows=$wpdb->get_results($sql,ARRAY_A);
        if($wpdb->last_error!==''||!is_array($rows)||count($rows)>$limit||strlen(serialize($rows))>self::ROW_BYTES){
            throw new DraftStorageError('storage_unavailable_or_unbounded');
        }
        return $rows;
    }

    protected static function query(string $sql):void {
        global $wpdb;
        if($wpdb->query($sql)===false||$wpdb->last_error!==''){throw new DraftStorageError('transaction_command_failed');}
    }

    protected static function capture(int $id,bool $locking=false,bool $allow_editor_lock=false):array {
        global $wpdb;
        $scope=self::normalized_scope();
        if(self::$generation===null||self::$lockedScope===null){throw new DraftStorageError('external_generation_not_locked');}
        if(!in_array($id,$scope['page_ids'],true)||get_current_user_id()!==$scope['user_id']||
            get_current_blog_id()!==$scope['blog_id']){
            throw new DraftStorageError('scope_closed');
        }
        $lock=$locking?' FOR UPDATE':'';
        $posts=self::rows($wpdb->prepare("SELECT * FROM {$wpdb->posts} WHERE ID=%d LIMIT 2".$lock,$id),1);
        $p=$posts[0]??null;
        if(!is_array($p)||$p['post_type']!=='page'||$p['post_status']!=='draft'||
            (int)$p['post_author']!==get_current_user_id()||(int)$p['post_parent']!==0||$p['post_password']!==''||
            strlen($p['post_content'])>131072){
            throw new DraftStorageError('not_owned_unpublished_draft');
        }
        $meta=self::rows($wpdb->prepare("SELECT meta_id,meta_key,meta_value FROM {$wpdb->postmeta} WHERE post_id=%d ORDER BY meta_id LIMIT 65".$lock,$id),64);
        $values=[];
        foreach($meta as $row){$values[$row['meta_key']][]=$row['meta_value'];}
        // Reject any editor lock, including one's own or a stale lock. Do not
        // remove or refresh it. Structural edits require an unattended draft.
        if(!$allow_editor_lock&&isset($values['_edit_lock'])){throw new DraftStorageError('editor_lock_present');}
        $marker=$values[DraftWriter::MARKER]??[];
        if(($values['fusion_builder_status']??[])!==['active']||count($marker)!==1||
            !preg_match('/^_classic_avada_mcp_draft_v1_[a-f0-9]{64}$/D',$marker[0])||
            count($values['_fusion']??[])>1||count($values['_wp_page_template']??[])>1){
            throw new DraftStorageError('builder_or_ownership_metadata_invalid');
        }
        $records=self::rows($wpdb->prepare("SELECT option_name,option_value,autoload FROM {$wpdb->options} WHERE option_name=%s LIMIT 2".$lock,$marker[0]),1);
        $record=isset($records[0])?json_decode($records[0]['option_value'],true):null;
        if(!is_array($record)||($record['state']??null)!=='completed'||($record['reason']??null)!=='verified'||
            ($record['owner']??null)!==get_current_user_id()||($record['post_id']??null)!==$id||
            !is_string($record['plan_hash']??null)||!preg_match('/^[a-f0-9]{64}$/D',$record['plan_hash'])||
            DraftWriteLedger::key($record['plan_hash'])!==$marker[0]||$records[0]['autoload']!=='no'){
            throw new DraftStorageError('creation_reservation_not_verified');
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
        foreach(['home','siteurl'] as $name){
            if(!isset($origins[$name])||rtrim($origins[$name],'/')!==rtrim($scope[$name],'/')){throw new DraftStorageError('raw_origin_mismatch');}
        }
        $versions=self::rows($wpdb->prepare("SELECT option_name,option_value,autoload FROM {$wpdb->options} WHERE option_name=%s LIMIT 2".$lock,static::VERSION_PREFIX.$id),1);
        if(count($versions)!==1||!preg_match('/^[1-9][0-9]{0,8}$/D',$versions[0]['option_value'])||
            !in_array($versions[0]['autoload'],['no','off'],true)){
            throw new DraftStorageError('version_state_invalid');
        }
        unset($scope['generation_file']);
        $state=['post'=>$p,'meta'=>$meta,'record'=>$records,'revisions'=>$revisions,'revision_meta'=>$revision_meta,
            'settings'=>$settings,'version'=>$versions[0],'generation'=>self::$generation,
            'scope_hash'=>hash('sha256',serialize($scope))];
        if(strlen(serialize($state))>self::SNAPSHOT_BYTES){throw new DraftStorageError('snapshot_budget_exceeded');}
        return $state;
    }

    private static function fingerprint(array $state):string {
        return ChangeReceipt::snapshot(self::SNAPSHOT,[hash('sha256',serialize($state))]);
    }

    /** Regenerate from storage, never from client-supplied replacement source. */
    private static function structural_proposal(array $state,array $operations):array {
        $registry=new RegistryInspector();
        $sizes=[];$hints=[];
        foreach(['fusion_title','fusion_text'] as $tag){
            $s=$registry->element_schema($tag);
            if(!is_array($s)||($s['render_shortcode_registered']??false)!==true){throw new DraftStorageError('native_schema_missing');}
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
        if($p['source']===$source||strlen($p['source'])>131072){throw new DraftStorageError('no_change_or_size_limit');}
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
            if(self::capture($id,true,true)!==$state){throw new DraftStorageError('native_state_changed');}
            return self::advance_version($id,$state,true);
        });
    }

    /**
     * Source offsets are valid only for the exact inspected bytes. Normalize
     * object key order for transport, never reorder the operation list.
     */
    public static function preview_edits(int $id,string $hash,array $operations):array {
        return self::with_generation(static function()use($id,$hash,$operations){
            self::scope($id);
            $before=self::capture($id);
            if(!hash_equals(hash('sha256',$before['post']['post_content']),$hash)){
                throw new DraftStorageError('stale_source');
            }
            $operations=self::ordered_operations($operations);
            $p=self::structural_proposal($before,$operations);
            if(self::capture($id)!==$before){throw new DraftStorageError('preview_state_changed');}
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
            throw new DraftStorageError('invalid_operation_count');
        }
        foreach($operations as $i=>$op){
            if(!is_array($op)||count($op)>6||!is_string($op['op']??null)||
                (in_array($op['op'],['insert','replace_text'],true)&&
                (!is_string($op['text']??null)||trim($op['text'])===''))){
                throw new DraftStorageError('invalid_operation');
            }
            foreach($op as $v){
                if(!is_int($v)&&(!is_string($v)||strlen($v)>4096)){throw new DraftStorageError('invalid_operation_value');}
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
        $entered=false;
        try{
            return self::with_generation(static function()use($proof,$kind,&$entered){
                $entered=true;
                return self::apply_guarded($proof,$kind);
            });
        }catch(\Throwable $e){
            if($entered){return ['status'=>'needs_review','reason'=>'submission_interrupted'];}
            return ['status'=>'refused','reason'=>$e instanceof DraftStorageError?$e->getMessage():'external_generation_unavailable'];
        }
    }

    private static function signed_intent(string $kind,array $proof):array {
        if(count($proof)!==6||!is_string($proof['source_hash']??null)||
            !preg_match('/^[a-f0-9]{64}$/D',$proof['source_hash'])||count($proof['receipt'])!==2){
            throw new DraftStorageError('invalid_proof');
        }
        if($kind===self::EDIT&&is_array($proof['operations']??null)){
            return ['source_hash'=>$proof['source_hash'],'operations'=>self::ordered_operations($proof['operations'])];
        }
        if($kind===self::REVERT&&is_int($proof['revision_id']??null)&&$proof['revision_id']>0){
            return ['source_hash'=>$proof['source_hash'],'revision_id'=>$proof['revision_id']];
        }
        throw new DraftStorageError('invalid_proof');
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
            throw new DraftStorageError('revert_revision_budget_exceeded');
        }
        $state['revision_meta'][]=$meta;
        $state['post']['post_content']=$original;
        $state['version']['option_value']=(string)((int)$state['version']['option_value']+1);
        if(strlen(serialize($state))+2*self::REVERT_MARGIN>self::SNAPSHOT_BYTES){
            throw new DraftStorageError('revert_snapshot_budget_exceeded');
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
        if(!hash_equals(hash('sha256',$before['post']['post_content']),$intent['source_hash'])){
            throw new DraftStorageError('stale_source');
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
        throw new DraftStorageError('baseline_revision_missing');
    }

    protected static function transactional_tables():void {
        global $wpdb;
        foreach([$wpdb->posts,$wpdb->postmeta,$wpdb->options] as $table){
            $rows=self::rows($wpdb->prepare("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s LIMIT 2",$table),1);
            if(($rows[0]['ENGINE']??null)!=='InnoDB'){throw new DraftStorageError('transactional_tables_required');}
        }
        if((string)$wpdb->get_var('SELECT @@autocommit')!=='1'||$wpdb->last_error!==''){
            throw new DraftStorageError('normal_autocommit_required');
        }
        // Every write owns a fresh request. SET TRANSACTION must succeed
        // before START TRANSACTION to avoid committing an ambient transaction.
    }

    protected static function validate_before_save(int $id,array $before,\WP_Post $post):void {
        if(self::capture($id,true)!==$before||$post->post_content!==$before['post']['post_content']){
            throw new DraftStorageError('state_changed_before_save');
        }
    }

    /** Only the two core persistence calls require a native write allowance. */
    protected static function persist(int $id, callable $callback):mixed {
        return $callback();
    }

    private static function apply_guarded(array $proof,string $kind):array {
        $id=$proof['page_id']??null;
        $started=false;$attempted=false;$committing=false;$before=null;
        try{
            if(!is_int($id)||!is_string($proof['snapshot']??null)||!is_string($proof['after_hash']??null)||
                !is_array($proof['receipt']??null)){
                throw new DraftStorageError('invalid_proof');
            }
            self::scope($id);
            $intent=self::signed_intent($kind,$proof);
            if(!ChangeReceipt::verify($proof['receipt'],$kind,$id,$proof['snapshot'],$proof['after_hash'],$intent)){
                throw new DraftStorageError('invalid_receipt');
            }
            self::transactional_tables();
            self::query('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            self::query('START TRANSACTION');
            $started=true;
            self::query('SAVEPOINT classic_avada_draft_edit');
            // The first locking read obtains the current post row, waiting
            // for earlier transactions. Lock selected metadata, revisions
            // and settings before comparing the complete scoped fingerprint.
            do_action('classic_avada_before_draft_lock',$id);
            $before=self::capture($id,true);
            if(!hash_equals($proof['snapshot'],self::fingerprint($before))){throw new DraftStorageError('stale_snapshot');}
            $p=self::locked_proposal($kind,$before,$intent);
            if(!hash_equals($proof['after_hash'],$p['after_hash'])||
                !ChangeReceipt::verify($proof['receipt'],$kind,$id,$proof['snapshot'],$p['after_hash'],$intent)){
                throw new DraftStorageError('proposal_changed');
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
                throw new DraftStorageError('revision_retention_insufficient');
            }
            if($kind===self::EDIT&&(int)$before['version']['option_value']>=999999998){
                throw new DraftStorageError('insufficient_version_space_for_revert');
            }
            static::validate_before_save($id,$before,$post);
            $preUpdate=$before;
            if($seed){
                // wp_update_post normally saves the NEW content as a revision.
                // On a brand-new draft we first need the exact old bytes.
                // Keep the original capture intact for the rollback comparison.
                $attempted=true;
                $added=static::persist($id,static fn()=>wp_save_post_revision($id));
                $preUpdate=self::capture($id,true);
                $revision=self::baseline_revision($preUpdate);
                if(!is_int($added)||$revision!==$added||$preUpdate['post']!==$before['post']){
                    throw new DraftStorageError('baseline_revision_unverified');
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
                    throw new DraftStorageError('native_preinsert_content_changed');
                }
                foreach(['post_type','post_status','post_author','post_parent','post_password','post_title','post_excerpt','post_name','post_date','post_date_gmt'] as $name){
                    if((string)wp_unslash((string)($data[$name]??''))!==(string)$before['post'][$name]){
                        throw new DraftStorageError('native_preinsert_identity_changed');
                    }
                }
                return $data;
            };
            add_filter('wp_insert_post_data',$guard,PHP_INT_MAX,4);
            $attempted=true;
            try{
                $updated=static::persist($id,static fn()=>
                    wp_update_post(wp_slash(['ID'=>$id,'post_content'=>$p['source'],'edit_date'=>true]),true));
            }finally{remove_filter('wp_insert_post_data',$guard,PHP_INT_MAX);}
            if(is_wp_error($updated)||(int)$updated!==$id||!$guard_seen){throw new DraftStorageError('native_update_failed');}
            $after=self::capture($id,true);
            $added=self::verify_update($preUpdate,$after,$p['source']);
            self::scope($id);
            $after=self::advance_version($id,$after,false);
            $revert=null;
            if($kind===self::EDIT){
                self::reserve_revert_bytes($after,$added,$before['post']['post_content']);
                $revert=self::undo_proof($after,$revision,$intent['source_hash']);
            }
            // A lost savepoint is evidence that a hook changed the
            // transaction boundary; never call that a verified commit.
            self::query('RELEASE SAVEPOINT classic_avada_draft_edit');
            $committing=true;
            self::query('COMMIT');
            $started=false;
            wp_cache_delete(static::VERSION_PREFIX.$id,'options');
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
            $reason=$e instanceof DraftStorageError?$e->getMessage():'draft_save_interrupted';
            if($started){
                try{
                    self::query('ROLLBACK');$started=false;
                    if($attempted&&$before!==null){
                        wp_cache_delete(static::VERSION_PREFIX.$id,'options');
                        clean_post_cache($id);
                        if($committing){return ['status'=>'needs_review','reason'=>'commit_outcome_unknown'];}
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

    /** The version row is private to this draft. All participating
     * parent writes advance it in the SAME transaction as post/meta changes.
     * It is deliberately excluded from ordinary WP option cache reads. */
    protected static function advance_version(int $id,array $state,bool $allow_lock):array {
        global $wpdb;
        $old=$state['version']['option_value'];
        if((int)$old>=999999999){throw new DraftStorageError('version_limit_reached');}
        $next=(string)((int)$old+1);
        $n=$wpdb->query($wpdb->prepare("UPDATE {$wpdb->options} SET option_value=%s WHERE option_name=%s AND BINARY option_value=%s",
            $next,static::VERSION_PREFIX.$id,$old));
        if($n!==1||$wpdb->last_error!==''){throw new DraftStorageError('version_compare_failed');}
        $state['version']['option_value']=$next;
        if(self::capture($id,true,$allow_lock)!==$state){throw new DraftStorageError('version_verification_failed');}
        return $state;
    }

    private static function verify_update(array $before,array $after,string $source):array {
        $a=$before['post'];$b=$after['post'];
        if($b['post_content']!==$source){throw new DraftStorageError('stored_content_mismatch');}
        foreach(['post_content','post_modified','post_modified_gmt'] as $name){unset($a[$name],$b[$name]);}
        if($a!==$b){throw new DraftStorageError('unexpected_post_fields_changed');}
        foreach(['meta','record','settings','version','generation','scope_hash'] as $key){
            if($before[$key]!==$after[$key]){throw new DraftStorageError('unexpected_metadata_or_settings_changed');}
        }
        $old=array_column($before['revisions'],null,'ID');
        $new=array_column($after['revisions'],null,'ID');
        foreach($old as $id=>$revision){
            if(($new[$id]??null)!==$revision||$after['revision_meta'][$id]!==$before['revision_meta'][$id]){
                throw new DraftStorageError('existing_revision_changed');
            }
        }
        $added=array_values(array_diff_key($new,$old));
        if(count($added)!==1||$added[0]['post_content']!==$source||$added[0]['post_status']!=='inherit'||
            $added[0]['post_title']!==$before['post']['post_title']||str_contains($added[0]['post_name'],'-autosave-')||
            (int)$added[0]['post_parent']!==(int)$before['post']['ID']){
            throw new DraftStorageError('new_native_revision_unverified');
        }
        return $added[0];
    }
}
