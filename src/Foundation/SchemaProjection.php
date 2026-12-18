<?php
declare(strict_types=1);
namespace AvadaMcp\Foundation;

/**
 * Bounded, inert projection of native field definitions. Never export callable
 * values, raw HTML, arbitrary metadata, code or unreviewed saved field values.
 * These are schema hints, not a complete Avada validation implementation.
 */
final class SchemaProjection {
    public static function sensitive(string $id): bool {
        return preg_match('/password|passwd|secret|token|credential|purchase|license|api.?key|access.?key|private.?key|recaptcha|turnstile|tracking.?code|custom.?code|smtp|webhook|authorization/i', $id) === 1;
    }

    public static function identifier($value): bool {
        return is_string($value) && preg_match('/^[a-zA-Z0-9_-]{1,160}$/D', $value) === 1;
    }

    public static function label($value): string {
        if (!is_string($value) || preg_match('//u', $value) !== 1) {
            return '';
        }
        $plain = trim(wp_strip_all_tags($value));
        return function_exists('mb_substr') ? mb_substr($plain, 0, 160) : (strlen($plain) <= 160 ? $plain : '');
    }

    /** CSS literal/token subset; no arbitrary CSS, URLs, functions or code. */
    public static function color($v): bool {
        if (!is_string($v) || strlen($v)>80) { return false; }
        if (preg_match('/^(?:#(?:[a-fA-F0-9]{3}|[a-fA-F0-9]{4}|[a-fA-F0-9]{6}|[a-fA-F0-9]{8})|transparent|currentColor|var\(--awb-color[0-9]{1,4}\))$/D',$v)) { return true; }
        if (!preg_match('/^(rgb|rgba)\(\s*([0-9]{1,3})\s*,\s*([0-9]{1,3})\s*,\s*([0-9]{1,3})(?:\s*,\s*(0(?:\.[0-9]+)?|1(?:\.0+)?|\.[0-9]+))?\s*\)$/D',$v,$m)) { return false; }
        return max((int)$m[2],(int)$m[3],(int)$m[4])<=255 && (($m[1]==='rgba')===isset($m[5]));
    }

    public static function dimension($v): bool {
        return is_string($v) && strlen($v) <= 48 && preg_match('/^(?:-?[0-9]{1,5}(?:\.[0-9]{1,5})?(?:px|em|rem|%|vw|vh|vmin|vmax|ch)?|auto|none|inherit|normal)$/D', $v) === 1;
    }

    private static function number($v): bool {
        return (is_int($v) || is_float($v) || (is_string($v) && preg_match('/^-?[0-9]{1,9}(?:\.[0-9]{1,8})?$/D', $v))) && is_finite((float) $v);
    }

    private static function design_enum(string $id): bool {
        return preg_match('/^(?:(?:content_|text_|vertical_|horizontal_|button_|title_|image_|column_|row_|container_|flex_|background_)?(?:alignment|align|size|type|style|position|direction|justify_content|align_items|wrap|visibility|animation_type|animation_direction|border_style|text_transform)|layout|responsive|mobile_zoom|focus_ring_style|link_decoration(?:_line|_style)?)(?:_(?:small|medium|large|mobile|tablet))?$/D', $id) === 1;
    }

    private static function enum_value($value): bool {
        return (is_int($value) || is_bool($value)) || (is_string($value) && preg_match('/^[A-Za-z0-9_-]{0,64}$/D', $value) === 1);
    }

    public static function field(string $id, array $field): array {
        $type = self::identifier($field['type'] ?? null) ? $field['type'] : 'unknown';
        $out = [
            'type' => $type,
            'responsive' => !empty($field['responsive']) || preg_match('/_(small|medium|large|mobile|tablet)$/D', $id) === 1,
            'responsive_metadata_present' => array_key_exists('responsive', $field),
            'dynamic_data_supported' => !empty($field['dynamic_data']) || !empty($field['dynamic']),
            'dynamic_metadata_present' => array_key_exists('dynamic_data', $field) || array_key_exists('dynamic', $field),
            'global_reference_supported' => !empty($field['global']) || !empty($field['allow_globals']),
            'conditional_metadata_present' => isset($field['dependency']) || isset($field['dependencies']) || isset($field['required']),
        ];
        // Some registries place slider bounds under choices; others on the field.
        $choice = $field['choices'] ?? $field['value'] ?? $field['options'] ?? [];
        if (in_array($type, ['range','slider','number','numeric'], true)) {
            foreach (['min','max','step'] as $key) {
                $v = $field[$key] ?? (is_array($choice) ? ($choice[$key] ?? null) : null);
                if (self::number($v)) {
                    $out['constraints'][$key] = $v;
                }
            }
        }
        $default = $field['default'] ?? null;
        $is_numeric = in_array($type, ['range','slider','number','numeric'], true);
        $is_color = in_array($type, ['color','colorpicker','color-alpha','color-alpha-picker'], true);
        $is_dimension = in_array($type, ['dimension','dimension-field','spacing'], true);
        $is_enum = self::design_enum($id) && in_array($type, ['select','radio','radio-buttonset','radio_button_set','buttonset','checkbox','switch','selectgroup'], true);
        $is_toggle = in_array($type, ['switch','toggle'], true);
        if (($is_numeric && self::number($default)) || ($is_color && self::color($default)) ||
            ($is_dimension && self::dimension($default)) ||
            (($is_enum || $is_toggle) && self::enum_value($default))) {
            $out['default'] = $default;
        }
        if ($is_dimension && is_array($default)) {
            $parts = [];
            foreach (['top','right','bottom','left','width','height'] as $key) {
                if (isset($default[$key]) && self::dimension($default[$key])) {
                    $parts[$key] = $default[$key];
                }
            }
            if ($parts !== [] && count($parts) === count($default)) {
                $out['default'] = $parts;
            }
        }
        if ($is_enum && is_array($choice) && count($choice) <= 100) {
            $options = [];
            foreach ($choice as $value => $label) {
                if (!self::enum_value($value) || !is_string($label) || strlen($label) > 320) {
                    continue;
                }
                $options[] = ['value' => (string) $value, 'label' => self::label($label)];
            }
            if ($options !== []) {
                $out['choices'] = $options;
            }
        }
        if ($is_dimension) {
            $units = is_array($choice) ? ($choice['units'] ?? $choice) : [];
            if (is_array($units)) {
                $out['units'] = array_values(array_intersect(['px','%','em','rem','vw','vh','vmin','vmax','ch'], array_filter($units, 'is_string')));
            }
            // Advertise only special keywords evidenced by this field's
            // native default or explicit choices, not all CSS keywords.
            $keywords=['auto','none','inherit','normal'];
            $evidence=is_string($default)?[$default]:[];
            if(is_array($units)){
                foreach($units as $key=>$value){
                    if(is_string($key)){$evidence[]=$key;}
                    if(is_string($value)){$evidence[]=$value;}
                }
            }
            $out['keywords']=array_values(array_intersect($keywords,$evidence));
        }
        // Project only simple dependencies on nonsensitive design controls.
        $deps = $field['dependency'] ?? $field['dependencies'] ?? $field['required'] ?? [];
        if (is_array($deps) && count($deps) <= 100) {
            if (isset($deps['param_name']) || isset($deps['setting']) || isset($deps['field']) || isset($deps['element'])) {
                $deps = [$deps];
            }
            foreach ($deps as $rule) {
                if (!is_array($rule)) {
                    continue;
                }
                $name = $rule['param_name'] ?? $rule['setting'] ?? $rule['field'] ?? $rule['element'] ?? null;
                $op = $rule['operator'] ?? $rule['comparison'] ?? null;
                $value = $rule['value'] ?? null;
                if (!self::identifier($name) || self::sensitive($name) ||
                    !in_array($op, ['==','===','!=','!==','>','>=','<','<=','contains','not_contains','in','not_in'], true)) {
                    continue;
                }
                if (is_array($value)) {
                    if (count($value) > 30 || !array_is_list($value) || count(array_filter($value, [self::class, 'enum_value'])) !== count($value)) {
                        continue;
                    }
                } elseif (!self::enum_value($value)) {
                    continue;
                }
                $out['dependencies'][] = ['field' => $name, 'operator' => $op, 'value' => $value];
            }
        }
        if (array_key_exists('default', $field) && !array_key_exists('default', $out)) {
            $out['default_omitted'] = true;
        }
        $out['partial_schema'] = true;
        return $out;
    }
}
