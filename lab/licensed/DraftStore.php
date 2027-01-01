<?php
declare(strict_types=1);

namespace AvadaMcp\Lab;

require_once __DIR__.'/DraftEngine.php';

/** Licensed editor storage is independent from any draft-creation grant. */
final class DraftStore extends DraftEngine {
    protected static function configuration():array {
        return Runtime::scope();
    }

    protected static function persist(int $id, callable $callback):mixed {
        return Guard::command($id, $callback);
    }

    protected static function authorized(int $id):bool {
        return Runtime::permitted($id)===true;
    }
}
