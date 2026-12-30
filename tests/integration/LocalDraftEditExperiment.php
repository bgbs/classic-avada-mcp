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
 * A post-row lock serializes cooperating experiments and preceding committed
 * native writes. It cannot prevent a subsequent stale native editor request
 * from overwriting a successful edit. Arbitrary hooks/transactions/external
 * side effects are not isolated by this experiment.
 */
final class LocalDraftEditExperiment {
    private const KIND='ci-existing-draft-text-v1';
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

    private static function capture(int $id,bool $locking=false):array {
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
        if(isset($values['_edit_lock'])){throw new RuntimeException('editor_lock_present');}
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
        $state=['post'=>$p,'meta'=>$meta,'record'=>$records,'revisions'=>$revisions,'revision_meta'=>$revision_meta,'settings'=>$settings];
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
                'selected_storage_verified'=>true,'semantic_equivalence_verified'=>false];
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

    private static function verify_update(array $before,array $after,string $source):void {
        $a=$before['post'];$b=$after['post'];
        if($b['post_content']!==$source){throw new RuntimeException('stored_content_mismatch');}
        foreach(['post_content','post_modified','post_modified_gmt'] as $name){unset($a[$name],$b[$name]);}
        if($a!==$b){throw new RuntimeException('unexpected_post_fields_changed');}
        foreach(['meta','record','settings'] as $key){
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
