<?php
declare(strict_types=1);
namespace AvadaMcp\Avada;

/** Bounded structural inspection only. Never evaluate a binding or expose its arguments. */
final class DynamicBindings {
    private const INVALID = ['status'=>'invalid','source'=>'other','target'=>'other'];
    private const UNSUPPORTED = ['status'=>'unsupported','source'=>'other','target'=>'other'];

    /** Input is the original attribute name => string value map. Every non-null result is protected. */
    public static function describe(array $attributes): ?array {
        $keys = array_change_key_case($attributes,CASE_LOWER);
        if (!array_key_exists('dynamic_params',$keys)) {
            return array_key_exists('dynamic_data',$keys) ? self::UNSUPPORTED : null;
        }
        $encoded = $keys['dynamic_params'];
        if (count($keys) !== count($attributes) || array_key_exists('dynamic_data',$keys)
            || !is_string($encoded) || $encoded === '' || strlen($encoded) > 4096) {
            return self::INVALID;
        }
        $json = base64_decode($encoded,true);
        if ($json === false || base64_encode($json) !== $encoded) return self::INVALID;
        $map = json_decode($json,false,6);
        if (!$map instanceof \stdClass || !get_object_vars($map)) return self::INVALID;
        // Recognize compact native JSON only. Re-encoding also catches duplicate
        // keys that a normal JSON decode would silently collapse.
        if (json_encode($map) !== $json && json_encode($map,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) !== $json) {
            return self::UNSUPPORTED;
        }
        $entries = get_object_vars($map);
        if (count($entries) !== 1) return self::UNSUPPORTED;
        $target = array_key_first($entries) === 'element_content' ? 'element_content' : 'other';
        $binding = reset($entries);
        if (!$binding instanceof \stdClass || !is_string($binding->data ?? null) || $binding->data === '') {
            return self::INVALID;
        }
        $source = in_array($binding->data,['post_title','acf_text'],true) ? $binding->data : 'other';
        $args = get_object_vars($binding);
        $known = match ($source) {
            'post_title' => !array_diff(array_keys($args),['data','include_context'])
                && (!array_key_exists('include_context',$args) || in_array($args['include_context'],['no','yes'],true)),
            'acf_text' => count($args) === 2 && is_string($binding->field ?? null)
                && preg_match('/^(?!awb_acfop_)[a-z][a-z0-9_-]{0,127}$/iD',$binding->field) === 1,
            default => false,
        };
        return ['status'=>$known && $target === 'element_content' ? 'recognized' : 'unsupported',
            'source'=>$source,'target'=>$target];
    }

    public static function encodePostTitle(): string {
        return base64_encode('{"element_content":{"data":"post_title","include_context":"no"}}');
    }

    /** Local eligibility only. The caller must verify ancestry, native registry and original spans. */
    public static function canBindPostTitle(string $tag, array $attrs, string $body): bool {
        $title = $tag === 'fusion_title';
        if ((!$title && $tag !== 'fusion_text') || strlen($body) > 4096 || preg_match('/\S/u',$body) !== 1
            || strpbrk($body,'[]<>&{}\\') !== false || preg_match('/\p{Cc}|%[0-9a-f]{2}/iu',$body) !== 0) {
            return false;
        }
        // Preserve only simple static styling in place. An unknown, shared,
        // conditional or dynamic attribute blocks the entire proposed binding.
        foreach ($attrs as $name=>$value) {
            if (!is_string($name) || !is_string($value) || strlen($value) > 512) return false;
            $ok = match ($name) {
                'size' => $title && preg_match('/^[1-6]$/D',$value),
                'title_type' => $title && in_array($value,['','text'],true),
                'title_link' => $title && in_array($value,['','off','no','0'],true),
                'class','id' => preg_match('/^[a-z0-9_ -]*$/iD',$value),
                'text_color' => preg_match('/^(?:#[a-f0-9]{3,4}|#[a-f0-9]{6}(?:[a-f0-9]{2})?|var\(--awb-color[0-9]{1,4}\))?$/iD',$value),
                default => preg_match('/^margin_(top|right|bottom|left)(?:_(medium|small|mobile))?$/D',$name)
                    && preg_match('/^(?:-?[0-9]{1,5}(?:\.[0-9]{1,4})?(?:px|%|em|rem|vw|vh)?)?$/D',$value),
            };
            if (!$ok) return false;
        }
        return true;
    }
}
