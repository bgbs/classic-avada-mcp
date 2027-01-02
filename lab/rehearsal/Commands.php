<?php
declare(strict_types=1);
namespace AvadaMcp\Rehearsal;

/** One private preview tool plus, at most, the one operation approved out of band. */
final class Commands {
    private const SERVER = 'classic-avada-rehearsal';

    public static function boot(): void {
        $verbs = ['preview'];
        try {
            $approved = RehearsalStore::control()->available();
            if (in_array($approved, ['apply','revert'],true)) $verbs[] = $approved;
        } catch (\Throwable $e) {
            // Busy, corrupt, missing and expired approvals all hide the write tools.
        }
        $names = array_map(static fn($verb) => self::SERVER.'/'.$verb, $verbs);
        add_action('wp_abilities_api_init', static function () use ($verbs, $names) {
            foreach ($verbs as $n=>$verb) {
                $read = $verb === 'preview';
                wp_register_ability($names[$n], [
                    'label'=>'Local rehearsal '.ucfirst($verb),
                    'description'=>$read ? 'Preview one plain text replacement on the selected local draft.' :
                        'Use only the separately approved proof. Inspect storage after submission. Never retry automatically.',
                    'category'=>'classic-avada','input_schema'=>self::schema($verb),
                    'output_schema'=>['type'=>'object','additionalProperties'=>true],
                    'permission_callback'=>[RehearsalStore::class,'allowed'],
                    'execute_callback'=>static fn($input)=>self::dispatch($verb,$input),
                    'meta'=>['public'=>false,'show_in_rest'=>false,
                        'annotations'=>['readonly'=>$read,'destructive'=>!$read,'idempotent'=>$read],
                        'mcp'=>['type'=>'tool','public'=>false]],
                ]);
            }
        }, 20);
        add_action('mcp_adapter_init', static function ($adapter) use ($names) {
            if (!defined('AVADA_MCP_VERSION') || !function_exists('wp_register_ability')) return;
            $adapter->create_server(self::SERVER,'mcp',self::SERVER,'Classic Avada isolated rehearsal',
                'Disposable loopback site only.',AVADA_MCP_VERSION,
                [\WP\MCP\Transport\HttpTransport::class],
                \WP\MCP\Infrastructure\ErrorHandling\ErrorLogMcpErrorHandler::class,
                null,$names,[],[],[RehearsalStore::class,'allowed']);
        }, 20);
    }

    private static function dispatch(string $verb, mixed $input): array {
        if (!is_array($input) || !RehearsalStore::allowed()) {
            return ['status'=>'refused','reason'=>'scope_closed','retry_automatically'=>false];
        }
        try {
            $result = match ($verb) {
                'preview'=>RehearsalStore::preview_edits($input['page_id'],$input['source_hash'],$input['operations']),
                'apply'=>RehearsalStore::apply_edits($input['proof'],$input['confirm_apply'] ?? null),
                'revert'=>RehearsalStore::revert_edits($input['proof'],$input['confirm_revert'] ?? null),
            };
        } catch (\Throwable $e) {
            $code = $e instanceof Refusal || $e instanceof \AvadaMcp\Lab\DraftStorageError ?
                $e->getMessage() : 'unverified_operation';
            $result = ['status'=>$verb === 'preview' ? 'refused' : 'needs_review','reason'=>$code];
        }
        return $result + ['retry_automatically'=>false];
    }

    private static function schema(string $verb): array {
        $object = static fn($properties)=>['type'=>'object','properties'=>$properties,
            'required'=>array_keys($properties),'additionalProperties'=>false];
        $hash = ['type'=>'string','pattern'=>'^[a-f0-9]{64}$','maxLength'=>64];
        $id = ['type'=>'integer','minimum'=>1];
        $base = ['page_id'=>$id,'source_hash'=>$hash];
        $operations = ['type'=>'array','minItems'=>1,'maxItems'=>1,'items'=>$object([
            'op'=>['type'=>'string','enum'=>['replace_text']],
            'target'=>['type'=>'integer','minimum'=>0,'maximum'=>131071],
            'text'=>['type'=>'string','minLength'=>1,'maxLength'=>256],
        ])];
        if ($verb === 'preview') return $object($base + ['operations'=>$operations]);
        $proof = $base + ['snapshot'=>$hash,'after_hash'=>$hash,'receipt'=>$object(['expires_at'=>$id,'signature'=>$hash])];
        $proof += $verb === 'apply' ? ['operations'=>$operations] : ['revision_id'=>$id];
        return $object(['proof'=>$object($proof),'confirm_'.$verb=>['type'=>'boolean','enum'=>[true]]]);
    }
}
