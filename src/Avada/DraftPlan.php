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

    /** The writer uses the default grammar. Only previews opt into the new layout. */
    public static function compile(array $input,array $schemas,bool $allowResponsive=false):array {
        $responsive=$allowResponsive && ($input['layout']??null)==='responsive';
        self::keys($input,$responsive?['title','containers','layout']:['title','containers'],['title','containers']);
        $title=$input['title'];
        self::validate_length($title,200,'Draft title');
        if(!self::plain($title,false)){throw new InvalidArgumentException('Draft title must be nonempty plain text without markup or shortcodes.');}
        $containers=$input['containers'];
        self::items($containers,1,8,'containers');

        $policy=self::policy($schemas);
        $normalized=['title'=>$title,'containers'=>[]];
        $ids=$links=[];
        if($responsive){
            $normalized['layout']='responsive';
            $policy['compiler']='responsive-preview-v1';
            $policy['column_widths']=array_keys(NativeLayout::TWELFTHS);
            unset($policy['small_width']);
        }
        $source='';$columns=0;$leaves=0;
        foreach($containers as $container){
            self::keys($container,$responsive?['columns','id','design','widths']:['columns'],['columns']);
            self::items($container['columns'],1,4,'columns');
            $count=count($container['columns']);
            $width='1_'.$count;
            $container_plan=['columns'=>[]];
            if($responsive){
                $widths=NativeLayout::widths(array_key_exists('widths',$container)?$container['widths']:[],$count,$schemas);
                $source.=NativeLayout::container($container,$schemas);
                if(isset($container['id'])){
                    $id=$container['id'];
                    if(isset($ids[$id])){throw new InvalidArgumentException('Duplicate native container ID.');}
                    $ids[$id]=true;
                }
            }else{
                $source.='[fusion_builder_container type="flex"]';
            }
            $source.='[fusion_builder_row]';
            foreach($container['columns'] as $i=>$column){
                self::keys($column,$responsive?['elements','design']:['elements'],['elements']);
                self::items($column['elements'],1,8,'elements');
                $column_plan=['elements'=>[]];$columns++;
                $source.=$responsive?NativeLayout::column($widths,$i,$column,$schemas):
                    '[fusion_builder_column type="'.$width.'" type_small="1_1"]';
                foreach($column['elements'] as $element){
                    if(++$leaves>self::MAX_LEAVES){throw new InvalidArgumentException('At most 48 content elements are supported.');}
                    if($responsive){
                        if(!is_array($element)){throw new InvalidArgumentException('Expected a native element.');}
                        $source.=NativeLayout::element($element,$schemas);
                        if($element['kind']==='button'){$links[]=substr($element['anchor'],1);}
                        if(strlen($source)>self::MAX_BYTES){throw new InvalidArgumentException('Generated draft exceeds source size limit.');}
                        continue;
                    }
                    self::keys($element,['kind','content','format','size'],['kind','content']);
                    $kind=$element['kind'];$content=$element['content'];$format=$element['format']??'plain';
                    if(!in_array($kind,['title','text'],true)||!in_array($format,['plain','rich'],true)){
                        throw new InvalidArgumentException('Only native title and text blocks with reviewed content formats are supported.');
                    }
                    $encoded=self::encode_content($content,$kind,$format);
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
            $normalized['containers'][]=$responsive?$container:$container_plan;
        }
        if(strlen($source)>self::MAX_BYTES){throw new InvalidArgumentException('Generated draft exceeds source size limit.');}
        if(array_diff($links,array_keys($ids))){throw new InvalidArgumentException('Button anchor does not match a container ID in this plan.');}
        $tags=$responsive?array_merge(self::TAGS,NativeLayout::TAGS):self::TAGS;
        $doc=LosslessDocument::parse($source,array_fill_keys($tags,[]));
        if(!$doc->is_editable()||$doc->serialize()!==$source){throw new RuntimeException('Generated native source did not round-trip exactly.');}
        $expected=2*count($containers)+$columns+$leaves;
        $opens=array_filter($doc->tokens(),static fn($t)=>in_array($t['kind'],['open','single'],true));
        if($responsive){
            // Record only used definitions. A constraint or storage-key change
            // must invalidate the proof even if the same source still parses.
            foreach(array_unique(array_column($opens,'tag')) as $tag){
                $schema=$schemas[$tag];
                $policy['native_controls'][$tag]=hash('sha256',json_encode([
                    $schema['stored_attribute_hints'],$schema['fields']??[],
                ],JSON_THROW_ON_ERROR));
            }
            $normalized=self::canonical($normalized);
        }
        if(count($opens)!==$expected){throw new RuntimeException('Generated native source has an unexpected structure.');}
        $post=['post_type'=>'page','post_status'=>'draft','post_title'=>$title,'post_content'=>$source,'fusion_builder_status'=>'active'];
        return ['normalized_plan'=>$normalized,'post'=>$post,'policy'=>$policy,
            'plan_hash'=>hash('sha256',json_encode($post,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES)),
            'source_hash'=>$doc->hash(),'counts'=>['containers'=>count($containers),'rows'=>count($containers),'columns'=>$columns,'elements'=>$leaves,'shortcode_nodes'=>$expected],
            'source_bytes'=>strlen($source)];
    }

    /** Normalize object key order after all shape and length checks. */
    private static function canonical(array $value):array {
        if(!array_is_list($value)){ksort($value,SORT_STRING);}
        foreach($value as $key=>$item){if(is_array($item)){$value[$key]=self::canonical($item);}}
        return $value;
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
        $sizes=self::title_sizes($schemas);
        return ['compiler'=>'flex-draft-v2','title_character_limit'=>200,'content_character_limit'=>4096,'generated_source_byte_limit'=>self::MAX_BYTES,'required_tags'=>self::TAGS,'required_attribute_hints'=>$required,
            'title_sizes'=>$sizes,'column_widths'=>['1_1','1_2','1_3','1_4'],'small_width'=>'1_1'];
    }

    public static function title_sizes(array $schemas):array {
        $sizes=[];
        foreach($schemas['fusion_title']['fields']??[] as $field){
            if(($field['id']??null)!=='size'){continue;}
            foreach($field['details']['choices']??[] as $choice){
                if(in_array($choice['value']??null,['1','2','3','4','5','6'],true)){$sizes[]=$choice['value'];}
            }
        }
        $sizes=array_values(array_unique($sizes));sort($sizes,SORT_STRING);
        if($sizes===[]){throw new RuntimeException('Native heading choices unavailable.');}
        return $sizes;
    }

    public static function encode_content(mixed $content,string $kind,mixed $format):string {
        if(!in_array($format,['plain','rich'],true)){throw new InvalidArgumentException('Unsupported content format.');}
        self::validate_length($content,4096,'Element content');
        if(strpbrk($content,'{}')!==false){throw new InvalidArgumentException('Inline expressions are protected.');}
        if($format==='rich'){
            if($kind!=='text'||!is_string($content)||trim($content)===''||!RichText::valid($content,16384)){
                throw new InvalidArgumentException('Only Text Block accepts the reviewed balanced rich-text subset.');
            }
            $encoded=$content;
        }else{
            if(!self::plain($content,$kind==='text')){throw new InvalidArgumentException('Unsupported plain content.');}
            $encoded=str_replace('&','&amp;',$content);
        }
        return $encoded;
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

    /**
     * JSON Schema string lengths are Unicode code points, not bytes or
     * grapheme clusters. Check byte upper bound first; count only bounded
     * valid UTF-8. No mbstring dependency. The generated source has its own
     * independent byte budget after encoding and adding shortcode markup.
     */
    private static function validate_length($value,int $limit,string $label):void {
        if(!is_string($value)||$value===''||preg_match('//u',$value)!==1){
            throw new InvalidArgumentException($label.' must be nonempty valid UTF-8 text.');
        }
        if(strlen($value)>4*$limit||preg_match_all('/./us',$value)>$limit){
            throw new InvalidArgumentException($label.' exceeds '.$limit.' Unicode characters.');
        }
    }

    private static function plain($value,bool $multiline):bool {
        return is_string($value)&&trim($value)!==''&&preg_match('//u',$value)===1&&
            strpbrk($value,'[]<>')===false&&
            !preg_match($multiline?'/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/':'/[\x00-\x1f\x7f]/',$value);
    }
}
