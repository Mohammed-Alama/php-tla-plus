<?php

declare(strict_types=1);

use TlaPlusPhp\Engine\CheckOptions;
use TlaPlusPhp\Engine\CheckResult;
use TlaPlusPhp\Engine\CheckStatus;
use TlaPlusPhp\Engine\SearchStrategy;
use TlaPlusPhp\Engine\WitnessResult;
use TlaPlusPhp\Exception\ActionPropertyViolationException;
use TlaPlusPhp\Exception\DeadlockException;
use TlaPlusPhp\Exception\InvariantViolationException;
use TlaPlusPhp\Exception\TlaException;
use TlaPlusPhp\Exception\VerificationFailedException;
use TlaPlusPhp\Trace\Counterexample;
use TlaPlusPhp\Trace\Step;
use TlaPlusPhp\Trace\Trace;
use TlaPlusPhp\Trace\ViolationKind;

test('CheckOptions validates bounds and creates immutable overrides', function () {
    $opts = (new CheckOptions())
        ->withMaxDepth(50)
        ->withMaxStates(500)
        ->withSeed(99)
        ->withRuns(25)
        ->withDetectMutation(false);

    expect($opts->maxDepth)->toBe(50)
        ->and($opts->maxStates)->toBe(500)
        ->and($opts->seed)->toBe(99)
        ->and($opts->runs)->toBe(25)
        ->and($opts->detectMutation)->toBeFalse()
        ->and(SearchStrategy::cases())->toHaveCount(3)
        ->and(fn() => new CheckOptions(maxDepth: -1))->toThrow(\InvalidArgumentException::class)
        ->and(fn() => new CheckOptions(maxStates: 0))->toThrow(\InvalidArgumentException::class)
        ->and(fn() => new CheckOptions(runs: 0))->toThrow(\InvalidArgumentException::class);
});

test('CheckResult and WitnessResult report statuses and action coverage', function () {
    $verified = new CheckResult(CheckStatus::Verified, null, 12, 20, 4, ['inc' => 15, 'dec' => 0]);
    $bounded = new CheckResult(CheckStatus::Bounded, null, 100, 150, 10, ['inc' => 150], seed: 11);

    expect($verified->passed())->toBeTrue()
        ->and($verified->isExhaustive())->toBeTrue()
        ->and($verified->isViolated())->toBeFalse()
        ->and($verified->unfiredActions())->toBe(['dec'])
        ->and($verified->distinctStates())->toBe(12)
        ->and($verified->transitionsEvaluated())->toBe(20)
        ->and($verified->maxDepthReached())->toBe(4)
        ->and($verified->actionCoverage())->toBe(['inc' => 15, 'dec' => 0])
        ->and($bounded->passed())->toBeTrue()
        ->and($bounded->isExhaustive())->toBeFalse()
        ->and($bounded->seed())->toBe(11);

    $witness = new WitnessResult(true, CheckStatus::Verified, new Trace(['x' => 0]), 4, 2);
    expect($witness->found())->toBeTrue()
        ->and($witness->status())->toBe(CheckStatus::Verified)
        ->and($witness->trace()?->initialState())->toBe(['x' => 0])
        ->and($witness->distinctStates())->toBe(4)
        ->and($witness->maxDepthReached())->toBe(2);
});

test('Verification exceptions carry CheckResult, Counterexample, and formatted trace message', function () {
    $trace = new Trace(['x' => 0], [new Step('inc', [], ['x' => 0], ['x' => 1])]);

    $invCe = new Counterexample(ViolationKind::InvariantViolation, $trace, ['positive']);
    $invResult = new CheckResult(CheckStatus::Violated, $invCe, 2, 1, 1, ['inc' => 1]);
    $invEx = new InvariantViolationException($invResult);

    expect($invEx)->toBeInstanceOf(VerificationFailedException::class)
        ->and($invEx)->toBeInstanceOf(TlaException::class)
        ->and($invEx->getFailingInvariants())->toBe(['positive'])
        ->and($invEx->result())->toBe($invResult)
        ->and($invEx->counterexample())->toBe($invCe)
        ->and($invEx->getMessage())->toContain('TLA+ COUNTEREXAMPLE')
        ->and($invEx->getMessage())->toContain('positive');

    $propCe = new Counterexample(ViolationKind::ActionPropertyViolation, $trace, ['monotonic']);
    $propEx = new ActionPropertyViolationException(new CheckResult(CheckStatus::Violated, $propCe, 2, 1, 1, []));
    expect($propEx->getFailingProperties())->toBe(['monotonic']);

    $deadlockCe = new Counterexample(ViolationKind::Deadlock, $trace);
    $deadlockEx = new DeadlockException(new CheckResult(CheckStatus::Violated, $deadlockCe, 2, 1, 1, []));
    expect($deadlockEx->getMessage())->toContain('Deadlock');

    $cause = new \RuntimeException('root cause');
    $errCe = new Counterexample(ViolationKind::ExecutionError, $trace, [], $cause);
    $errEx = new VerificationFailedException(new CheckResult(CheckStatus::Violated, $errCe, 1, 1, 1, []));
    expect($errEx->getPrevious())->toBe($cause)
        ->and($errCe->exception())->toBe($cause)
        ->and($invCe->exception())->toBeNull();

    $boundedEx = new VerificationFailedException(new CheckResult(CheckStatus::Bounded, null, 5, 5, 5, []));
    expect($boundedEx->getMessage())->toContain('bounded');
});
