<?php
declare(strict_types=1);
namespace AvadaMcp\Avada;

use InvalidArgumentException;
use RuntimeException;

/** Pure compiler for the preview-only Flex layout and single-element insertion. */
final class NativeLayout {
    public const TAGS = ['fusion_title','fusion_text','fusion_button','fusion_alert','fusion_separator'];
    // Keep numeric checks exact, including rows containing thirds.
    public const TWELFTHS = ['1_1'=>12,'1_2'=>6,'1_3'=>4,'2_3'=>8,'1_4'=>3,'3_4'=>9];
    public const ID_PATTERN = '[A-Za-z][A-Za-z0-9_-]{0,63}';

    private static function requireTag(string $tag,array $schemas,array $attributes = []): void {
        $schema = $schemas[$tag] ?? null;
        if (($schema['id'] ?? null) !== $tag || ($schema['render_shortcode_registered'] ?? null) !== true ||
            !is_array($schema['stored_attribute_hints'] ?? null) || array_diff($attributes,$schema['stored_attribute_hints'])) {
            throw new RuntimeException('Native layout control or shortcode unavailable: '.$tag);
        }
    }

    /** One desktop row. Each narrower breakpoint may wrap onto complete new rows. */
    public static function widths(mixed $requested,int $count,array $schemas): array {
        if (!is_array($requested) || array_diff(array_keys($requested),['large','medium','small']) || $count < 1 || $count > 4) {
            throw new InvalidArgumentException('Use one to four columns and large, medium or small widths.');
        }
        $requested += ['large'=>array_fill(0,$count,'1_'.$count),'small'=>array_fill(0,$count,'1_1')];
        $out = [];
        foreach (['large'=>'type','medium'=>'type_medium','small'=>'type_small'] as $state=>$field) {
            if (!array_key_exists($state,$requested)) continue;
            self::requireTag('fusion_builder_column',$schemas,[$field]);
            $values = $requested[$state];
            if (!is_array($values) || !array_is_list($values) || count($values) !== $count) {
                throw new InvalidArgumentException('Supply one width per column for each specified screen size.');
            }
            $used = 0;
            foreach ($values as $i=>$value) {
                if (!is_string($value) || !isset(self::TWELFTHS[$value])) throw new InvalidArgumentException('Unsupported native column fraction.');
                $used += self::TWELFTHS[$value];
                if ($used > 12 || ($used === 12 && $state === 'large' && $i+1 < $count)) {
                    throw new InvalidArgumentException('Column widths exceed a native Flex row.');
                }
                if ($used === 12) $used = 0;
            }
            if ($used !== 0) throw new InvalidArgumentException('Each native Flex row must fill the available width.');
            $out[$field] = $values;
        }
        $found = false;
        foreach ($schemas['fusion_builder_column']['fields'] ?? [] as $field) {
            $id = $field['id'] ?? '';
            if (!isset($out[$id])) continue;
            $d = $field['details'] ?? [];
            if ($found || $id !== 'type' || ($d['type'] ?? null) !== 'column_width' ||
                ($d['responsive'] ?? false) !== true || !empty($d['editor_expansion_required'])) {
                throw new RuntimeException('Ambiguous or unsupported responsive column width control.');
            }
            $found = true;
        }
        if (!$found) throw new RuntimeException('A native responsive column width control is required.');
        return $out;
    }

    public static function container(array $container,array $schemas): string {
        $open = '[fusion_builder_container type="flex"';
        if (array_key_exists('id',$container)) {
            self::requireTag('fusion_builder_container',$schemas,['id']);
            if (!is_string($container['id']) || !preg_match('/^'.self::ID_PATTERN.'$/D',$container['id'])) {
                throw new InvalidArgumentException('Invalid native container ID.');
            }
            $open .= ' id="'.$container['id'].'"';
        }
        return self::opening('fusion_builder_container',$open.']',$container,$schemas);
    }

    public static function column(array $widths,int $i,array $column,array $schemas): string {
        $open = '[fusion_builder_column';
        foreach ($widths as $field=>$values) $open .= ' '.$field.'="'.$values[$i].'"';
        return self::opening('fusion_builder_column',$open.']',$column,$schemas);
    }

    private static function opening(string $tag,string $open,array $node,array $schemas): string {
        if (!array_key_exists('design',$node)) return $open;
        $close = '[/'.$tag.']';
        return substr(self::styled($tag,$open.$close,$node['design'],$schemas),0,-strlen($close));
    }

    /** Use the exact same field constraints as the attribute preview route.
     * No raw attribute strings, dynamic bindings, link overrides or width changes. */
    private static function styled(string $tag,string $source,mixed $design,array $schemas): string {
        if (!is_array($design) || !array_is_list($design) || !$design || count($design)>20) {
            throw new InvalidArgumentException('Specify 1–20 design values per node.');
        }
        $edits = [];
        foreach ($design as $item) {
            if (!is_array($item) || count($item)!==2 || !is_string($item['attribute'] ?? null) ||
                !is_string($item['value'] ?? null) || strlen($item['attribute'])>160 || strlen($item['value'])>160) {
                throw new InvalidArgumentException('A design value needs an attribute and a string value.');
            }
            $name = $item['attribute'];
            if (in_array($tag,['fusion_builder_container','fusion_builder_column'],true) &&
                preg_match('/^(?:(?:min_|max_)?width|type|(?:flex_|content_)?wrap)(?:_|$)/D',$name)) {
                throw new InvalidArgumentException('Use the layout widths to control wrapping.');
            }
            $edits[] = ['offset'=>0,'op'=>'add']+$item;
        }
        $editor = new AttributeEditor($source,[$tag=>$schemas[$tag]]);
        return $editor->preview(hash('sha256',$source),$edits)['source'];
    }

    public static function supportsElement(string $tag,array $schemas): bool {
        if (!in_array($tag,self::TAGS,true)) return false;
        $required = match ($tag) {
            'fusion_title'=>['title_type','size'],
            'fusion_button'=>['link'],
            default=>[],
        };
        try {
            self::requireTag($tag,$schemas,$required);
            if ($tag === 'fusion_title') DraftPlan::title_sizes($schemas);
            return true;
        } catch (RuntimeException $e) {
            return false;
        }
    }

    public static function element(array $node,array $schemas): string {
        $kind = $node['kind'] ?? null;
        $specific = match ($kind) {
            'title'=>['size','content','format'],
            'text','alert'=>['content','format'],
            'button'=>['anchor','content','format'],
            'separator'=>[],
            default=>throw new InvalidArgumentException('Unsupported native layout element.'),
        };
        if (array_diff(array_keys($node),array_merge(['kind','design'],$specific))) {
            throw new InvalidArgumentException('Unexpected field for this native element.');
        }
        $tag = 'fusion_'.$kind;
        if (!self::supportsElement($tag,$schemas)) throw new RuntimeException('Native element unavailable: '.$tag);
        if ($kind === 'separator') {
            $source = '[fusion_separator /]';
        } else {
            $format = array_key_exists('format',$node) ? $node['format'] : 'plain';
            $content = DraftPlan::encode_content($node['content'] ?? null,$kind,$format);
            if (str_contains($content,'\\')) throw new InvalidArgumentException('Only literal element content is supported.');
            $attrs = '';
            if ($kind === 'title') {
                $size = array_key_exists('size',$node) ? $node['size'] : '2';
                if (!in_array($size,DraftPlan::title_sizes($schemas),true)) throw new InvalidArgumentException('Unsupported heading size.');
                $attrs = ' title_type="text" size="'.$size.'"';
            } elseif ($kind === 'button') {
                if (!is_string($node['anchor'] ?? null) || !preg_match('/^#'.self::ID_PATTERN.'$/D',$node['anchor'])) {
                    throw new InvalidArgumentException('Button requires a same-page fragment such as #details.');
                }
                $attrs = ' link="'.$node['anchor'].'"';
            }
            $source = '['.$tag.$attrs.']'.$content.'[/'.$tag.']';
        }
        return array_key_exists('design',$node) ? self::styled($tag,$source,$node['design'],$schemas) : $source;
    }
}
