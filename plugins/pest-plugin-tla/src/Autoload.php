<?php

declare(strict_types=1);

namespace TlaPlusPhp\PestPlugin;

/**
 * Autoloader entry point for the Pest TLA+ plugin.
 *
 * Ensures the global DSL helpers are loaded when Pest boots the project.
 */
final class Autoload
{
    public static function register(): void
    {
        require_once __DIR__ . '/Helpers.php';
    }
}
