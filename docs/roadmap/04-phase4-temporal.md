# Phase 4 — Advanced Temporal Logic
## Safety vs. Liveness

## Core TLA+ Concept

TLA+ divides properties into **safety** and **liveness**.

- **Safety** ("nothing bad ever happens"): A predicate that must hold in every state. Invariants are safety properties. If a safety property is violated, there is a finite prefix of the behavior where the bad state appears.
- **Liveness** ("something good eventually happens"): A predicate that must hold at some point in the future. Expressed with temporal operators:
  - `□ P` — P holds always (from now on).
  - `◇ P` — P holds eventually (at some future state).
  - `□◇ P` — P holds infinitely often.
  - Weak fairness `WF` / Strong fairness `SF` — constraints on whether an enabled action must eventually be taken.

TLC approximates liveness by searching for **lasso-shaped counterexamples**: a finite stem of states followed by a cycle that repeats forever. If `◇ P` is false, there exists a reachable cycle where `P` never holds.

**The mental model:** Safety violations are *states* you can point to. Liveness violations are *infinite behaviors* — cycles in the state graph where the good thing never happens. Fairness is not assumed; you must declare which actions are fairly enabled.

## Mental Model to Build

| TLA+ Temporal | PHP Equivalent |
|---|---|
| `□ P` (safety/invariant) | Check `P` on every state during BFS |
| `◇ P` (eventually) | Scan the trace: does any state satisfy `P`? |
| `□◇ P` (infinitely often) | Find a cycle in the visited graph where `P` recurs on the loop |
| Weak fairness `WF(action)` | If action is enabled infinitely often, it must be taken infinitely often |
| Strong fairness `SF(action)` | If action is enabled continuously from some point, it must eventually be taken |
| Lasso counterexample | Stem of unique states + a cycle back to a previously-seen state hash |

## PHP/Pest Implementation Layer

### 1. `src/Trace/LivenessTracker.php`

Maintains an execution history and checks temporal properties on a trace.

```php
final class LivenessTracker
{
    public function eventuallyHolds(array $traceStates, \Closure $predicate): bool {
        foreach ($traceStates as $state) {
            if ($predicate($state)) return true;
        }
        return false;
    }

    public function infinitelyOftenOnCycle(array $traceStates, int $cycleStartIndex, \Closure $predicate): bool {
        for ($i = $cycleStartIndex; $i < count($traceStates); $i++) {
            if ($predicate($traceStates[$i])) return true;
        }
        return false;
    }

    public function findCycleIndex(array $hashes): ?int {
        $seen = [];
        foreach ($hashes as $i => $hash) {
            if (isset($seen[$hash])) return $seen[$hash];
            $seen[$hash] = $i;
        }
        return null;
    }
}
```

### 2. Fairness Wrappers

Add to `ModelChecker`:

```php
public function registerWeakFairness(string $actionName, \Closure $enabledPredicate): void {
    $this->weakFairness[$actionName] = $enabledPredicate;
}

public function registerStrongFairness(string $actionName, \Closure $enabledPredicate): void {
    $this->strongFairness[$actionName] = $enabledPredicate;
}
```

During exploration, record whether each action was enabled and whether it was taken. After exploration, verify: for every weak-fairness action, if it was enabled infinitely often, it was taken at least once on the cycle.

### 3. `src/Trace/TemporalTracePrinter.php`

Extends `TracePrinter` to highlight liveness violations:

- "LIVENESS VIOLATION: ◇(counter = 0) does not hold — state s5 repeats on a cycle where counter never equals 0."
- Prints the lasso: stem states, then the cycle states in brackets.

### 4. `src/Engine/StateSpaceExplorer.php` (liveness-aware BFS)

Track state hashes across the full BFS. After the queue empties (or maxDepth reached), run liveness checks on every cycle discovered. If a liveness property fails, throw `LivenessViolationException`.

## File Checklist

- [ ] `src/Trace/LivenessTracker.php`
- [ ] `src/Engine/ModelChecker.php` (add fairness registration)
- [ ] `src/Trace/TemporalTracePrinter.php`
- [ ] `src/Engine/StateSpaceExplorer.php` (cycle detection + liveness checks)
- [ ] `tests/LivenessTrackerTest.php`
- [ ] `tests/FairnessTest.php`

## Mini-Project: Token Ring Liveness

**Spec:**
- `N` processes in a ring. One token circulates.
- State: `['token' => 'P1', 'held' => ['P1' => true, 'P2' => false, ...]]`
- Safety: at most one process holds the token (`Cardinality({p : held[p]}) = 1`).
- Action `pass(p)`: guard `held[p] = true`; transition: `held[p]' = false`, `held[next(p)]' = true`, `token' = next(p)`.
- Liveness: `◇(token = 'P2')` — the token eventually reaches P2 (assuming fair passing).
- Fairness: `pass(P1)` is weakly fair — if P1 holds the token infinitely often, it must eventually pass.

**Pest test sketch:**
```php
test('token eventually reaches P2 under fair passing', function () {
    $processes = ['P1', 'P2', 'P3'];
    
    $checker = new ModelChecker(new StateHasher());
    $checker->registerInvariant('single-token', fn(array $s): bool => {
        return array_reduce($processes, fn($acc, $p) => $acc + ($s['held'][$p] ? 1 : 0), 0) === 1;
    });
    
    $checker->registerWeakFairness('pass', fn(array $s): bool => $s['held'][$s['token']] === true);
    
    // ... register pass action ...
    
    $explorer = new StateSpaceExplorer($checker, new SeededRandomizer(0), maxDepth: 30);
    $trace = $explorer->exploreBFS(['token' => 'P1', 'held' => ['P1' => true, 'P2' => false, 'P3' => false]]);
    
    $tracker = new LivenessTracker();
    $hashes = array_map(fn($s) => $checker->hashState($s), array_column($trace->getStates(), 'state'));
    
    expect($tracker->eventuallyHolds(array_column($trace->getStates(), 'state'), fn($s) => $s['token'] === 'P2'))
        ->toBeTrue();
});
```

## Mastery Checkpoint

> "I can explain that safety is checked state-by-state (invariant), liveness requires detecting cycles in the state graph, `◇ P` fails when there is a reachable cycle where `P` never holds, and fairness is a declaration you must make explicitly — TLC does not assume an enabled action will eventually fire."
