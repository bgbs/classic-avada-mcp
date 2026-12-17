<?php
declare(strict_types=1);
namespace AvadaMcp\Foundation;

/**
 * Revalidate a receipt against a freshly generated proposal. This is a
 * pre-commit gate, not a writer or proof of atomicity. No write path exists.
 */
final class ChangeGate {
    public function verify(array $input) {
        $kind=$input['kind']??null;$id=$input['page_id']??null;
        $before=$input['before_hash']??null;$after=$input['after_hash']??null;
        $ops=$input['operations']??null;$receipt=$input['receipt']??null;
        if(!in_array($kind,['page-structure','page-attributes','page-options'],true)||!is_int($id)||
            !is_string($before)||!is_string($after)||!is_array($ops)||!is_array($receipt)){
            return $this->error('Invalid receipt verification request.');
        }
        if(!ChangeReceipt::verify($receipt,$kind,$id,$before,$after,$ops)){
            return $this->error('Invalid, expired or mismatched receipt.');
        }
        // Regenerate server-side; never accept client-supplied replacement source.
        $preview=match($kind){
            'page-structure'=>(new PagePreview())->preview(['page_id'=>$id,'source_hash'=>$before,'operations'=>$ops]),
            'page-attributes'=>(new ElementPreview())->preview(['page_id'=>$id,'source_hash'=>$before,'edits'=>$ops]),
            'page-options'=>(new PageOptions())->preview($id,$before,$ops),
        };
        if(is_wp_error($preview)){return $preview;}
        $actual=$preview['after_hash']??$preview['proposed_hash']??'';
        if(!is_string($actual)||!hash_equals($after,$actual)){return $this->error('Regenerated proposal differs from approved preview.');}
        $preflight=$preview['preflight'];
        return ['verified'=>true,'page_id'=>$id,'kind'=>$kind,'before_hash'=>$before,'after_hash'=>$after,
            'preflight'=>$preflight,'blocked_by_editor_lock'=>$preflight['another_editor_has_lock'],
            'backup_scope'=>$kind==='page-options'?'full_original_fusion_metadata_required':'original_post_content_and_builder_metadata_required',
            'write_supported'=>false,'persisted'=>false,
            'remaining_gates'=>['licensed_native_validation','atomic_compare_and_commit','restorable_backup','native_save_hooks','cache_invalidation','post_save_verification']];
    }
    private function error(string $msg):\WP_Error{return new \WP_Error('avada_mcp_change_gate_failed',$msg);}
}
