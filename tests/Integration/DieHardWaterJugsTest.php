<?php

declare(strict_types=1);

use TlaPlusPhp\Engine\CheckStatus;
use TlaPlusPhp\Engine\ModelChecker;
use TlaPlusPhp\Specification\Specification;

test('Die Hard 3L and 5L water jugs reaches 4L in the 5L jug in exactly 6 steps', function () {
    $spec = Specification::define()
        ->init(['small' => 0, 'big' => 0])
        ->action('fillSmall', fn(array $s): array => ['small' => 3, 'big' => $s['big']])
        ->action('fillBig', fn(array $s): array => ['small' => $s['small'], 'big' => 5])
        ->action('emptySmall', fn(array $s): array => ['small' => 0, 'big' => $s['big']])
        ->action('emptyBig', fn(array $s): array => ['small' => $s['small'], 'big' => 0])
        ->action('smallToBig', function (array $s): array {
            $space = 5 - $s['big'];
            $poured = min($s['small'], $space);

            return ['small' => $s['small'] - $poured, 'big' => $s['big'] + $poured];
        })
        ->action('bigToSmall', function (array $s): array {
            $space = 3 - $s['small'];
            $poured = min($s['big'], $space);

            return ['small' => $s['small'] + $poured, 'big' => $s['big'] - $poured];
        })
        ->invariant('jug-bounds', fn(array $s): bool => $s['small'] >= 0 && $s['small'] <= 3 && $s['big'] >= 0 && $s['big'] <= 5);

    expect($spec)->toVerify(exhaustive: true)
        ->and($spec)->toReach(fn(array $s): bool => $s['big'] === 4);

    $witness = ModelChecker::bfs($spec)->findWitness(fn(array $s): bool => $s['big'] === 4);

    $trace = $witness->trace();
    expect($witness->found())->toBeTrue()
        ->and($witness->status())->toBe(CheckStatus::Verified)
        ->and($trace)->not->toBeNull()
        ->and($trace?->stepCount())->toBe(6)
        ->and($trace?->finalState()['big'])->toBe(4);

    if ($trace !== null) {
        $replayed = ModelChecker::bfs($spec)->replay($trace);
        expect($replayed->status())->toBe(CheckStatus::Verified);
    }
});
