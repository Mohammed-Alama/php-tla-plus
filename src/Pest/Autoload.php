<?php

declare(strict_types=1);

use TlaPlusPhp\Pest\PestIntegration;

if (class_exists(\Pest\Expectation::class) && function_exists('expect')) {
    PestIntegration::register();
}
