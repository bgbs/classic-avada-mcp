<?php
declare(strict_types=1);
namespace AvadaMcp\Avada;

/** Narrow rich-text subset: balanced formatting, paragraphs and line breaks.
 * No attributes, links, images, embedded shortcodes, or executable markup.
 */
final class RichText {
    // Existing structural previews retain their original byte limit. A caller
    // that checks its own character limit may pass a larger byte ceiling.
    public static function valid($text,int $max_bytes=4096):bool {
        if(!is_string($text)||strlen($text)>$max_bytes||preg_match('//u',$text)!==1||
            strpbrk($text,'[]')!==false||preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/',$text)){return false;}
        $parts=preg_split('/(<[^>]*>)/',$text,-1,PREG_SPLIT_DELIM_CAPTURE);
        $stack=[];
        foreach($parts as $part){
            if(strpbrk($part,'<>')===false){
                if(preg_match('/&(?!amp;|lt;|gt;|quot;|apos;|nbsp;)/',$part)){return false;}
                continue;
            }
            if(preg_match('~^<br\s*/?>$~D',$part)){continue;}
            if(!preg_match('~^<(/?)(p|strong|em|b|i|u|s|ul|ol|li)>$~D',$part,$m)){return false;}
            if($m[1]==='/'){
                if(array_pop($stack)!==$m[2]){return false;}
            }else{
                $parent=$stack===[]?null:$stack[count($stack)-1];
                if($m[2]==='li'&&!in_array($parent,['ul','ol'],true)){return false;}
                if(in_array($parent,['ul','ol'],true)&&$m[2]!=='li'){return false;}
                if(in_array($m[2],['p','ul','ol'],true)&&!in_array($parent,[null,'li'],true)){return false;}
                $stack[]=$m[2];
                if(count($stack)>16){return false;}
            }
        }
        return $stack===[];
    }
}
