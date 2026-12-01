# Phase 1 — Foundations of State & Transitions

## The Core Engine

## Core TLA+ Concept

In TLA+, a system is described by:

- **Variables** — the mutable pieces of the system (e.g., `counter`, `token`, `phase`).
- **`Init`** — a predicate describing the allowable starting states.
- **`Next`** — the next-state relation. It describes how the system may step from one state to another.
- **The prime operator (`'`)** — `x'` means "the value of `x` in the _next_ state." Unprimed `x` means "the value of `x` in the _current_ state."

A TLA+ behavior is an infinite sequence of states `s0, s1, s2, ...` such that `s0` satisfies `Init` and every pair `(si, si+1)` satisfies `Next`.

**The mental model:** A state is an immutable snapshot. You never "change" a variable; you compute a _successor state_ from the current one. `x` is what the world looks like now. `x'` is what the world will look like after this atomic step.

## Mental Model to Build

| TLA+          | PHP Equivalent                                                      |
| ------------- | ------------------------------------------------------------------- |
| Variable `x`  | Key in an associative array, or a property on a `State` object      |
| `Init`        | The initial array/object passed to the explorer                     |
| `x` (current) | `$state['x']` read inside the closure                               |
| `x'` (next)   | The value you place in the returned array: `['x' => $newValue]`     |
| `Next`        | A callable `fn(array $state): array` that returns a successor state |
| Behavior      | A sequence of states produced by repeatedly applying `Next`         |

## PHP/Pest Implementation Layer

### 1. `src/Engine/SeededRandomizer.php`

A linear congruential generator (LCG). It accepts an integer seed so every randomized action sequence is perfectly reproducible.

```php
final class SeededRandomizer
{
    private const MULTIPLIER = 1664525;
    private const INCREMENT = 1013904223;
    private const MODULUS = 4294967296;

    private int $state;

    public function __construct(int $seed = 0) {
        $this->state = $this->normalize($seed);
    }

    public function setSeed(int $seed): void {
        $this->state = $this->normalize($seed);
    }

    public function nextInt(int $min = 0, int $max = PHP_INT_MAX): int {
        $this->state = (self::MULTIPLIER * $this->state + self::INCREMENT) % self::MODULUS;
        if ($min === $max) return $min;
        return $min + (int) (($this->state / self::MODULUS) * ($max - $min));
    }

    public function pick(array $items): mixed {
        if ([] === $items) throw new \InvalidArgumentException('Empty list');
        return $items[$this->nextInt(0, count($items))];
    }

    public function shuffle(array $items): array {
        $result = array_values($items);
        for ($i = count($result) - 1; $i > 0; $i--) {
            $j = $this->nextInt(0, $i + 1);
            [$result[$i], $result[$j]] = [$result[$j], $result[$i]];
        }
        return $result;
    }

    private function normalize(int $seed): int {
        return ($seed % self::MODULUS + self::MODULUS) % self::MODULUS;
    }
}
```

### 2. `src/Engine/ModelChecker.php`

The orchestrator. Holds registered actions and invariants. Evaluates invariants against a state. Exposes `invokeAction($name, $state, ...$args)`.

### 3. `src/Engine/StateSpaceExplorer.php` (random-walk version)

Takes a `ModelChecker` and `SeededRandomizer`. Picks a random enabled action each step, applies it, records the trace, and stops at `maxDepth`.

### 4. `src/Trace/ExecutionTrace.php`

Records `recordInitial($state)` and `recordStep($action, $from, $to)`.

### 5. `src/Trace/TracePrinter.php`

Prints a human-readable trace (initial state + steps).

### 6. `src/Trace/InvariantViolationException.php`

Thrown later in Phase 3; define the skeleton now.

## File Checklist

- [ ] `src/Engine/SeededRandomizer.php`
- [ ] `src/Engine/ModelChecker.php`
- [ ] `src/Engine/StateSpaceExplorer.php`
- [ ] `src/Trace/ExecutionTrace.php`
- [ ] `src/Trace/TracePrinter.php`
- [ ] `src/Trace/InvariantViolationException.php`

## Mini-Project: Two-Node Counter

**Spec:**

- `Init: counter = 0`
- `Next: counter' = counter + 1 ∨ counter' = counter - 1`
- Explore 50 steps with seed `42`.
- Print the trace.
- Confirm no crash and that counter values stay within `[-50, 50]`.

**Pest test sketch:**

```php
test('counter random walk is reproducible with seed', function () {
    $checker = new ModelChecker(new StateHasher());
    $checker->registerAction('inc', fn(array $s) => ['counter' => $s['counter'] + 1]);
    $checker->registerAction('dec', fn(array $s) => ['counter' => $s['counter'] - 1]);

    $trace1 = (new StateSpaceExplorer($checker, new SeededRandomizer(42), maxDepth: 10))
        ->explore(['counter' => 0]);

    $trace2 = (new StateSpaceExplorer($checker, new SeededRandomizer(42), maxDepth: 10))
        ->explore(['counter' => 0]);

    expect($trace1->getSteps())->toEqual($trace2->getSteps());
});
```

## Mastery Checkpoint

> "I can explain that a TLA+ action is a function from current state to next state, that `x` means current and `x'` means next, and that a seeded PRNG makes model-checking traces replayable so the same seed always reproduces the same counterexample."
