<?php
declare(strict_types=1);
namespace AvadaMcp;

use AvadaMcp\Foundation\AbilityRegistrar;

final class Plugin {
    private static ?Plugin $instance = null;
    private bool $booted = false;

    public static function instance(): Plugin {
        return self::$instance ??= new self();
    }

    private function __construct() {}

    public function boot(): void {
        if ($this->booted) {
            return;
        }
        $this->booted = true;
        (new AbilityRegistrar())->register_hooks();

        // The upstream REST controller, bearer token and all legacy write tools
        // are intentionally not registered during this development preview.
    }
}
