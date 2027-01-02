<?php
/** CLI-only approval lifecycle. No site bootstrap or usable receipts. */
declare(strict_types=1);

namespace AvadaMcp\Rehearsal {
    // Exercise the exact expiry boundary without sleeps or a system clock change.
    function time(): int {
        return $GLOBALS['approvalTestTime'];
    }
}

namespace {
    use AvadaMcp\Rehearsal\Approval;
    use AvadaMcp\Rehearsal\Refusal;

    if (PHP_SAPI !== 'cli' || defined('ABSPATH')) {
        exit(1);
    }
    require_once dirname(__DIR__,2).'/lab/rehearsal/Approval.php';

    function checkApproval(bool $condition, string $case): void {
        if (!$condition) {
            throw new RuntimeException('Approval check failed for '.$case);
        }
    }
    function denied(string $reason, callable $attempt): void {
        try {
            $attempt();
        } catch (Refusal $e) {
            checkApproval($e->getMessage() === $reason, $reason.' got '.$e->getMessage());
            return;
        }
        throw new RuntimeException('Missing refusal for '.$reason);
    }
    function fixture(string $key): array {
        return [
            'page_id'=>42, 'snapshot'=>hash('sha256','snapshot'.$key),
            'source_hash'=>hash('sha256','before'), 'after_hash'=>hash('sha256','after'),
            'receipt'=>['expires_at'=>$GLOBALS['approvalTestTime']+900, 'signature'=>hash('sha256','fixture'.$key)],
            'operations'=>[['op'=>'replace_text', 'target'=>0, 'text'=>'Test café']],
        ];
    }
    function authorize(Approval $control, array $proof, string $verb = 'apply'): void {
        $now = $GLOBALS['approvalTestTime'];
        $control->approve($verb, $proof, Approval::fingerprint($verb,$proof), $now-60, $now+300);
    }

    $now = $GLOBALS['approvalTestTime'] = 1800000000;
    $mask = umask(0077);
    $base = realpath(sys_get_temp_dir());
    checkApproval($base !== false, 'private temporary parent');
    $root = $base.'/avada-approval-'.bin2hex(random_bytes(16));
    checkApproval(mkdir($root,0700), 'private fixture');
    $web = $root.'/web';
    $dir = $root.'/control';
    $journal = $dir.'/journal';
    $generation = $dir.'/generation';
    $profile = $dir.'/profile.json';
    $identity = ['origin'=>'http://127.0.0.1:18080', 'blog_id'=>1, 'user_id'=>7, 'page_id'=>42];
    $never = static fn()=>throw new RuntimeException('Unauthorized callback entered.');
    try {
        checkApproval(mkdir($web,0700) && mkdir($dir,0700), 'private directories');
        file_put_contents($journal,'');
        file_put_contents($generation,bin2hex(random_bytes(32))."\n");
        file_put_contents($profile,json_encode($identity, JSON_THROW_ON_ERROR));
        $open = static fn()=>new Approval($dir,$web);
        denied('unsafe_directory', static fn()=>new Approval($dir,$root));
        $a = $open();
        $b = $open();
        $a->revoke();
        checkApproval($a->available() === 'closed' && file_get_contents($journal) === '', 'default closed');
        denied('claim_required', static fn()=>$a->assertClaim(42));

        $p = fixture('one');
        $key = Approval::fingerprint('apply',$p);
        $reordered = array_reverse($p,true);
        $reordered['receipt'] = array_reverse($p['receipt'],true);
        $reordered['operations'][0] = array_reverse($p['operations'][0],true);
        checkApproval(Approval::fingerprint('apply',$reordered) === $key, 'object order');
        $inverse = $p;
        unset($inverse['operations']);
        $inverse['revision_id'] = 101;
        $inverse['source_hash'] = $p['after_hash'];
        $inverse['after_hash'] = $p['source_hash'];
        $mismatch = $p;
        $mismatch['operations'][0]['text'] = 'Different text';
        denied('invalid_proof', static fn()=>Approval::fingerprint('revert',$p));
        denied('unsupported_operation', static fn()=>Approval::operation([$p['operations'][0],$p['operations'][0]]));
        denied('unsupported_operation', static fn()=>Approval::operation([
            ['text'=>str_repeat('é',129)] + $p['operations'][0]
        ]));
        denied('no_current_approval', static fn()=>$a->once('apply',$p,$never));
        denied('approval_mismatch', static fn()=>$a->approve('apply',$mismatch,$key,$now,$now+60));
        denied('approval_mismatch', static fn()=>authorize($a,['page_id'=>43]+$p));
        foreach ([$now+1, $now-86400, $now-86400+299] as $backup) {
            denied('backup_required', static fn()=>$a->approve('apply',$p,$key,$backup,$now+300));
        }
        foreach ([$now, $now+301] as $deadline) {
            denied('invalid_deadline', static fn()=>$a->approve('apply',$p,$key,$now,$deadline));
        }
        foreach ([$now+299,$now+901] as $expiry) {
            $bad = $p;
            $bad['receipt']['expires_at'] = $expiry;
            denied('invalid_deadline', static fn()=>authorize($a,$bad));
        }
        checkApproval(file_get_contents($journal) === '', 'no side effects on invalid approval');
        $a->approve('apply',$p,$key,$now-86400+300,$now+300);
        $prefix = file_get_contents($journal);
        checkApproval($b->available() === 'apply' && !str_contains($prefix,$p['receipt']['signature'])
            && !str_contains($prefix,'Test caf'), 'private, current approval');
        denied('approval_exists_or_spent', static fn()=>authorize($b,$mismatch));
        denied('approval_mismatch', static fn()=>$b->once('revert',$inverse,$never));
        denied('approval_mismatch', static fn()=>$b->once('apply',$mismatch,$never));
        checkApproval($prefix === file_get_contents($journal), 'different proof cannot consume consent');

        // Interrupt the callback after durable claim. The next worker must not
        // infer success or restore permission, even if the journal is rewound.
        $lost = new RuntimeException('Simulated transport loss');
        try {
            $a->once('apply',$reordered,static function () use ($a,$b,$never,$p,$lost) {
                $a->assertClaim(42);
                denied('claim_required', static fn()=>$a->assertClaim(43));
                denied('claim_required', static fn()=>$b->assertClaim(42));
                denied('approval_busy', static fn()=>$a->available());
                denied('approval_busy', static fn()=>$b->revoke());
                denied('approval_busy', static fn()=>$b->once('apply',$p,$never));
                throw $lost;
            });
            throw new RuntimeException('Expected interruption');
        } catch (RuntimeException $error) {
            checkApproval($error === $lost,'interrupted callback');
        }
        unset($a,$b);
        $a = $open();
        checkApproval($a->available() === 'closed', 'closed on restart');
        denied('no_current_approval', static fn()=>$a->once('apply',$p,$never));
        denied('no_current_approval', static fn()=>$a->once('revert',$inverse,$never));
        denied('approval_exists_or_spent', static fn()=>authorize($a,$p));
        $claimed = file_get_contents($journal);
        $marker = $dir.'/used-'.$key;
        checkApproval(is_file($marker),'claim marker');
        file_put_contents($journal,$prefix);
        denied('approval_spent_or_unavailable', static fn()=>$open()->once('apply',$p,$never));
        file_put_contents($marker,'');
        denied('approval_spent_or_unavailable', static fn()=>$open()->available());
        file_put_contents($marker,'claimed');
        file_put_contents($journal,$claimed);

        authorize($a,$inverse,'revert');
        $result = $a->once('revert',$inverse,static fn()=>['status'=>'rolled_back']);
        checkApproval($result === ['status'=>'rolled_back'] && $a->available() === 'closed', 'rollback consumes approval');
        denied('claim_required', static fn()=>$a->assertClaim(42));
        denied('approval_exists_or_spent', static fn()=>authorize($a,$inverse,'revert'));

        $p = fixture('revoked');
        authorize($a,$p);
        $open()->revoke();
        checkApproval($a->available() === 'closed', 'cross-worker close');
        denied('no_current_approval', static fn()=>$a->once('apply',$p,$never));
        denied('approval_exists_or_spent', static fn()=>authorize($a,$p));

        $p = fixture('rotated');
        authorize($a,$p);
        file_put_contents($profile,json_encode(['user_id'=>8]+$identity, JSON_THROW_ON_ERROR));
        denied('profile_changed', static fn()=>$a->scope());
        denied('scope_changed', static fn()=>$open()->once('apply',$p,$never));
        file_put_contents($profile,json_encode($identity, JSON_THROW_ON_ERROR));
        $file = fopen($generation,'rb');
        checkApproval(flock($file,LOCK_EX|LOCK_NB),'generation fixture');
        denied('generation_busy', static fn()=>$open()->available());
        fclose($file);
        file_put_contents($generation,"invalid\n");
        denied('generation_unavailable', static fn()=>$a->available());
        file_put_contents($generation,bin2hex(random_bytes(32))."\n");
        denied('scope_changed', static fn()=>$a->once('apply',$p,$never));
        $a->revoke();

        $p = fixture('expired');
        authorize($a,$p);
        $GLOBALS['approvalTestTime'] = $now-1;
        denied('no_current_approval', static fn()=>$a->available());
        $GLOBALS['approvalTestTime'] = $now+299;
        checkApproval($a->available() === 'apply','last valid second');
        $GLOBALS['approvalTestTime']++;
        denied('no_current_approval', static fn()=>$a->once('apply',$p,$never));
        $a->revoke();

        $p = fixture('wait');
        authorize($a,$p);
        denied('no_current_approval', static fn()=>$a->once('apply',$p,static function () use ($a) {
            $GLOBALS['approvalTestTime'] += 300;
            $a->assertClaim(42);
            throw new RuntimeException('Claim survived the lock wait');
        }));
        checkApproval($open()->available() === 'closed', 'expired in-flight claim is spent');

        foreach (['journal','marker'] as $target) {
            $p = fixture('changed-'.$target);
            authorize($a,$p);
            $path = $target === 'journal' ? $journal : $dir.'/used-'.Approval::fingerprint('apply',$p);
            denied('claim_changed', static function () use ($a,$p,$path) {
                $a->once('apply',$p,static function () use ($a,$path) {
                    $bytes = file_get_contents($path);
                    file_put_contents($path, 'corrupt');
                    try {
                        $a->assertClaim(42);
                    } finally {
                        file_put_contents($path, $bytes);
                    }
                    throw new RuntimeException('Damaged claim survived');
                });
            });
            checkApproval($a->available() === 'closed', 'damaged claim stays spent');
        }

        foreach ([substr($prefix,0,-1), $prefix."\n", $prefix.$prefix, "garbled\n", str_repeat('x',65536)."\n"] as $broken) {
            file_put_contents($journal,$broken);
            denied('damaged_journal', static fn()=>$open()->available());
            denied('damaged_journal', static fn()=>$open()->revoke());
            checkApproval(file_get_contents($journal) === $broken, 'no journal repair');
        }
        echo "Single-attempt approval lifecycle passed.\n";
    } finally {
        foreach (glob($dir.'/*') as $entry) {
            unlink($entry);
        }
        rmdir($dir);
        rmdir($web);
        rmdir($root);
        umask($mask);
    }
}
