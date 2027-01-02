<?php
declare(strict_types=1);

namespace AvadaMcp\Rehearsal;

use RuntimeException;

/** Literal codes only. Never include proof, user data or local paths in a response. */
final class Refusal extends RuntimeException {}

/**
 * Local exercise of a single-use approval outside WordPress and its backups.
 * Only the operator CLI may authorize or revoke. HTTP can consume an exact
 * approval once. A consumed approval says nothing about the database outcome.
 */
final class Approval {
    private const WINDOW = 300;
    private const MAX_AGE = 86400;
    private const MAX_BYTES = 65536;
    private array $profile;
    private array $claim = [];
    private $handle = null;
    private string $journalHash = '';

    public function __construct(private string $dir, string $webRoot) {
        clearstatcache(true);
        $root = realpath($webRoot);
        $st = @lstat($dir);
        self::check($root && $dir !== '' && realpath($dir) === $dir && $st &&
            !str_starts_with($dir.'/', rtrim($root,'/').'/') &&
            ($st['mode'] & 0177777) === 0040700 && function_exists('posix_geteuid') &&
            $st['uid'] === posix_geteuid(), 'unsafe_directory');
        $this->profile = $this->readProfile();
    }

    private static function check(bool $ok, string $code): void {
        if (!$ok) {
            throw new Refusal($code);
        }
    }

    private static function digest(mixed $text): bool {
        return is_string($text) && preg_match('/^[a-f0-9]{64}$/D', $text) === 1;
    }

    private static function encode(array $record): string {
        return json_encode($record, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    private static function exact(array $record, array $keys): bool {
        return count($record) === count($keys) && !array_diff($keys, array_keys($record));
    }

    /** Stable across JSON object key order, without changing array order. */
    public static function fingerprint(string $verb, array $proof): string {
        self::check(in_array($verb, ['apply','revert'], true), 'invalid_action');
        $extra = $verb === 'apply' ? 'operations' : 'revision_id';
        self::check(self::exact($proof, ['page_id','snapshot','source_hash','after_hash','receipt',$extra]) &&
            is_int($proof['page_id']) && $proof['page_id'] > 0 &&
            self::digest($proof['snapshot']) && self::digest($proof['source_hash']) &&
            self::digest($proof['after_hash']) && $proof['source_hash'] !== $proof['after_hash'] &&
            is_array($proof['receipt']) && self::exact($proof['receipt'], ['expires_at','signature']) &&
            is_int($proof['receipt']['expires_at']) && self::digest($proof['receipt']['signature']), 'invalid_proof');
        if ($verb === 'apply') {
            self::operation($proof['operations']);
            ksort($proof['operations'][0], SORT_STRING);
        } else {
            self::check(is_int($proof['revision_id']) && $proof['revision_id'] > 0, 'invalid_revision');
        }
        ksort($proof['receipt'], SORT_STRING);
        ksort($proof, SORT_STRING);
        return hash('sha256', self::encode(['rehearsal-v1', $verb, $proof]));
    }

    public static function operation(mixed $ops): void {
        $op = is_array($ops) ? ($ops[0] ?? null) : null;
        self::check(is_array($op) && count($ops) === 1 && self::exact($op, ['op','target','text']) &&
            $op['op'] === 'replace_text' && is_int($op['target']) && $op['target'] >= 0 && $op['target'] < 131072 &&
            is_string($op['text']) && strlen($op['text']) <= 256 && trim($op['text']) !== '' &&
            preg_match('/^[\pL\pM\pN .,!?\-]+$/uD', $op['text']) === 1, 'unsupported_operation');
    }

    private function verifyFile($file, string $path): void {
        clearstatcache(true, $path);
        $st = @lstat($path);
        $fd = fstat($file);
        self::check($st && $fd && realpath($path) === $path && $st['dev'] === $fd['dev'] &&
            $st['ino'] === $fd['ino'] && $fd['uid'] === posix_geteuid() &&
            ($fd['mode'] & 0177777) === 0100600 && $fd['nlink'] === 1, 'unsafe_control_file');
    }

    private function open(string $name, string $mode = 'rb') {
        $path = $this->dir.'/'.$name;
        clearstatcache(true, $path);
        self::check(is_file($path) && realpath($path) === $path, 'missing_control_file');
        $file = @fopen($path, $mode);
        self::check(is_resource($file), 'control_open_failed');
        $this->verifyFile($file, $path);
        return $file;
    }

    private function readProfile(): array {
        $file = $this->open('profile.json');
        $text = stream_get_contents($file, 2049);
        fclose($file);
        $p = json_decode((string) $text, true, 4);
        self::check(strlen((string) $text) <= 2048 && is_array($p) &&
            self::exact($p, ['origin','blog_id','user_id','page_id']) &&
            is_string($p['origin']) && preg_match('~^http://127\\.0\\.0\\.1:([1-9][0-9]{3,4})$~D', $p['origin'], $m) &&
            (int) $m[1] >= 1024 && (int) $m[1] <= 65535, 'invalid_profile');
        foreach (['blog_id','user_id','page_id'] as $key) {
            self::check(is_int($p[$key]) && $p[$key] > 0, 'invalid_profile');
        }
        ksort($p, SORT_STRING);
        return $p;
    }

    public function scope(): array {
        $p = $this->profile;
        self::check($this->readProfile() === $p, 'profile_changed');
        return ['home'=>$p['origin'], 'siteurl'=>$p['origin'], 'blog_id'=>$p['blog_id'],
            'user_id'=>$p['user_id'], 'page_ids'=>[$p['page_id']], 'generation_file'=>$this->dir.'/generation'];
    }

    private function binding(): string {
        $generation = $this->open('generation');
        self::check(flock($generation, LOCK_SH | LOCK_NB), 'generation_busy');
        $value = stream_get_contents($generation, 66);
        fclose($generation);
        self::check(is_string($value) && preg_match('/^[a-f0-9]{64}\n$/D', $value) === 1, 'generation_unavailable');
        return hash('sha256', self::encode([$this->scope(), $value]));
    }

    /** Lock the same pre-provisioned inode through commit and independent reread. */
    private function locked(callable $callback): mixed {
        self::check($this->handle === null, 'approval_busy');
        $file = $this->open('journal', 'r+b');
        self::check(flock($file, LOCK_EX | LOCK_NB), 'approval_busy');
        $this->handle = $file;
        try {
            $this->verifyFile($file, $this->dir.'/journal');
            $bytes = stream_get_contents($file, self::MAX_BYTES + 1);
            self::check(is_string($bytes) && strlen($bytes) <= self::MAX_BYTES &&
                ($bytes === '' || (str_ends_with($bytes, "\n") && !str_ends_with($bytes, "\n\n"))), 'damaged_journal');
            $pending = [];
            $seen = [];
            foreach (explode("\n", rtrim($bytes, "\n")) as $line) {
                if ($bytes === '') break;
                $row = json_decode($line, true, 4);
                self::check(is_array($row) && self::encode($row) === $line && self::digest($row['key'] ?? null),
                    'damaged_journal');
                $key = $row['key'];
                if (($row['event'] ?? '') === 'approved') {
                    self::check(!$pending && !isset($seen[$key]) && self::exact($row,
                        ['event','key','verb','binding','issued','expires','backup']) &&
                        self::digest($row['binding']) && in_array($row['verb'], ['apply','revert'], true) &&
                        is_int($row['issued']) && is_int($row['expires']) && is_int($row['backup']) &&
                        $row['expires'] <= $row['issued'] + self::WINDOW && $row['expires'] > $row['issued'] &&
                        $row['backup'] <= $row['issued'] && $row['expires'] <= $row['backup'] + self::MAX_AGE,
                        'damaged_journal');
                    $pending = $row;
                    $seen[$key] = true;
                } else {
                    self::check(self::exact($row, ['event','key']) && in_array($row['event'], ['claimed','revoked'], true)
                        && $key === ($pending['key'] ?? null), 'damaged_journal');
                    $pending = [];
                }
            }
            return $callback($pending, $seen);
        } finally {
            $this->handle = null;
            $this->claim = [];
            $this->journalHash = '';
            flock($file, LOCK_UN);
            fclose($file);
        }
    }

    private function append(array $row): void {
        $file = $this->handle;
        $line = self::encode($row)."\n";
        $this->verifyFile($file, $this->dir.'/journal');
        $reserve = $row['event'] === 'approved' ? 256 : 0;
        self::check(fseek($file, 0, SEEK_END) === 0 && ftell($file) + strlen($line) + $reserve <= self::MAX_BYTES,
            'journal_full');
        self::check(fwrite($file, $line) === strlen($line) && fflush($file) && fsync($file), 'journal_sync_failed');
    }

    /** Independent tombstone also blocks replay of an older, well-formed journal prefix. */
    private function mark(array $row, string $event): void {
        $path = $this->dir.'/used-'.$row['key'];
        $mask = umask(0077);
        try {
            $fp = @fopen($path, 'xb');
        } finally {
            umask($mask);
        }
        self::check(is_resource($fp), 'approval_spent_or_unavailable');
        $this->verifyFile($fp, $path);
        self::check(fwrite($fp, $event) === strlen($event) && fflush($fp) && fsync($fp), 'marker_sync_failed');
        fclose($fp);
        $this->append(['event'=>$event, 'key'=>$row['key']]);
    }

    private function fresh(array $row): void {
        $now = time();
        self::check($row && $now >= $row['issued'] && $now < $row['expires'], 'no_current_approval');
        self::check(hash_equals($row['binding'], $this->binding()), 'scope_changed');
    }

    private function unspent(string $key): void {
        $path = $this->dir.'/used-'.$key;
        clearstatcache(true, $path);
        self::check(@lstat($path) === false, 'approval_spent_or_unavailable');
    }

    /** CLI receives the digest of the reviewed proposal separately from the proof. */
    public function approve(string $verb, array $proof, string $reviewed, int $backup, int $expires): void {
        self::check(PHP_SAPI === 'cli', 'operator_only');
        $key = self::fingerprint($verb, $proof);
        self::check(hash_equals($key, $reviewed) && $proof['page_id'] === $this->profile['page_id'], 'approval_mismatch');
        $this->locked(function ($pending, $seen) use ($key, $verb, $proof, $backup, $expires) {
            self::check(!$pending && !isset($seen[$key]), 'approval_exists_or_spent');
            $this->unspent($key);
            $now = time();
            self::check($backup > 0 && $backup <= $now && $expires <= $backup + self::MAX_AGE, 'backup_required');
            self::check($now < $expires && $expires <= $now + self::WINDOW &&
                $expires <= $proof['receipt']['expires_at'] && $proof['receipt']['expires_at'] <= $now + 900,
                'invalid_deadline');
            $this->append(['event'=>'approved','key'=>$key,'verb'=>$verb,'binding'=>$this->binding(),
                'issued'=>$now,'expires'=>$expires,'backup'=>$backup]);
        });
    }

    public function revoke(): void {
        self::check(PHP_SAPI === 'cli', 'operator_only');
        $this->locked(function ($pending) {
            if ($pending) $this->mark($pending, 'revoked');
        });
    }

    public function available(): string {
        return $this->locked(function ($pending) {
            if (!$pending) return 'closed';
            $this->fresh($pending);
            $this->unspent($pending['key']);
            return $pending['verb'];
        });
    }

    public function assertClaim(int $id): void {
        self::check($this->handle !== null && $id === $this->profile['page_id'], 'claim_required');
        $this->verifyFile($this->handle, $this->dir.'/journal');
        $this->fresh($this->claim);
        $fp = $this->open('used-'.$this->claim['key']);
        $marker = stream_get_contents($fp, 16);
        fclose($fp);
        self::check($marker === 'claimed' && hash_equals($this->journalHash, $this->journalHash()), 'claim_changed');
    }

    private function journalHash(): string {
        self::check(rewind($this->handle), 'journal_unreadable');
        $text = stream_get_contents($this->handle, self::MAX_BYTES + 1);
        self::check(is_string($text) && strlen($text) <= self::MAX_BYTES, 'journal_unreadable');
        return hash('sha256', $text);
    }

    public function once(string $verb, array $proof, callable $callback): array {
        $key = self::fingerprint($verb, $proof);
        return $this->locked(function ($pending) use ($verb, $key, $proof, $callback) {
            $this->fresh($pending);
            self::check($pending['verb'] === $verb && $proof['page_id'] === $this->profile['page_id'] &&
                hash_equals($pending['key'], $key), 'approval_mismatch');
            $this->mark($pending, 'claimed');
            $this->claim = $pending;
            $this->journalHash = $this->journalHash();
            $this->assertClaim($proof['page_id']);
            return $callback();
        });
    }
}
