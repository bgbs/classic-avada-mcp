<?php
declare(strict_types=1);
namespace AvadaMcp\Avada;

use InvalidArgumentException;
use RuntimeException;

/**
 * Pure compiler for a deliberately small, native Flex layout subset.
 * No WordPress writes, arbitrary shortcodes, raw attributes or rendering.
 * The supplied native schema projections must attest the required definitions
 * and shortcode handlers; actual editor/save compatibility is a later gate.
 */
final class DraftPlan {
    public const TAGS=['fusion_builder_container','fusion_builder_row','fusion_builder_column','fusion_title','fusion_text'];
    private const MAX_BYTES=65536;
    private const MAX_LEAVES=48;

    public static function compile(array $input,array $schemas):array {
        self::keys($input,['title','containers'],['title','containers']);
        $title=$input['title'];
        if(!self::plain($title,200,false)){throw new InvalidArgumentException('Draft title must be nonempty plain text, at most 200 bytes.');}
        $containers=$input['containers'];
        self::items($containers,1,8,'containers');

        $policy=self::policy($schemas);
        $normalized=['title'=>$title,'containers'=>[]];
        $source='';$columns=0;$leaves=0;
        foreach($containers as $container){
            self::keys($container,['columns'],['columns']);
            self::items($container['columns'],1,4,'columns');
            $count=count($container['columns']);
            $width='1_'.$count;
            $container_plan=['columns'=>[]];
            $source.='[fusion_builder_container type="flex"][fusion_builder_row]';
            foreach($container['columns'] as $column){
                self::keys($column,['elements'],['elements']);
                self::items($column['elements'],1,8,'elements');
                $column_plan=['elements'=>[]];$columns++;
                // Explicit equal native fractions and full-width small columns.
                $source.='[fusion_builder_column type="'.$width.'" type_small="1_1"]';
                foreach($column['elements'] as $element){
                    self::keys($element,['kind','content','format','size'],['kind','content']);
                    if(++$leaves>self::MAX_LEAVES){throw new InvalidArgumentException('At most 48 content elements are supported.');}
                    $kind=$element['kind'];$content=$element['content'];$format=$element['format']??'plain';
                    if(!in_array($kind,['title','text'],true)||!in_array($format,['plain','rich'],true)){
                        throw new InvalidArgumentException('Only native title and text blocks with reviewed content formats are supported.');
                    }
                    if($format==='rich'){
                        if($kind!=='text'||!is_string($content)||trim($content)===''||!RichText::valid($content)){
                            throw new InvalidArgumentException('Only Text Block accepts the reviewed balanced rich-text subset.');
                        }
                        $encoded=$content;
                    }else{
                        if(!self::plain($content,4096,$kind==='text')){throw new InvalidArgumentException('Unsupported plain content.');}
                        $encoded=str_replace('&','&amp;',$content);
                    }
                    $node=['kind'=>$kind,'content'=>$content,'format'=>$format];
                    if($kind==='title'){
                        $size=$element['size']??'2';
                        if(!is_string($size)||!in_array($size,$policy['title_sizes'],true)){
                            throw new InvalidArgumentException('Heading size is not supported by the current native schema.');
                        }
                        $node['size']=$size;
                        $source.='[fusion_title title_type="text" size="'.$size.'"]'.$encoded.'[/fusion_title]';
                    }else{
                        if(array_key_exists('size',$element)){throw new InvalidArgumentException('Heading size is only allowed on Title.');}
                        $source.='[fusion_text]'.$encoded.'[/fusion_text]';
                    }
                    $column_plan['elements'][]=$node;
                    if(strlen($source)>self::MAX_BYTES){throw new InvalidArgumentException('Generated draft exceeds source size limit.');}
                }
                $source.='[/fusion_builder_column]';$container_plan['columns'][]=$column_plan;
            }
            $source.='[/fusion_builder_row][/fusion_builder_container]';
            $normalized['containers'][]=$container_plan;
        }
        if(strlen($source)>self::MAX_BYTES){throw new InvalidArgumentException('Generated draft exceeds source size limit.');}
        $doc=LosslessDocument::parse($source,array_fill_keys(self::TAGS,[]));
        if(!$doc->is_editable()||$doc->serialize()!==$source){throw new RuntimeException('Generated native source did not round-trip exactly.');}
        $expected=2*count($containers)+$columns+$leaves;
        $opens=array_filter($doc->tokens(),static fn($t)=>$t['kind']==='open');
        if(count($opens)!==$expected){throw new RuntimeException('Generated native source has an unexpected structure.');}
        $post=['post_type'=>'page','post_status'=>'draft','post_title'=>$title,'post_content'=>$source,'fusion_builder_status'=>'active'];
        return ['normalized_plan'=>$normalized,'post'=>$post,'policy'=>$policy,
            'plan_hash'=>hash('sha256',json_encode($post,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES)),
            'source_hash'=>$doc->hash(),'counts'=>['containers'=>count($containers),'rows'=>count($containers),'columns'=>$columns,'elements'=>$leaves,'shortcode_nodes'=>$expected],
            'source_bytes'=>strlen($source)];
    }

    private static function policy(array $schemas):array {
        $required=['fusion_builder_container'=>['type'],'fusion_builder_row'=>[],
            'fusion_builder_column'=>['type','type_small'],'fusion_title'=>['title_type','size'],'fusion_text'=>[]];
        foreach($required as $tag=>$attrs){
            $schema=$schemas[$tag]??null;
            if(!is_array($schema)||($schema['id']??null)!==$tag||($schema['render_shortcode_registered']??null)!==true||
                !is_array($schema['stored_attribute_hints']??null)||array_diff($attrs,$schema['stored_attribute_hints'])!==[]){
                throw new RuntimeException('Required native definition, handler or reviewed attribute is unavailable: '.$tag);
            }
        }
        $sizes=[];
        foreach($schemas['fusion_title']['fields']??[] as $field){
            if(($field['id']??null)!=='size'){continue;}
            foreach($field['details']['choices']??[] as $choice){
                if(in_array($choice['value']??null,['1','2','3','4','5','6'],true)){$sizes[]=$choice['value'];}
            }
        }
        $sizes=array_values(array_unique($sizes));sort($sizes,SORT_STRING);
        if($sizes===[]){throw new RuntimeException('Native heading choices unavailable.');}
        return ['compiler'=>'flex-draft-v1','required_tags'=>self::TAGS,'required_attribute_hints'=>$required,
            'title_sizes'=>$sizes,'column_widths'=>['1_1','1_2','1_3','1_4'],'small_width'=>'1_1'];
    }

    private static function keys($value,array $allowed,array $required):void {
        if(!is_array($value)||array_diff(array_keys($value),$allowed)!==[]||array_diff($required,array_keys($value))!==[]){
            throw new InvalidArgumentException('Unsupported or missing draft plan field.');
        }
    }

    private static function items($value,int $min,int $max,string $name):void {
        if(!is_array($value)||!array_is_list($value)||count($value)<$min||count($value)>$max){
            throw new InvalidArgumentException('Invalid number of '.$name.'.');
        }
    }

    private static function plain($value,int $limit,bool $multiline):bool {
        return is_string($value)&&strlen($value)<=$limit&&trim($value)!==''&&preg_match('//u',$value)===1&&
            strpbrk($value,'[]<>')===false&&
            !preg_match($multiline?'/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/':'/[\x00-\x1f\x7f]/',$value);
    }
}
