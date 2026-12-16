<?php

declare(strict_types=1);

use TlaPlusPhp\Exception\StateMutationException;
use TlaPlusPhp\Exception\TlaException;
use TlaPlusPhp\Exception\UnhashableStateException;

test('core exceptions implement TlaException and carry diagnostic messages', function () {
    $circular = UnhashableStateException::circularReference('Node');
    $unsupported = UnhashableStateException::unsupportedType('Closure');
    $depth = UnhashableStateException::depthLimitExceeded(64);
    $mutation = StateMutationException::forAction('withdraw');

    expect(is_subclass_of(TlaException::class, \Throwable::class))->toBeTrue()
        ->and($circular)->toBeInstanceOf(TlaException::class)
        ->and($circular)->toBeInstanceOf(\RuntimeException::class)
        ->and($circular->getMessage())->toContain('Node')
        ->and($unsupported)->toBeInstanceOf(TlaException::class)
        ->and($unsupported->getMessage())->toContain('Closure')
        ->and($depth)->toBeInstanceOf(TlaException::class)
        ->and($depth->getMessage())->toContain('64')
        ->and($mutation)->toBeInstanceOf(TlaException::class)
        ->and($mutation)->toBeInstanceOf(\LogicException::class)
        ->and($mutation->getMessage())->toContain('withdraw');
});
