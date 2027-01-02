<?php
declare(strict_types=1);

namespace AvadaMcp\Avada;

use InvalidArgumentException;
use RuntimeException;

/**
 * Offline/read-only diagnostic for the reviewed generated Flex draft subset.
 * Never a save authorization, normalization, repair, or renderer. Exact
 * creation-time hashes and the existing persistence gate are unchanged.
 */
final class NativeSaveComparison {
    private const COLUMN='fusion_builder_column';
    private const PARENTS=[
        'fusion_builder_container'=>null,
        'fusion_builder_row'=>'fusion_builder_container',
        self::COLUMN=>'fusion_builder_row',
        'fusion_title'=>self::COLUMN,
        'fusion_text'=>self::COLUMN,
    ];
    private const META=['fusion_builder_status','_fusion','_wp_page_template'];
    private const MAX_BYTES=131072;
    private const MAX_NODES=96;

    /**
     * Pass independently verified, unfiltered source bytes. Metadata, if
     * supplied, must be raw row-value lists for all three reviewed keys
     * (an empty list means absence). Do not deserialize or resolve defaults.
     */
    public static function compare(string $approved,string $saved,?string $revision=null,
        ?array $before_meta=null,?array $after_meta=null):array {
        foreach([$approved,$saved,$revision] as $source){
            if($source!==null&&(strlen($source)>self::MAX_BYTES||preg_match('//u',$source)!==1)){
                throw new InvalidArgumentException('Comparison source exceeds the reviewed UTF-8 byte limit.');
            }
        }
        if(strlen($approved)>65536){throw new InvalidArgumentException('Approved source exceeds the compiler byte limit.');}
        $result=[
            'policy'=>'native-flex-draft-comparison-v1',
            'source_bytes'=>['approved'=>strlen($approved),'saved'=>strlen($saved),
                'revision'=>$revision===null?null:strlen($revision)],
            'body_bytes_match'=>$approved===$saved,
            'revision_bytes_match'=>$revision===null?null:$saved===$revision,
            'hierarchy_match'=>null,'text_html_gap_bytes_match'=>null,
            'body_classification'=>'unsupported',
            'attribute_changes'=>[],'tag_syntax_changes'=>[],
            'reviewed_additions'=>0,'styling_caveats'=>0,
            'semantic_equivalence_verified'=>false,'write_authorized'=>false,
        ];
        $meta=self::metadata($before_meta,$after_meta);
        $result['metadata']=$meta;
        try{
            $a=self::shape($approved,true);
            $b=self::shape($saved,false);
        }catch(InvalidArgumentException|RuntimeException $e){
            $result['body_reason']='outside_reviewed_or_unambiguous_draft_subset';
            $result['requires_review']=true;
            return $result;
        }
        $result['node_counts']=['approved'=>count($a['nodes']),'saved'=>count($b['nodes'])];
        $result['hierarchy_match']=$a['hierarchy']===$b['hierarchy'];
        if(!$result['hierarchy_match']){
            $result['body_classification']='requires_review';
            $result['body_reason']='shortcode_hierarchy_changed';
            $result['requires_review']=true;
            return $result;
        }
        $result['text_html_gap_bytes_match']=$a['gaps']===$b['gaps'];
        $result['changed_gap_positions']=[];
        foreach($a['gaps'] as $i=>$gap){
            if($gap!==$b['gaps'][$i]){$result['changed_gap_positions'][]=$i;}
        }

        $unreviewed=false;
        foreach($a['nodes'] as $i=>$before){
            $after=$b['nodes'][$i];
            $changes=[];
            foreach($before['attrs'] as $name=>$value){
                if(!array_key_exists($name,$after['attrs'])){
                    $changes[]=[$name,'removed','existing_attribute_changed'];
                }elseif($after['attrs'][$name]!==$value){
                    $changes[]=[$name,'modified','existing_attribute_changed'];
                }
            }
            $added=array_diff_key($after['attrs'],$before['attrs']);
            foreach($added as $name=>$value){
                $classification=self::classify_addition($a['nodes'],$i,$name,$value);
                if($classification==='reviewed_column_addition'){$result['reviewed_additions']++;}
                elseif($classification==='nondefault_blend_override'){$result['styling_caveats']++;}
                $changes[]=[$name,'added',$classification];
            }
            foreach($changes as [$name,$kind,$classification]){
                if($classification!=='reviewed_column_addition'){$unreviewed=true;}
                // Attribute values and content deliberately stay private.
                $result['attribute_changes'][]=[
                    'node'=>$i,'tag'=>$before['tag'],'attribute'=>$name,'kind'=>$kind,
                    'classification'=>$classification,
                ];
            }
            // Removing exact new attribute lexemes must recover the original
            // opening tag. This refuses reordered existing attributes, changed
            // quoting/case/whitespace and malformed serialization rather than
            // silently folding them into "equivalent".
            if(self::without_added($after,$added)!==$before['open']||
                $before['close']!==$after['close']){
                $result['tag_syntax_changes'][]=$i;
                $unreviewed=true;
            }
        }
        $result['body_classification']=$result['body_bytes_match']?'byte_identical':
            (!$unreviewed&&$result['text_html_gap_bytes_match']&&$result['reviewed_additions']>0?
                'reviewed_column_additions_only':'requires_review');
        $result['requires_review']=$result['body_classification']==='requires_review'||
            $result['revision_bytes_match']!==true||$meta['status']!=='unchanged'||
            !$meta['active_builder_status_verified'];
        return $result;
    }

    /**
     * Ordered hierarchy and exact inter-tag gaps, with every opening tag's
     * attributes validated using the existing lossless parser. The approved
     * side must match the sparse compiler subset, not an arbitrary old page.
     * The saved side may have extra attributes, but not unknown shortcode
     * types, escaped tags or invalid nesting.
     */
    private static function shape(string $source,bool $approved):array {
        $doc=LosslessDocument::parse($source,array_fill_keys(array_keys(self::PARENTS),[]));
        if(!$doc->is_editable()||$doc->serialize()!==$source){throw new RuntimeException('Ambiguous source.');}
        $nodes=[];$stack=[];$hierarchy=[];$gaps=[];$gap='';
        foreach($doc->tokens() as $token){
            $kind=$token['kind'];
            if($kind==='raw'){$gap.=$token['raw'];continue;}
            if(!in_array($kind,['open','close'],true)||!array_key_exists($token['tag'],self::PARENTS)){
                throw new RuntimeException('Unknown or opaque shortcode.');
            }
            $tag=$token['tag'];$parent=$stack===[]?null:$stack[count($stack)-1];
            if($approved&&$gap!==''&&($parent===null||
                !in_array($nodes[$parent]['tag'],['fusion_title','fusion_text'],true))){
                throw new RuntimeException('Non-leaf content outside the compiled subset.');
            }
            $gaps[]=$gap;$gap='';
            if($kind==='close'){
                if($parent===null||$nodes[$parent]['tag']!==$tag){throw new RuntimeException('Invalid close.');}
                $nodes[$parent]['close']=$token['raw'];array_pop($stack);
                $hierarchy[]=['close',$parent,$tag];
                continue;
            }
            if(count($nodes)>=self::MAX_NODES||
                self::PARENTS[$tag]!==($parent===null?null:$nodes[$parent]['tag'])){
                throw new RuntimeException('Outside reviewed hierarchy.');
            }
            $attrs=[];$spans=$doc->attribute_spans($token['start']);
            if(count($spans)>64){throw new RuntimeException('Attribute limit.');}
            foreach($spans as $name=>$span){
                if(!is_string($name)||strlen($name)>160){throw new RuntimeException('Unsupported attribute name.');}
                $attrs[$name]=substr($source,$span['start'],$span['end']-$span['start']);
            }
            if($approved){
                $valid=match($tag){
                    'fusion_builder_container'=>$attrs===['type'=>'flex'],
                    'fusion_builder_row','fusion_text'=>$attrs===[],
                    self::COLUMN=>array_keys($attrs)===['type','type_small']&&
                        in_array($attrs['type'],['1_1','1_2','1_3','1_4'],true)&&$attrs['type_small']==='1_1',
                    'fusion_title'=>array_keys($attrs)===['title_type','size']&&$attrs['title_type']==='text'&&
                        in_array($attrs['size'],['1','2','3','4','5','6'],true),
                };
                if(!$valid){throw new RuntimeException('Approved source is not the sparse draft subset.');}
            }
            $i=count($nodes);
            $nodes[]=['tag'=>$tag,'parent'=>$parent,'attrs'=>$attrs,'spans'=>$spans,
                'start'=>$token['start'],'open'=>$token['raw'],'close'=>''];
            $hierarchy[]=['open',$i,$tag,$parent];$stack[]=$i;
        }
        if($approved&&$gap!==''){throw new RuntimeException('Trailing content outside the compiled subset.');}
        $gaps[]=$gap;
        if($stack!==[]||$nodes===[]){throw new RuntimeException('Incomplete draft.');}
        // Confirm the baseline's native compiler row/column/leaf bounds.
        if($approved){
            $children=[];
            foreach($nodes as $i=>$node){$children[$node['parent']??-1][]=$i;}
            $roots=$children[-1]??[];
            if(count($roots)<1||count($roots)>8){throw new RuntimeException('Invalid container count.');}
            $leaves=0;
            foreach($roots as $root){
                $rows=$children[$root]??[];
                if(count($rows)!==1){throw new RuntimeException('Invalid row count.');}
                $cols=$children[$rows[0]]??[];
                if(count($cols)<1||count($cols)>4){throw new RuntimeException('Invalid column count.');}
                foreach($cols as $col){
                    if($nodes[$col]['attrs']['type']!=='1_'.count($cols)){throw new RuntimeException('Unequal baseline widths.');}
                    $elements=$children[$col]??[];$leaves+=count($elements);
                    if(count($elements)<1||count($elements)>8){throw new RuntimeException('Invalid leaf count.');}
                }
            }
            if($leaves>48){throw new RuntimeException('Leaf limit.');}
        }
        return ['nodes'=>$nodes,'hierarchy'=>$hierarchy,'gaps'=>$gaps];
    }

    private static function classify_addition(array $nodes,int $i,string $name,string $value):string {
        $node=$nodes[$i];
        if($node['tag']!==self::COLUMN){return 'unreviewed_attribute_addition';}
        if($name==='background_blend_mode'&&$value==='overlay'){return 'nondefault_blend_override';}
        $siblings=[];
        foreach($nodes as $j=>$candidate){
            if($candidate['tag']===self::COLUMN&&$candidate['parent']===$node['parent']){$siblings[]=$j;}
        }
        $expected=match($name){
            'layout'=>$node['attrs']['type'],
            'first'=>$siblings[0]===$i?'true':'false',
            'last'=>$siblings[count($siblings)-1]===$i?'true':'false',
            'min_height','link'=>'',
            'hover_type'=>'none',
            'border_position'=>'all',
            default=>null,
        };
        return $expected!==null&&$expected===$value?'reviewed_column_addition':'unreviewed_attribute_addition';
    }

    private static function without_added(array $node,array $added):?string {
        $raw=$node['open'];$cuts=[];
        foreach($added as $name=>$value){
            $span=$node['spans'][$name];$prefix=' '.$name.'="';
            $start=$span['start']-$node['start']-strlen($prefix);
            $lexeme=$prefix.$value.'"';
            if($start<0||substr($raw,$start,strlen($lexeme))!==$lexeme){return null;}
            $cuts[]=[$start,strlen($lexeme)];
        }
        usort($cuts,static fn($a,$b)=>$b[0]<=>$a[0]);
        foreach($cuts as [$start,$length]){$raw=substr_replace($raw,'',$start,$length);}
        return $raw;
    }

    private static function metadata(?array $before,?array $after):array {
        if($before===null&&$after===null){
            return ['status'=>'not_compared','active_builder_status_verified'=>false,'rows'=>[]];
        }
        $rows=[];$status='unchanged';
        foreach([$before,$after] as $snapshot){
            if($snapshot===null||count($snapshot)!==count(self::META)||
                array_diff(self::META,array_keys($snapshot))!==[]){
                throw new InvalidArgumentException('Supply both complete reviewed metadata snapshots.');
            }
            foreach($snapshot as $values){
                if(!is_array($values)||!array_is_list($values)||count($values)>4){throw new InvalidArgumentException('Invalid metadata row list.');}
                foreach($values as $value){
                    if(!is_string($value)||strlen($value)>self::MAX_BYTES){throw new InvalidArgumentException('Invalid metadata row bytes.');}
                }
            }
        }
        foreach(self::META as $key){
            $a=$before[$key];$b=$after[$key];
            $state=count($a)>1||count($b)>1?'ambiguous':($a===$b?'unchanged':
                ($a===[]?'added':($b===[]?'removed':'changed')));
            if($state==='ambiguous'){$status='ambiguous';}
            elseif($state!=='unchanged'&&$status!=='ambiguous'){$status='changed';}
            $rows[$key]=['before_count'=>count($a),'after_count'=>count($b),'state'=>$state];
        }
        return ['status'=>$status,'active_builder_status_verified'=>
            $before['fusion_builder_status']===['active']&&$after['fusion_builder_status']===['active'],
            'rows'=>$rows];
    }
}
