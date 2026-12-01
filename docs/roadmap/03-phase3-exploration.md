# Phase 3 — Exhaustive Exploration & Invariants
## The Model Checker

## Core TLA+ Concept

This is the heart of TLC (the TLA+ model checker).

TLC does **not** run random simulations to "hope" it finds bugs. It **exhaustively enumerates** the reachable state graph:

1. Start with all states satisfying `Init` (usually one).
2. Put them in a **work queue**.
3. Pop a state, compute all successor states by applying every enabled action in `Next`.
4. For each successor, check whether it has already been seen (the **visited set**).
5. If new, add it to the queue and the visited set; if already seen, skip it (state deduplication).
6. Repeat until the queue is empty.

At **every** state, TLC evaluates every **invariant** (a predicate that must hold in all reachable states). If an invariant returns false in some state, TLC stops and emits a **counterexample trace**:

```
Init -> step1: ActionA -> step2: ActionB -> ... -> stepN: Violation of Invariant X
```

**Termination:** TLC terminates when the state space is finite and fully explored. If the state space is infinite, TLC runs forever (or until memory/resource limits). In our PHP implementation, we cap exploration with `maxDepth` so experiments always finish.

**The mental model:** You are not testing one execution. You are proving that *no execution* up to depth N violates the invariant. If the explorer finds nothing, you have exhaustively checked every reachable state.

## Mental Model to Build

| TLA+ / TLC | PHP Equivalent |
|---|---|
| `Init` states | The initial array/object |
| `Next` relation | All registered `(guard, transition)` action pairs |
| Work queue | `SplQueue` or a plain array used as FIFO |
| Visited set | Associative array keyed by `StateHasher::hash($state)` |
| State fingerprint | SHA-256 hash of the serialized state |
| Invariant | `\Closure(mixed $state): bool` |
| Counterexample | `InvariantViolationException` carrying an `ExecutionTrace` |
| Cycle / loop | Successor hash already in visited set |

## PHP/Pest Implementation Layer

### 1. `src/Support/StateHasher.php` (complete implementation)

Deterministic SHA-256 hashing of arbitrary state values for state-space deduplication. Supports scalars, arrays (recursive), and objects (via public properties or a `toArray()` method).

Key requirement: two PHP objects with identical fields must produce the same hash, because in TLA+ they are the same state.

```php
final class StateHasher
{
    public function __construct(
        private readonly bool $includeClassNames = true,
        private readonly int $depthLimit = 64,
    ) {}

    public function hash(mixed $state): string {
        return hash('sha256', $this->serialize($state, 0));
    }

    public function serialize(mixed $state, int $depth): string {
        if ($depth > $this->depthLimit) return 'depth_limit_reached';
        $type = gettype($state);
        return match ($type) {
            'NULL' => 'N',
            'boolean' => $state ? 'B1' : 'B0',
            'integer' => 'I' . (string) $state,
            'double' => 'D' . (string) $state,
            'string' => 'S' . (string) strlen($state) . ':' . $state,
            'array' => $this->hashArray($state, $depth),
            'object' => $this->hashObject($state, $depth),
            default => 'U' . $type,
        };
    }

    private function hashArray(array $array, int $depth): string {
        ksort($array);
        $parts = [];
        foreach ($array as $key => $value) {
            $parts[] = $this->serialize($key, $depth + 1) . '=' . $this->serialize($value, $depth + 1);
        }
        return 'A' . count($array) . ':' . implode(',', $parts);
    }

    private function hashObject(object $object, int $depth): string {
        $properties = [];
        if (method_exists($object, 'toArray')) {
            $properties = (array) $object->toArray();
        } else {
            $reflection = new \ReflectionObject($object);
            foreach ($reflection->getProperties() as $property) {
                $property->setAccessible(true);
                try { $properties[$property->getName()] = $property->getValue($object); }
                catch (\ReflectionException) { $properties[$property->getName()] = '<inaccessible>'; }
            }
        }
        ksort($properties);
        $parts = [];
        foreach ($properties as $key => $value) {
            $parts[] = 'P' . $key . '=' . $this->serialize($value, $depth + 1);
        }
        $className = $this->includeClassNames ? get_class($object) : '';
        return 'O' . $className . ':' . count($parts) . ':' . implode(',', $parts);
    }
}
```

### 2. `src/Trace/InvariantViolationException.php`

Carries the list of failing invariant names and the full `ExecutionTrace`.

```php
final class InvariantViolationException extends \RuntimeException
{
    public function __construct(
        private readonly array $failingInvariants,
        private readonly ExecutionTrace $trace,
        int $code = 0,
        ?\Throwable $previous = null,
    ) {
        parent::__construct('Invariant violation: ' . implode(', ', $failingInvariants), $code, $previous);
    }

    public function getFailingInvariants(): array { return $this->failingInvariants; }
    public function getTraceObject(): ExecutionTrace { return $this->trace; }
}
```

### 3. `src/Engine/ModelChecker.php` (extend with invariants)

Add:
- `registerInvariant(string $name, \Closure $predicate): void`
- `evaluateInvariants(mixed $state): array` — returns `['name' => bool, ...]`
- `failingInvariants(mixed $state): array` — names of failing invariants
- `hashState(mixed $state): string` — delegates to `StateHasher`

### 4. `src/Engine/StateSpaceExplorer.php` (BFS with dedup)

Add `exploreBFS(mixed $initialState, int $maxDepth = 100): ExecutionTrace`:

```php
public function exploreBFS(mixed $initialState, int $maxDepth = 100): ExecutionTrace {
    $trace = $this->modelChecker->createTrace();
    $trace->recordInitial($initialState);

    $this->assertInvariants($initialState, $trace);

    $queue = new \SplQueue();
    $queue->enqueue(['state' => $initialState, 'depth' => 0]);

    $visited = [$this->modelChecker->hashState($initialState) => true];

    while (!$queue->isEmpty()) {
        $current = $queue->dequeue();
        $state = $current['state'];
        $depth = $current['depth'];

        if ($depth >= $maxDepth) continue;

        foreach ($this->modelChecker->getActionNames() as $actionName) {
            try {
                $next = $this->modelChecker->invokeAction($actionName, $state);
            } catch (\DomainError $e) {
                continue; // action disabled, skip
            }

            $trace->recordStep($actionName, $state, $next);

            $this->assertInvariants($next, $trace);

            $hash = $this->modelChecker->hashState($next);
            if (isset($visited[$hash])) {
                $trace->recordCycle($actionName, $next);
                continue;
            }

            $visited[$hash] = true;
            $queue->enqueue(['state' => $next, 'depth' => $depth + 1]);
        }
    }

    return $trace;
}

private function assertInvariants(mixed $state, ExecutionTrace $trace): void {
    $failing = $this->modelChecker->failingInvariants($state);
    if ([] !== $failing) {
        throw new InvariantViolationException($failing, $trace);
    }
}
```

### 5. Pest Tests

- `tests/StateHasherTest.php` — two identical arrays hash the same; two different arrays differ; object with `toArray()` hashes by content.
- `tests/BfsExplorerTest.php` — small state space (e.g., counter 0..3) is fully enumerated; no state repeated.
- `tests/InvariantViolationTest.php` — an invariant that fails at depth 2 throws `InvariantViolationException` with a trace of exactly 2 steps.

## File Checklist

- [ ] `src/Support/StateHasher.php` (verify complete)
- [ ] `src/Trace/InvariantViolationException.php`
- [ ] `src/Engine/ModelChecker.php` (extend with invariants)
- [ ] `src/Engine/StateSpaceExplorer.php` (add `exploreBFS`)
- [ ] `tests/StateHasherTest.php`
- [ ] `tests/BfsExplorerTest.php`
- [ ] `tests/InvariantViolationTest.php`

## Mini-Project: Mutual Exclusion (Mutex)

**Spec:**
- Two processes: `P1`, `P2`.
- States: `idle`, `waiting`, `critical`.
- `Init: P1 = idle, P2 = idle`
- Actions:
  - `request(p)`: guard `p = idle`; transition `p' = waiting`.
  - `enter(p)`: guard `p = waiting /\ \A q \in {P1,P2} \ {p} : q != critical`; transition `p' = critical`.
  - `release(p)`: guard `p = critical`; transition `p' = idle`.
- Invariant: `\A p1, p2 \in {P1,P2} : p1 != p2 => NOT (p1 = critical /\ p2 = critical)` — the two processes are never both in `critical` at the same time.

**Pest test sketch:**
```php
test('mutual exclusion holds for all reachable states', function () {
    $processes = ['P1', 'P2'];
    $states = ['idle', 'waiting', 'critical'];

    $checker = new ModelChecker(new StateHasher());
    
    $checker->registerInvariant('mutex', fn(array $s): bool => {
        foreach ($processes as $p1) {
            foreach ($processes as $p2) {
                if ($p1 !== $p2 && $s[$p1] === 'critical' && $s[$p2] === 'critical') {
                    return false;
                }
            }
        }
        return true;
    });

    // register actions with guards (simplified for this spec)
    // ...

    $explorer = new StateSpaceExplorer($checker, new SeededRandomizer(0), maxDepth: 20);
    $trace = $explorer->exploreBFS(['P1' => 'idle', 'P2' => 'idle']);

    expect($trace->stateCount())->toBeGreaterThan(0);
    // If we reach here without exception, mutex held in all reachable states.
});
```

## Mastery Checkpoint

> "I can explain that TLC exhaustively enumerates the state graph using a work queue and a visited set, that state deduplication means two PHP values with identical content are the same TLA+ state, and that an invariant violation produces a finite counterexample trace from `Init` to the bad state."
