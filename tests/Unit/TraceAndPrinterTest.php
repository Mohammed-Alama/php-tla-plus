<?php

declare(strict_types=1);

use TlaPlusPhp\Support\Set;
use TlaPlusPhp\Trace\Counterexample;
use TlaPlusPhp\Trace\Step;
use TlaPlusPhp\Trace\Trace;
use TlaPlusPhp\Trace\TracePrinter;
use TlaPlusPhp\Trace\ViolationKind;

enum PrinterPhase
{
    case Waiting;
}

final class StaticToArrayDto
{
    public function __construct(public int $x) {}

    /**
     * @return array<string, mixed>
     */
    public static function toArray(): array
    {
        return ['wrong' => true];
    }
}

class PrinterParentState
{
    private int $secret;

    public function __construct(int $secret)
    {
        $this->secret = $secret;
    }
}

final class PrinterChildState extends PrinterParentState
{
    private int $secret;

    public function __construct(int $parentSecret, int $childSecret)
    {
        parent::__construct($parentSecret);
        $this->secret = $childSecret;
    }
}

test('Step formats parameterized action labels cleanly and Trace tracks states including failed steps', function () {
    $s0 = ['counter' => 0, 'actors' => Set::of(['A'])];
    $s1 = ['counter' => 1, 'actors' => Set::of(['A', 'B'])];

    $step1 = new Step('inc', [], $s0, $s1);
    $step2 = new Step('enter', ['P1', PrinterPhase::Waiting], $s1, $s0);
    $stepSparse = new Step('pick', [[2 => 'a']], $s0, $s1);
    $trace = new Trace($s0, [$step1, $step2]);

    expect($step1->formatActionLabel())->toBe('inc')
        ->and($step2->formatActionLabel())->toBe("enter('P1', PrinterPhase::Waiting)")
        ->and($stepSparse->formatActionLabel())->toBe("pick([2 => 'a'])")
        ->and($trace->initialState())->toBe($s0)
        ->and($trace->finalState())->toBe($s0)
        ->and($trace->stepCount())->toBe(2)
        ->and($trace->stateCount())->toBe(3)
        ->and($trace->states())->toBe([$s0, $s1, $s0]);

    $singleFailed = new Trace($s0, [new Step('boom', [], $s0, null, failed: true)]);
    expect($singleFailed->stateCount())->toBe(1)
        ->and($singleFailed->stepCount())->toBe(1)
        ->and($singleFailed->finalState())->toBe($s0);

    $deep = 'leaf';
    for ($i = 0; $i < 25; $i++) {
        $deep = [$deep];
    }
    $deepStep = new Step('deep', [$deep], $s0, $s1);
    expect($deepStep->formatActionLabel())->toContain('...');
});

test('TracePrinter prints traces and counterexamples with field diffs, seeds, static toArray guard, depth guard, and unhashable diff fallback', function () {
    $s0 = ['balance' => 100, 'status' => 'open', 'temp' => 'drop-me', 'sparse' => [2 => 'first']];
    $s1 = ['balance' => -10, 'status' => 'overdrawn', 'flag' => true, 'sparse' => [2 => 'second']];

    $trace = new Trace($s0, [new Step('withdraw', [110], $s0, $s1)]);
    $printer = new TracePrinter();

    $traceOut = $printer->printTrace($trace);
    expect($traceOut)->toContain('TLA+ TRACE')
        ->and($traceOut)->toContain('STEP 1: withdraw(110)')
        ->and($traceOut)->toContain('~ balance: 100 -> -10')
        ->and($traceOut)->toContain('+ flag: true')
        ->and($traceOut)->toContain("- temp: 'drop-me'")
        ->and($traceOut)->toContain("2 => 'second'");

    $ceInv = new Counterexample(ViolationKind::InvariantViolation, $trace, ['non-negative'], seed: 42);
    $invOut = $printer->printCounterexample($ceInv);
    expect($invOut)->toContain('TLA+ COUNTEREXAMPLE')
        ->and($invOut)->toContain('non-negative')
        ->and($invOut)->toContain('Seed: 42');

    $ceActionProp = new Counterexample(ViolationKind::ActionPropertyViolation, $trace, ['monotonic']);
    expect($printer->printCounterexample($ceActionProp))
        ->toContain('Action property violation (monotonic) at step 1');

    $ceDeadlock = new Counterexample(ViolationKind::Deadlock, $trace);
    expect($printer->printCounterexample($ceDeadlock))
        ->toContain('Deadlock reached after 1 step(s)');

    $errTrace = new Trace($s0, [new Step('boom', [], $s0, null, failed: true)]);
    $ceErr = new Counterexample(ViolationKind::ExecutionError, $errTrace, [], new \RuntimeException('boom failure'));
    $errOut = $printer->printCounterexample($ceErr);
    expect($errOut)->toContain('RuntimeException: boom failure')
        ->and($errOut)->toContain('[THREW]');

    $staticFrom = new StaticToArrayDto(1);
    $staticTo = new StaticToArrayDto(2);
    $staticTrace = new Trace($staticFrom, [new Step('bump', [], $staticFrom, $staticTo)]);
    $staticOut = $printer->printTrace($staticTrace);
    expect($staticOut)->toContain('~ x: 1 -> 2')
        ->and($staticOut)->not->toContain('wrong');

    $unhashableTrace = new Trace(
        ['fn' => static fn(): int => 1],
        [new Step('swap', [], ['fn' => static fn(): int => 1], ['fn' => static fn(): int => 2])],
    );
    expect($printer->printTrace($unhashableTrace))->toContain('~ fn: Closure -> Closure');

    $deepState = 'end';
    for ($i = 0; $i < 25; $i++) {
        $deepState = ['nested' => $deepState];
    }
    $deepTrace = new Trace($deepState, []);
    expect($printer->printTrace($deepTrace))->toContain('...');

    $shadowedFrom = new PrinterChildState(1, 10);
    $shadowedTo = new PrinterChildState(2, 10);
    $shadowedTrace = new Trace($shadowedFrom, [new Step('mutateParent', [], $shadowedFrom, $shadowedTo)]);
    expect($printer->printTrace($shadowedTrace))->toContain('~ PrinterParentState::secret: 1 -> 2');
});
