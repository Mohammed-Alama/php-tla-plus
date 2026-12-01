# tla-plus-php

A PHP package bridging formal verification concepts (inspired by TLA+ and the TLC model checker) with elegant PHP development.

Features:

* A lightweight **in-memory State-Machine Model Checker** engine
* A **deterministic trace engine** with strict state deduplication
* A **TLA+-styled Counterexample Error Trace** printer
* A **pseudo-random SeededRandomizer** for replicable randomized exploration
* A **native Pest PHP testing integration** with fluent DSL helpers (`modelCheck()`, `invariant()`, `action()`)
* A **Symfony Console command wrapper** for the Java-based `tlc.jar` tool

## Directory Structure

```
tla-plus-php/
├── src/
│   ├── Engine/
│   │   ├── ModelChecker.php
│   │   ├── StateSpaceExplorer.php
│   │   └── SeededRandomizer.php
│   ├── Trace/
│   │   ├── ExecutionTrace.php
│   │   ├── InvariantViolationException.php
│   │   └── TracePrinter.php
│   ├── Console/
│   │   └── TlcWrapperCommand.php
│   └── Support/
│       └── StateHasher.php
├── plugins/
│   └── pest-plugin-tla/
│       └── src/
│           ├── Autoload.php
│           └── Helpers.php
├── composer.json
└── README.md
```

## Installation

```bash
composer require mohammedalama/tla-plus-php
```

## Usage

### Model Checker with Pest

The Pest plugin exposes global helpers that register actions and invariants against a `ModelChecker`, then run a state-space exploration:

```php
use function TlaPlusPhp\PestPlugin\{modelCheck, invariant, action};

test('distributed counter never goes negative', function () {
    modelCheck(
        initialState: ['counter' => 0, 'nodes' => ['A', 'B']],
        configure: function (ModelChecker $checker) {
            $checker->registerAction('increment', fn (array $state, string $node) => [
                'counter' => $state['counter'] + 1,
                'nodes' => $state['nodes'],
            ]);

            $checker->registerAction('decrement', fn (array $state, string $node) => [
                'counter' => $state['counter'] - 1,
                'nodes' => $state['nodes'],
            ]);

            invariant('counter-non-negative', fn (array $state): bool => $state['counter'] >= 0);
        },
        run: function (array $state, ExecutionTrace $trace) {
            // Each exploration step runs here
        },
    );
});
```

### Deterministic Seeded Randomization

```php
$randomizer = new SeededRandomizer(seed: 42);

$randomizer->nextInt(0, 100);   // reproducible
$randomizer->pick(['a', 'b', 'c']);
$randomizer->shuffle([1, 2, 3]);
```

Because the generator is seeded, the same seed produces the same action sequence — essential for reproducing counterexamples.

### State Deduplication

`StateSpaceExplorer` hashes every visited state (using `StateHasher`, which handles scalars, nested arrays, and objects) and skips already-seen states, preventing infinite cycles during exploration.

### TLC Wrapper

The `TlcWrapperCommand` runs the official Java `tlc.jar` on raw `.tla` files:

```bash
php bin/console tlc:run path/to/spec.tla \
    --tlc-version=2.15 \
    --workers=4 \
    --depth=20 \
    --config=path/to/model.cfg
```

It downloads `tlc.jar` automatically if a local copy is not provided, streams `stdout`/`stderr` in real time, and surfaces the exit status.

## License

MIT
