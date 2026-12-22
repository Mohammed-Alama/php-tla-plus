# tla-plus-php

A zero-dependency PHP 8.2+ safety model checker inspired by **TLA+** and **TLC**, with optional **Pest** integration.

Write formal state-machine specifications in plain PHP, exhaustively explore every reachable state (BFS or DFS) or run deterministic seeded simulations, and get minimal shortest-path counterexamples whenever an invariant, two-state action property, or deadlock check fails.

## Installation

```bash
composer require --dev "mohammedalama/tla-plus-php:^0.1@alpha"
```

> **Note:** `tla-plus-php` has **zero runtime dependencies** (`php: ^8.2` only). When `pestphp/pest` (`^3.0|^4.0|^5.0`) is installed, custom Pest expectations (`expect($spec)->toVerify()`) register automatically.

## Quick Start

### Define a Specification & Verify with Pest

```php
use TlaPlusPhp\Specification\Specification;

$spec = Specification::define()
    ->init(['counter' => 0])
    ->action(
        'increment',
        fn (array $s): array => ['counter' => $s['counter'] + 1],
        guard: fn (array $s): bool => $s['counter'] < 3,
    )
    ->action(
        'decrement',
        fn (array $s): array => ['counter' => $s['counter'] - 1],
        guard: fn (array $s): bool => $s['counter'] > 0,
    )
    ->invariant('non-negative', fn (array $s): bool => $s['counter'] >= 0)
    ->actionProperty(
        'bounded-step',
        fn (array $before, array $after): bool => abs($after['counter'] - $before['counter']) === 1,
    );

test('counter specification verifies exhaustively', function () use ($spec) {
    expect($spec)->toVerify(exhaustive: true);
});
```

### Pure PHP / PHPUnit Usage

```php
use TlaPlusPhp\Engine\ModelChecker;

$result = ModelChecker::bfs($spec)->check();

$result->status();               // CheckStatus::Verified | Bounded | Violated
$result->distinctStates();       // Number of unique reachable states explored
$result->actionCoverage();       // Per-action firing counts
$result->unfiredActions();       // Actions whose guards never became true
$result->counterexample();       // Shortest Counterexample Trace on violation

// Or throw typed VerificationFailedException (with formatted trace) on failure:
ModelChecker::bfs($spec)->verify(exhaustive: true);
```

### Parameterized Actions (`\E x \in S`), Sets & Quantifiers

```php
use TlaPlusPhp\Specification\Specification;
use TlaPlusPhp\Support\Set;
use TlaPlusPhp\Support\Sets;

$mutex = Specification::define()
    ->init(['P1' => 'idle', 'P2' => 'idle'])
    ->action(
        'request',
        fn (array $s, string $p): array => array_merge($s, [$p => 'waiting']),
        guard: fn (array $s, string $p): bool => $s[$p] === 'idle',
        over: ['P1', 'P2'],
    )
    ->action(
        'enter',
        fn (array $s, string $p): array => array_merge($s, [$p => 'critical']),
        guard: fn (array $s, string $p): bool => $s[$p] === 'waiting'
            && Sets::forall(['P1', 'P2'], fn (string $q): bool => $q === $p || $s[$q] !== 'critical'),
        over: ['P1', 'P2'],
    )
    ->action(
        'release',
        fn (array $s, string $p): array => array_merge($s, [$p => 'idle']),
        guard: fn (array $s, string $p): bool => $s[$p] === 'critical',
        over: ['P1', 'P2'],
    )
    ->invariant('mutex', fn (array $s): bool => ! ($s['P1'] === 'critical' && $s['P2'] === 'critical'));
```

Use `Set::of(['A', 'B'])` when storing unordered mathematical sets inside state so `{'A', 'B'}` and `{'B', 'A'}` hash identically.

### Reachability Witnesses, Simulation, Constraints & Replay

```php
use TlaPlusPhp\Engine\ModelChecker;

// Find the shortest Trace reaching a target state:
$witness = ModelChecker::bfs($spec)->findWitness(fn (array $s): bool => $s['counter'] === 3);

// Seeded simulation for large state spaces (reproducible via seed):
$sim = ModelChecker::simulate($spec, seed: 42, runs: 100, maxDepth: 50)->check();

// Deterministically replay a recorded counterexample or explicit step sequence:
$trace = $witness->trace();
if ($trace !== null) {
    $replay = ModelChecker::bfs($spec)->replay($trace);
}
```

Pest expectations also include `toReach()`, `toViolateInvariant()`, `toViolateActionProperty()`, and `toDeadlock()`.

### Deadlock Semantics, Constraints & State Views

- **Deadlock checking**: enabled by default. Opt out globally with `->allowDeadlock()` or mark valid end states with `->terminal(fn (array $s): bool => ...)`.
- **State constraints**: `->constraint('bound', fn (array $s): bool => ...)` prunes out-of-range states without treating them as violations.
- **State views**: `->view(fn (array $s): mixed => ...)` projects which fields define state identity during deduplication.

## Scope & Roadmap

- **v0.1.0-alpha.1**: Safety model checking (invariants, two-state action properties, deadlock detection), BFS/DFS/Simulation, witness search, deterministic replay, immutable `Set` & `Sets` helpers, mutation detection, optional Pest expectations.
- **Planned (v0.2.0+)**: Temporal liveness (`◇`, `□◇`), Weak/Strong Fairness, SCC/lasso cycle detection, and trace export formats (see `docs/roadmap/`).

## Quality Checks

```bash
composer lint     # Laravel Pint formatting check
composer analyse  # PHPStan level 8 static analysis
composer test     # Pest unit and integration test suite
composer check    # Run all checks
```

## License

MIT
