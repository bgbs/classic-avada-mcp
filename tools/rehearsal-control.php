<?php
/** Separate local CLI. No WordPress bootstrap, network or website writes. */
declare(strict_types=1);
use AvadaMcp\Rehearsal\Approval;
use AvadaMcp\Rehearsal\Refusal;

if (PHP_SAPI !== 'cli' || defined('ABSPATH')) exit(1);
require dirname(__DIR__).'/lab/rehearsal/Approval.php';

try {
    if ($argc !== 4) throw new Refusal('expected_action_directory_document_root');
    $control = new Approval($argv[2], $argv[3]);
    switch ($argv[1]) {
        case 'approve':
            $text = stream_get_contents(STDIN, 4097);
            $request = json_decode((string) $text, true, 10, JSON_THROW_ON_ERROR);
            if (strlen($text) > 4096 || !is_array($request) || count($request) !== 5 ||
                !isset($request['action'],$request['proof'],$request['reviewed_digest'],$request['backup_at'],$request['expires_at'])) {
                throw new Refusal('invalid_approval');
            }
            $control->approve($request['action'], $request['proof'], $request['reviewed_digest'],
                $request['backup_at'], $request['expires_at']);
            break;
        case 'revoke':
            $control->revoke();
            break;
        case 'status':
            break;
        default:
            throw new Refusal('unknown_action');
    }
    echo json_encode(['state'=>$control->available()]), "\n";
} catch (Throwable $e) {
    echo json_encode(['state'=>'unverified','reason'=>$e instanceof Refusal ? $e->getMessage() : 'invalid_input']), "\n";
    exit(1);
}
