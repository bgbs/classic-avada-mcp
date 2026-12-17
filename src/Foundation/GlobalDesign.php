<?php
declare(strict_types=1);
namespace AvadaMcp\Foundation;

/**
 * Explicit, read-only access to selected native design settings. No generic
 * option-name access, no database writes and no claim of effective CSS values.
 */
final class GlobalDesign {
    private const TYPES = [
        'layout'=>'enum','site_width'=>'dimension','hundredp_padding'=>'dimension','main_padding'=>'spacing',
        'responsive'=>'bool','mobile_zoom'=>'bool','visibility_small'=>'breakpoint','visibility_medium'=>'breakpoint',
        'grid_main_break_point'=>'breakpoint','side_header_break_point'=>'breakpoint','content_break_point'=>'breakpoint','sidebar_break_point'=>'breakpoint',
        'typography_sensitivity'=>'number','typography_factor'=>'number',
        'primary_color'=>'color','link_color'=>'color','link_hover_color'=>'color','focus_ring_color'=>'color',
        'focus_ring_width'=>'number','focus_ring_offset'=>'number','focus_ring_style'=>'enum',
        'color_palette'=>'palette','typography_sets'=>'sets','body_typography'=>'typography',
        'h1_typography'=>'typography','h2_typography'=>'typography','h3_typography'=>'typography',
        'h4_typography'=>'typography','h5_typography'=>'typography','h6_typography'=>'typography',
    ];
    private const TYPOGRAPHY_KEYS = ['font-family','font-backup','font-size','variant','font-weight','font-style','line-height','letter-spacing','text-transform','color'];

    public static function ids(): array { return array_keys(self::TYPES); }

    public function read(array $ids = []) {
        $state = $this->state();
        if ($state instanceof \WP_Error) {
            return $state;
        }
        if ($ids === []) {
            $ids = self::ids();
        }
        if (count($ids) > count(self::TYPES)) {
            return $this->error('Too many settings requested.');
        }
        $items = [];
        foreach (array_unique($ids, SORT_REGULAR) as $id) {
            if (!is_string($id) || !isset(self::TYPES[$id])) {
                return $this->error('Setting is outside the design allowlist.');
            }
            if (!isset($state['fields'][$id]) || !is_array($state['fields'][$id])) {
                $items[] = ['id'=>$id,'available'=>false];
                continue;
            }
            $field = $state['fields'][$id];
            if (!$this->same_store($field, $state['store'])) {
                $items[] = ['id'=>$id,'available'=>false,'reason'=>'different_option_context'];
                continue;
            }
            $type = self::TYPES[$id];
            $stored = array_key_exists($id, $state['values']);
            $value = $stored ? $state['values'][$id] : ($field['default'] ?? null);
            $projected = $this->project($type, $value, $id);
            $items[] = [
                'id'=>$id, 'available'=>true, 'type'=>$type,
                'source'=>$stored?'stored':'schema_default',
                'value_available'=>$projected !== null,
                'value'=>$projected,
                'schema'=>SchemaProjection::field($id, $field),
            ];
        }
        return [
            'items'=>$items, 'snapshot'=>$state['snapshot'],
            'value_semantics'=>'stored_or_schema_default_not_effective',
            'write_tools_enabled'=>false,
        ];
    }

    public function preview(string $snapshot, array $changes) {
        $state = $this->state();
        if ($state instanceof \WP_Error) {
            return $state;
        }
        if (!hash_equals($state['snapshot'], $snapshot)) {
            return $this->error('Stale design snapshot; read again.');
        }
        if ($changes === [] || count($changes)>20) {
            return $this->error('Supply 1–20 design changes.');
        }
        $proposed = $state['values'];
        $diff = [];
        foreach ($changes as $change) {
            if (!is_array($change)) { return $this->error('Invalid change shape.'); }
            $id = $change['id'] ?? null;
            $v = $change['value'] ?? null;
            if (!is_array($change) || !is_string($id) || !isset(self::TYPES[$id]) || isset($diff[$id]) ||
                !isset($state['fields'][$id]) || !is_array($state['fields'][$id])) {
                return $this->error('Unknown, duplicate or unavailable design setting.');
            }
            $field = $state['fields'][$id];
            $type = self::TYPES[$id];
            if (!$this->same_store($field, $state['store']) || in_array($type,['palette','sets','typography','spacing'],true) ||
                !(is_string($v) || is_int($v) || is_float($v) || is_bool($v)) ||
                $this->project($type,$v,$id) === null || !$this->validate_scalar($id,$type,$v,$field)) {
                return $this->error('Unsupported design value or preview type: ' . $id);
            }
            $old = array_key_exists($id,$proposed) ? $proposed[$id] : ($field['default'] ?? null);
            $old_projected = $this->project($type,$old,$id);
            if ($old_projected === null) {
                return $this->error('Existing setting cannot be safely interpreted: ' . $id);
            }
            $diff[$id] = ['id'=>$id,'before'=>$old_projected,'after'=>$v];
            $proposed[$id] = $v;
        }
        if (isset($diff['visibility_small']) || isset($diff['visibility_medium'])) {
            $small = $proposed['visibility_small'] ?? ($state['fields']['visibility_small']['default'] ?? null);
            $medium = $proposed['visibility_medium'] ?? ($state['fields']['visibility_medium']['default'] ?? null);
            if ($this->project('breakpoint',$small,'visibility_small') === null ||
                $this->project('breakpoint',$medium,'visibility_medium') === null || (float)$small >= (float)$medium) {
                return $this->error('Small breakpoint must be below medium.');
            }
        }
        return ['snapshot'=>$snapshot,'changes'=>array_values($diff),'persisted'=>false,'requires_native_validation'=>true];
    }

    private function error(string $message): \WP_Error {
        return new \WP_Error('avada_mcp_design_unavailable', $message);
    }

    private function state() {
        if (strtolower(get_template()) !== 'avada' || !is_callable(['Avada_Options','get_option_fields']) || !is_callable(['Avada','get_option_name'])) {
            return $this->error('Classic Avada design registry is unavailable.');
        }
        $store = \Avada::get_option_name();
        if (!is_string($store) || !preg_match('/^fusion_options(?:_[A-Za-z0-9_-]{1,40})?$/D',$store)) {
            return $this->error('Unrecognized native option context.');
        }
        $fields = \Avada_Options::get_option_fields();
        $values = get_option($store, []);
        if (!is_array($fields) || $fields === [] || !is_array($values)) {
            return $this->error('Native design schema or option store unavailable.');
        }
        // Hash only the projected allowlisted values and their native schema
        // hints, not the full option database or secrets. No arbitrary hashing
        // of objects/callbacks. The context is included for multilingual stores.
        $basis = [$store];
        foreach (self::TYPES as $id=>$type) {
            if (!isset($fields[$id]) || !is_array($fields[$id])) { continue; }
            $present = array_key_exists($id,$values);
            $basis[$id] = [$present, $this->project($type,$present?$values[$id]:($fields[$id]['default']??null),$id),
                $this->same_store($fields[$id],$store), SchemaProjection::field($id,$fields[$id])];
        }
        $encoded = json_encode($basis, JSON_INVALID_UTF8_SUBSTITUTE);
        if ($encoded === false) { return $this->error('Unable to build snapshot.'); }
        return ['store'=>$store,'fields'=>$fields,'values'=>$values,'snapshot'=>hash('sha256',$encoded)];
    }

    private function same_store(array $field,string $store): bool {
        return !isset($field['option_name']) || $field['option_name'] === $store;
    }

    private function project(string $type,$value,string $id) {
        if ($type==='color') { return SchemaProjection::color($value)?$value:null; }
        if ($type==='dimension') { return SchemaProjection::dimension($value)?$value:null; }
        if ($type==='bool') { return in_array($value,[true,false,0,1,'0','1','yes','no','on','off'],true)?$value:null; }
        if ($type==='breakpoint' || $type==='number') {
            if (!(is_int($value)||is_float($value)||(is_string($value)&&preg_match('/^-?[0-9]{1,5}(?:\.[0-9]{1,5})?$/D',$value))) ||
                !is_finite((float)$value) || (float)$value < ($id==='focus_ring_offset' ? -8 : 0) || (float)$value>10000 || ($type==='breakpoint' && floor((float)$value)!==(float)$value)) { return null; }
            return $value;
        }
        if ($type==='enum') {
            $allowed = $id==='layout'?['wide','boxed']:['custom','browser'];
            return in_array($value,$allowed,true)?$value:null;
        }
        if (!is_array($value) || count($value)>100) { return null; }
        $out=[];
        if ($type==='spacing') {
            foreach (['top','right','bottom','left'] as $key) {
                if (isset($value[$key]) && SchemaProjection::dimension($value[$key])) { $out[$key]=$value[$key]; }
            }
        } elseif ($type==='palette') {
            foreach ($value as $key=>$row) {
                if (is_string($key)&&preg_match('/^color[0-9]{1,4}$/D',$key)&&is_array($row)&&SchemaProjection::color($row['color']??null)) {
                    $out[$key]=['color'=>$row['color'],'label'=>SchemaProjection::label($row['label']??$key)];
                }
            }
        } elseif ($type==='sets') {
            foreach ($value as $key=>$row) {
                if (is_string($key)&&preg_match('/^typography[0-9]{1,4}$/D',$key)&&is_array($row)) {
                    $out[$key]=['label'=>SchemaProjection::label($row['label']??$key)]+$this->typography($row);
                }
            }
        } elseif ($type==='typography') {
            $out=$this->typography($value);
        }
        return $out!==[]?$out:null;
    }

    private function typography(array $row): array {
        $out=[];
        foreach (self::TYPOGRAPHY_KEYS as $key) {
            $v=$row[$key]??null;
            if ($key==='color' && SchemaProjection::color($v)) { $out[$key]=$v; }
            elseif (is_string($v)&&strlen($v)<=160&&preg_match('/^[\p{L}\p{N} .,_\'"-]*$/uD',$v)) { $out[$key]=$v; }
            elseif (is_string($v)&&preg_match('/^var\(--awb-typography[0-9]{1,4}-[a-z-]+\)$/D',$v)) { $out[$key]=$v; }
        }
        return $out;
    }

    private function validate_scalar(string $id,string $type,$v,array $field): bool {
        $details=SchemaProjection::field($id,$field);
        $native=$details['type'];
        if ($type==='color') { return in_array($native,['color','color-alpha','colorpicker','color-alpha-picker'],true); }
        if ($type==='dimension') { return $native==='dimension' && (preg_match('/^-?[0-9]{1,5}(?:\.[0-9]{1,5})?(?:px|%|em|rem|vw|vh|ch)$/D',$v)===1 || $v==='0'); }
        if ($type==='breakpoint'||$type==='number') {
            if (!in_array($native,['slider','range','number','numeric'],true)) { return false; }
            $bounds=$details['constraints']??[];
            if (!isset($bounds['min'],$bounds['max']) || (float)$v<(float)$bounds['min'] || (float)$v>(float)$bounds['max']) { return false; }
            if (isset($bounds['step'])&&(float)$bounds['step']>0) {
                $steps=((float)$v-(float)$bounds['min'])/(float)$bounds['step'];
                if (abs($steps-round($steps))>0.00001) { return false; }
            }
            return true;
        }
        if ($type==='enum'||$type==='bool') {
            foreach ($details['choices']??[] as $choice) {
                if ((string)$v===$choice['value']) { return true; }
            }
            return false;
        }
        return false;
    }
}
