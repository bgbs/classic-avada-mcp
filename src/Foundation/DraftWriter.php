<?php
declare(strict_types=1);
namespace AvadaMcp\Foundation;

use InvalidArgumentException;
use RuntimeException;

/**
 * Explicitly scoped experimental draft creation. No existing ID, generic metadata,
 * publishing or update capability. One durable reservation per site/plan
 * hash. Never retry an ambiguous save and never automatically delete a post.
 */
final class DraftWriter {
    public const ABILITY='classic-avada/create-draft-page';
    public const MARKER='_classic_avada_mcp_draft_operation';

    public static function input_schema():array {
        $schema=DraftPreview::verification_schema(false);
        $schema['properties']['confirm_create']=['type'=>'boolean','enum'=>[true]];
        $schema['required'][]='confirm_create';
        return $schema;
    }

    public function create(array $input){
        if(!DraftWriteGate::authorized()){return $this->error('Draft creation is not authorized in this scope.');}
        if(($input['confirm_create']??null)!==true){return $this->error('Explicit draft creation confirmation required.');}
        unset($input['confirm_create']);
        if(!DraftWriteGate::approves($input)){return $this->error('The exact signed draft plan is not operator-approved.');}
        try{
            $compiled=(new DraftPreview())->verified_plan($input);
        }catch(InvalidArgumentException|RuntimeException $e){return $this->error($e->getMessage());}
        if(!DraftWriteGate::approves($input)){return $this->error('Draft creation approval is no longer valid.');}
        $key=DraftWriteLedger::key($compiled['plan_hash']);
        try{
            $reservation=DraftWriteLedger::reserve($key,$compiled['plan_hash']);
        }catch(\Throwable $e){return $this->error('Draft reservation could not be confirmed; operator review required before retrying.');}
        if(!$reservation['owned']){
            // Do not disclose another user's record. A reissued preview for
            // the same plan does not bypass the original reservation.
            $prior=$reservation['record'];
            $id=0;
            if(($prior['owner']??null)===get_current_user_id()&&is_int($prior['post_id']??null)&&$prior['post_id']>0&&current_user_can('read_post',$prior['post_id'])){
                $id=$prior['post_id'];
            }
            return ['status'=>'duplicate_refused','post_id'=>$id?:null,'persisted'=>false,
                'prior_state'=>($prior['owner']??null)===get_current_user_id()&&in_array($prior['state']??null,['pending','completed','needs_review'],true)?$prior['state']:'reserved',
                'requires_operator_review'=>true,'retry_automatically'=>false];
        }

        $id=0;$reason='save_outcome_unknown';
        try{
            // Recheck immediately after acquiring the reservation. The
            // receipt is not a capability, and the ledger is not a save lock.
            if(!DraftWriteGate::approves($input)){throw new RuntimeException('gate_closed_after_reservation');}
            $compiled=(new DraftPreview())->verified_plan($input);
            $post=$compiled['post'];
            // Use ordinary WP sanitizers, slashing and save hooks. No fake
            // editor nonce/screen state and no suppression of native filters.
            $hosted=DraftWriteGate::mode()==='one_plan_staging_fixture';
            $guard_seen=false;
            // Normal WP insert data is slashed. Reject a changed target or
            // publication state before its main row is inserted. Hosted tests
            // also reject any pre-insert content/title rewrite. Do not alter
            // native filters or nested unrelated calls. Post-save callbacks
            // still require verification; this is not a transaction sandbox.
            $guard=static function($data,$postarr,$original,$update) use($key,$post,$input,$hosted,&$guard_seen,&$reason){
                if(($original['meta_input'][self::MARKER]??null)!==$key){return $data;}
                $guard_seen=true;
                if($update||!DraftWriteGate::approves($input)||($data['post_type']??null)!=='page'||
                    ($data['post_status']??null)!=='draft'||(int)($data['post_author']??0)!==get_current_user_id()||
                    (int)($data['post_parent']??-1)!==0||($data['post_password']??null)!==''||
                    ($hosted&&(wp_unslash($data['post_title']??'')!==$post['post_title']||
                        wp_unslash($data['post_content']??'')!==$post['post_content']))){
                    $reason='preinsert_guard_refused';
                    throw new RuntimeException('Native save data differs from the authorized draft.');
                }
                return $data;
            };
            add_filter('wp_insert_post_data',$guard,PHP_INT_MAX,4);
            try{
                $created=wp_insert_post(wp_slash([
                    'post_type'=>'page','post_status'=>'draft','post_author'=>get_current_user_id(),
                    'post_parent'=>0,'post_password'=>'','post_title'=>$post['post_title'],'post_content'=>$post['post_content'],
                    'meta_input'=>['fusion_builder_status'=>'active',self::MARKER=>$key],
                ]),true);
            }finally{remove_filter('wp_insert_post_data',$guard,PHP_INT_MAX);}
            if(is_wp_error($created)||!is_int($created)||$created<1){$reason='wordpress_save_failed';}
            else{
                $id=$created;
                if($guard_seen&&$this->matches($id,$compiled,$key)){
                    if(DraftWriteLedger::finish($key,$reservation,'completed',$id,'verified')){
                        return ['status'=>'created','post_id'=>$id,'post_status'=>'draft','source_hash'=>$compiled['source_hash'],
                            'plan_hash'=>$compiled['plan_hash'],'builder_status'=>'active','persisted'=>true,
                            'storage_verified'=>true,'native_editor_verified'=>false,'requires_operator_review'=>false];
                    }
                    $reason='ledger_completion_unverified';
                }else{$reason='saved_state_mismatch';}
            }
        }catch(\Throwable $e){
            // Vendor/third-party hooks can throw after insertion. Do not
            // return exception text, SQL, paths or user-supplied content.
            if($reason!=='preinsert_guard_refused'){$reason='save_or_verification_interrupted';}
        }
        if($id===0){$id=$this->recover_marked_id($key);}
        $recorded=false;
        try{$recorded=DraftWriteLedger::finish($key,$reservation,'needs_review',$id,$reason);}catch(\Throwable $e){}
        return ['status'=>'needs_review','post_id'=>$id?:null,'persisted'=>$id>0?true:null,
            'storage_verified'=>false,'reason'=>$reason,'ledger_recorded'=>$recorded,
            'requires_operator_review'=>true,'retry_automatically'=>false];
    }

    /** Independent raw storage verification, not a cache-backed post read. */
    private function matches(int $id,array $compiled,string $key):bool {
        global $wpdb;
        $row=$wpdb->get_row($wpdb->prepare(
            "SELECT post_author,post_type,post_status,post_parent,post_password,post_title,post_content FROM {$wpdb->posts} WHERE ID=%d",$id),ARRAY_A);
        if(!is_array($row)||$wpdb->last_error!==''||$row['post_type']!=='page'||$row['post_status']!=='draft'||
            (int)$row['post_author']!==get_current_user_id()||(int)$row['post_parent']!==0||$row['post_password']!==''||
            $row['post_title']!==$compiled['post']['post_title']||$row['post_content']!==$compiled['post']['post_content']){return false;}
        foreach(['fusion_builder_status'=>'active',self::MARKER=>$key] as $name=>$expected){
            $values=$wpdb->get_col($wpdb->prepare("SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id=%d AND meta_key=%s LIMIT 2",$id,$name));
            if($wpdb->last_error!==''||$values!==[$expected]){return false;}
        }
        return true;
    }

    private function recover_marked_id(string $key):int {
        global $wpdb;
        try{
            $ids=$wpdb->get_col($wpdb->prepare(
                "SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key=%s AND meta_value=%s LIMIT 2",self::MARKER,$key));
            if($wpdb->last_error===''&&count($ids)===1&&current_user_can('read_post',(int)$ids[0])){return (int)$ids[0];}
        }catch(\Throwable $e){}
        return 0;
    }

    private function error(string $message):\WP_Error {
        return new \WP_Error('avada_mcp_draft_write_denied',$message);
    }
}
