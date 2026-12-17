<?php
declare(strict_types=1);
namespace AvadaMcp\Foundation;

/**
 * Inspect already-registered schemas. Never trigger builder lifecycle hooks
 * artificially or return raw option stores, callback objects or saved values.
 */
final class RegistryInspector {
    private const MAX_PAGE_SIZE = 100;

    public function list_elements(array $input = []): array {
        $registry = $this->element_registry();
        $rows = [];
        foreach ($registry as $name => $definition) {
            if (!$this->identifier($name) || !is_array($definition)) {
                continue;
            }
            $rows[] = [
                'id' => $name,
                'label' => $this->label($definition['name'] ?? $name),
                'param_count' => count($this->parameters($definition)),
            ];
        }
        return $this->page($rows, $input, !empty($registry));
    }

    public function element_schema(string $id) {
        $registry = $this->element_registry();
        if (!$this->identifier($id) || !isset($registry[$id]) || !is_array($registry[$id])) {
            return new \WP_Error('avada_mcp_element_unavailable', 'Element not found in the current runtime registry.');
        }

        $definition = $registry[$id];
        $fields = $this->parameters($definition);
        return [
            'id' => $id,
            'label' => $this->label($definition['name'] ?? $id),
            'fields' => array_values($fields),
            'metadata_only' => true,
            'schema_coverage' => 'partial_native_projection',
            'accepts_children_hint' => in_array($id, ['fusion_builder_container','fusion_builder_row','fusion_builder_column','fusion_builder_row_inner','fusion_builder_column_inner'], true) || (($definition['multi'] ?? '') === 'multi_element_parent'),
        ];
    }

    public function list_global_options(array $input = []): array {
        if (strtolower(get_template()) !== 'avada' || !is_callable(['Avada_Options', 'get_option_fields'])) {
            return $this->page([], $input, false);
        }

        $fields = \Avada_Options::get_option_fields();
        $rows = [];
        if (is_array($fields)) {
            foreach ($fields as $id => $field) {
                if (!is_array($field)) {
                    continue;
                }
                $id = $field['id'] ?? $id;
                $row = $this->field($id, $field, isset($field['label']) ? 'label' : 'title');
                if ($row !== null) {
                    $rows[] = $row + ['details' => SchemaProjection::field($id, $field)];
                }
            }
        }

        return $this->page($rows, $input, is_array($fields) && !empty($fields));
    }

    private function element_registry(): array {
        // The theme/plugin must initialize its own registry in this context.
        // Do not forge admin globals or call vendor initialization hooks.
        if (strtolower(get_template()) !== 'avada' || !function_exists('fusion_builder_map')) {
            return [];
        }
        $registry = $GLOBALS['all_fusion_builder_elements'] ?? [];
        return is_array($registry) ? $registry : [];
    }

    private function parameters(array $definition): array {
        $fields = [];
        $params = $definition['params'] ?? [];
        if (!is_array($params)) {
            return [];
        }
        foreach ($params as $param) {
            if (!is_array($param)) {
                continue;
            }
            $row = $this->field($param['param_name'] ?? '', $param, 'heading');
            if ($row !== null) {
                $fields[$row['id']] = $row + ['details' => SchemaProjection::field($row['id'], $param)];
            }
        }
        return $fields;
    }

    private function field($id, array $field, string $label_key): ?array {
        if (!$this->identifier($id) || $this->sensitive($id)) {
            return null;
        }
        return [
            'id' => $id,
            'label' => $this->label($field[$label_key] ?? $id),
            'type' => $this->identifier($field['type'] ?? null) ? $field['type'] : 'unknown',
            'has_default' => array_key_exists('default', $field),
            'has_choices' => isset($field['value']) || isset($field['choices']) || isset($field['options']),
            'has_dependencies' => isset($field['dependency']) || isset($field['required']) || isset($field['dependencies']),
        ];
    }

    private function identifier($value): bool {
        return is_string($value) && preg_match('/^[a-zA-Z0-9_-]{1,160}$/D', $value) === 1;
    }

    private function sensitive(string $id): bool {
        return SchemaProjection::sensitive($id);
    }

    private function label($value): string {
        if (!is_string($value)) {
            return '';
        }
        $plain = trim(wp_strip_all_tags($value));
        // Limit output without producing malformed UTF-8.
        return function_exists('mb_substr') ? mb_substr($plain, 0, 160) : (strlen($plain) <= 160 ? $plain : '');
    }

    private function page(array $rows, array $input, bool $ready): array {
        $search = is_string($input['search'] ?? null) ? trim($input['search']) : '';
        $limit = max(1, min(self::MAX_PAGE_SIZE, (int) ($input['limit'] ?? 50)));
        $offset = max(0, (int) ($input['offset'] ?? 0));
        if ($search !== '') {
            $rows = array_values(array_filter($rows, static function (array $row) use ($search): bool {
                return stripos($row['id'] . ' ' . $row['label'], $search) !== false;
            }));
        }
        usort($rows, static fn(array $a, array $b): int => strcmp($a['id'], $b['id']));
        $total = count($rows);
        $items = array_slice($rows, $offset, $limit);
        return [
            'registry_ready' => $ready,
            'metadata_only' => true,
            'total' => $total,
            'offset' => $offset,
            'limit' => $limit,
            'next_offset' => $offset < $total && count($items) < $total - $offset ? $offset + count($items) : null,
            'items' => $items,
        ];
    }
}
