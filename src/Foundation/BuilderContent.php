<?php
declare(strict_types=1);
namespace AvadaMcp\Foundation;

use AvadaMcp\Avada\LosslessDocument;
use InvalidArgumentException;

/** Inspect bounded source structure; never expose raw form field values,
 * default values, field options, messages, code, or submission data. */
final class BuilderContent {
    public static function families():array{return ['layout_sections','forms','off_canvas','library','templates','mega_menus','post_cards'];}
    public function inspect(string $family,int $id,int $offset=0,int $limit=100){
        if(!in_array($family,self::families(),true)){return BuilderAccess::error('Unsupported content family.');}
        $p=BuilderAccess::post($family,$id);if(is_wp_error($p)){return $p;}
        try{$doc=LosslessDocument::parse($p->post_content);}catch(InvalidArgumentException $e){return BuilderAccess::error('Source exceeds inspection limits.');}
        $tokens=$doc->tokens();$rows=[];$formFields=0;
        $registry=new RegistryInspector();
        $registry->ensure_native_registry();
        $ready=$registry->diagnostics()['ready'];
        $cache=[];
        foreach($tokens as $i=>$t){
            if(!in_array($t['kind'],['open','single'],true)){continue;}
            $tag=$t['tag'];
            if(!SchemaProjection::identifier($tag)||!(str_starts_with($tag,'fusion_')||str_starts_with($tag,'awb_'))){continue;}
            if(!array_key_exists($tag,$cache)){
                // Avoid calling a large schema registry once for every repeated node.
                $cache[$tag]=$ready&&count($cache)<200?is_array($registry->element_schema($tag)):null;
            }
            $parent=$t['parent'];$isField=$family==='forms'&&str_starts_with($tag,'fusion_form_')?$cache[$tag]:false;
            if($isField){$formFields++;}
            $rows[]=['element'=>$tag,'offset'=>$t['start'],'parent_offset'=>$parent===null?null:$tokens[$parent]['start'],
                'registered'=>$cache[$tag],
                'render_shortcode_registered'=>function_exists('shortcode_exists')?shortcode_exists($tag):null,
                'form_field_candidate'=>$isField];
        }
        return ['family'=>$family,'object_id'=>$id,'source_hash'=>$doc->hash(),'total'=>count($rows),'offset'=>$offset,
            'items'=>array_slice($rows,max(0,$offset),max(1,min(100,$limit))),'diagnostics'=>$doc->diagnostics(),
            'editor_registry_ready'=>$ready,'registry_diagnostics'=>$registry->diagnostics(),'registration_unknown_count'=>count(array_filter($rows,static fn($r)=>$r['registered']===null)),
            'form_field_candidates'=>$ready?$formFields:null,'field_values_omitted'=>true,'persisted'=>false];
    }
}
