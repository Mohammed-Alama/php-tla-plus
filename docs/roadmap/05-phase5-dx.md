# Phase 5 — DX & Integration
## Pest DSL & Arazzo Blueprints

## Core TLA+ Concept

TLA+ specs are written in the TLA+ language and checked by the TLC tool. There is no native PHP DSL for TLA+, so the "TLA+ way" of thinking must be re-expressed idiomatically for PHP developers.

A **verified trace** is not just a debug artifact — it is a specification of correct behavior: each step has preconditions (guards that were true) and postconditions (invariants that held). Exporting traces to **Arazzo** (the OpenAPI initiative's workflow/interaction description format) bridges formal verification and API design: each verified state transition becomes a workflow step.

**The mental model:** Formal methods are only adopted if the developer experience is frictionless. The Pest DSL should make `invariant()` read like a TLA+ `Invariant` declaration and `modelCheck()` read like a TLC invocation. The trace produced by the model checker is executable documentation.

## Mental Model to Build

| TLA+ / TLC | PHP / Pest Equivalent |
|---|---|
| `Invariant == P` | `invariant('name', fn($state): bool => ...)` |
| `Action == /\ G /\ T` | `action('name', $transition, $guard)` |
| TLC model run | `modelCheck($init, fn(ModelChecker $m) => ..., fn(ExecutionTrace $t) => ...)` |
| Counterexample trace | Pest test failure with `InvariantViolationException` |
| Verified trace as artifact | Arazzo 1.0 workflow document (`workflows > steps`) |

## PHP/Pest Implementation Layer

### 1. `plugins/pest-plugin-tla/src/Helpers.php` (complete DSL)

Global helper functions:

```php
function modelCheck(mixed $initialState, \Closure $configure, \Closure $run): void {
    \TlaPlusPhp\PestPlugin\Helpers::modelCheck($initialState, $configure, $run);
}

function invariant(string $name, \Closure $predicate): void {
    \TlaPlusPhp\PestPlugin\Helpers::invariant($name, $predicate);
}

function action(string $name, callable $transition, ?\Closure $guard = null): void {
    \TlaPlusPhp\PestPlugin\Helpers::action($name, $transition, $guard);
}
```

The `Helpers` class maintains a singleton `ModelChecker` per Pest test instance:

```php
final class Helpers
{
    private static ?ModelChecker $modelChecker = null;

    public static function modelCheck(mixed $initialState, \Closure $configure, \Closure $run): void {
        $checker = self::ensureModelChecker();
        $configure($checker);

        $explorer = new StateSpaceExplorer(
            $checker,
            new SeededRandomizer(random_int(0, PHP_INT_MAX)),
            maxDepth: 100,
        );

        $trace = $explorer->explore($initialState, onStep: $run);
        // Success: no invariant violated.
    }

    public static function invariant(string $name, \Closure $predicate): void {
        self::ensureModelChecker()->registerInvariant($name, $predicate);
    }

    public static function action(string $name, callable $transition, ?\Closure $guard = null): void {
        self::ensureModelChecker()->registerAction($name, $transition, $guard);
    }

    public static function reset(): void {
        self::$modelChecker = null;
    }

    private static function ensureModelChecker(): ModelChecker {
        if (self::$modelChecker === null) {
            self::$modelChecker = new ModelChecker(new StateHasher());
        }
        return self::$modelChecker;
    }
}
```

**Pest lifecycle integration:** Register `Helpers::reset()` in `Pest::beforeEach` so each test starts with a clean model checker, without disturbing PHPUnit's assertion lifecycle.

### 2. `plugins/pest-plugin-tla/src/Autoload.php`

Boot loader required by `composer.json` autoload `files`:

```php
final class Autoload
{
    public static function register(): void {
        require_once __DIR__ . '/Helpers.php';
    }
}
```

### 3. `src/Trace/ArazzoExporter.php`

Converts an `ExecutionTrace` into an Arazzo 1.0 document:

```php
final class ArazzoExporter
{
    public function export(ExecutionTrace $trace, string $workflowId): array {
        $steps = [];
        $stepIndex = 0;
        
        foreach ($trace->getSteps() as $step) {
            $stepIndex++;
            $steps[] = [
                '$id' => 'step-' . $stepIndex,
                'stepId' => 'step-' . $stepIndex,
                'description' => 'Action: ' . ($step['action'] ?? 'unknown'),
                'predicates' => [], // preconditions from guard evaluation
                'postconditions' => [], // invariant results
                'steps' => [],
            ];
        }
        
        return [
            'aarazzoVersion' => '1.0.0',
            'info' => ['title' => 'Verified Trace', 'version' => '1.0.0'],
            'workflows' => [
                [
                    'workflowId' => $workflowId,
                    'description' => 'Model-checker execution trace exported as Arazzo',
                    'start' => 'step-1',
                    'steps' => $steps,
                ],
            ],
        ];
    }
}
```

### 4. Pest Test Example Using the DSL

```php
use function TlaPlusPhp\PestPlugin\{modelCheck, invariant, action};

test('counter never goes negative', function () {
    modelCheck(
        initialState: ['counter' => 0],
        configure: function (ModelChecker $m) {
            $m->registerAction('inc', fn(array $s) => ['counter' => $s['counter'] + 1]);
            $m->registerAction('dec', fn(array $s) => ['counter' => $s['counter'] - 1], 
                fn(array $s): bool => $s['counter'] > 0); // guard: only decrement if positive
            
            invariant('counter-non-negative', fn(array $s): bool => $s['counter'] >= 0);
        },
        run: function (array $state, ExecutionTrace $trace) {
            // optional per-step assertions
        },
    );
});
```

### 5. CLI Command

`src/Console/TlcWrapperCommand.php` (Symfony Console) — already exists from implementation. Verify it:
- Accepts `.tla` spec path.
- `--tlc-jar` or auto-download.
- `--workers`, `--depth`, `--config`.
- Streams stdout/stderr in real time.
- Returns exit code.

## File Checklist

- [ ] `plugins/pest-plugin-tla/src/Helpers.php` (complete with singleton + reset)
- [ ] `plugins/pest-plugin-tla/src/Autoload.php`
- [ ] `src/Trace/ArazzoExporter.php`
- [ ] `tests/PestDslTest.php` (uses `modelCheck`, `invariant`, `action`)
- [ ] `tests/ArazzoExportTest.php`
- [ ] `src/Console/TlcWrapperCommand.php` (verify/refine)

## Mini-Project: Verified Rate Limiter

**Spec:**
- State: `['tokens' => 10, 'max' => 10]`
- Action `request()`: guard `tokens > 0`; transition `tokens' = tokens - 1`.
- Action `refill()`: guard `tokens < max`; transition `tokens' = tokens + 1`.
- Invariant: `tokens >= 0`.
- Liveness: `◇(tokens = max)` — the bucket eventually refills (if `refill` is fairly enabled).

Write the entire spec using only the Pest DSL helpers. Export a successful trace as Arazzo JSON and print it.

## Mastery Checkpoint

> "I can write a complete model-checking spec using only the Pest DSL (`modelCheck`, `invariant`, `action`), reset state between tests without breaking PHPUnit, and export a verified trace as an Arazzo workflow document that captures preconditions and postconditions for every step."
