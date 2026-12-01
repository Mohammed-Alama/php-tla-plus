# Phase 2 — Mathematical Operators & Set Theory

## The Guards

## Core TLA+ Concept

TLA+ is built on standard Zermelo-Fraenkel set theory. The specification language is not just about states and transitions; it is about describing **sets of states** and **conditions over those sets**.

Key operators you must internalize:

| Operator         | Meaning                                                              | Example                                     |
| ---------------- | -------------------------------------------------------------------- | ------------------------------------------- |
| `\E x \in S : P` | There exists an element `x` in set `S` such that predicate `P` holds | `\E p \in Processes : p.state = "critical"` |
| `\A x \in S : P` | For all elements `x` in set `S`, predicate `P` holds                 | `\A p \in Processes : p.token = FALSE`      |
| `Cardinality(S)` | The size of a finite set `S`                                         | `Cardinality({1, 2, 3}) = 3`                |
| `{x \in S : P}`  | Set comprehension — the subset of `S` satisfying `P`                 | `{p \in Processes : p.waiting}`             |
| `[x              | -> v, y                                                              | -> v]`                                      | A record (function) | `[counter | -> 0, mode | -> "idle"]` |
| `f[x]`           | Function application                                                 | `state[counter]`                            |
| `DOMAIN f`       | The domain of a function                                             | `DOMAIN state`                              |

**Guarded actions:** In real TLA+ specs, actions usually have preconditions. An action only fires when its guard is true:

```
Next ==
  \E p \in Processes :
    /\ p.state = "idle"
    /\ p' = [p EXCEPT !.state = "waiting"]
    /\ \A q \in Processes \ {p} : q' = q
```

The left-hand conjuncts (`p.state = "idle"`) are the **guard**. The primed assignments are the **transition**.

**The mental model:** An action is not just "do this." It is "when the world looks like this (guard), I am allowed to change it like that (transition)." If the guard is false, the action is disabled.

## Mental Model to Build

| TLA+             | PHP Equivalent                                                                   |
| ---------------- | -------------------------------------------------------------------------------- |
| `S` (a set)      | A PHP array of values                                                            |
| `\E x \in S : P` | `array_reduce($S, fn($acc, $x) => $acc                                           |                                 | $predicate($x), false)` |
| `\A x \in S : P` | `array_reduce($S, fn($acc, $x) => $acc && $predicate($x), true)`                 |
| `Cardinality(S)` | `count(array_unique($S))` for scalars; count of unique hashes for complex values |
| `{x \in S : P}`  | `array_filter($S, $predicate)`                                                   |
| `[x              | -> v]`                                                                           | Associative array: `['x' => v]` |
| `f[x]`           | `$f[$x]`                                                                         |
| Guard            | `\Closure(mixed $state): bool` evaluated before the transition                   |

## PHP/Pest Implementation Layer

### 1. `src/Support/SetOperations.php`

A utility class with static methods mirroring TLA+ set operators:

```php
final class SetOperations
{
    public static function exists(array $set, \Closure $predicate): bool {
        foreach ($set as $item) {
            if ($predicate($item)) return true;
        }
        return false;
    }

    public static function forall(array $set, \Closure $predicate): bool {
        foreach ($set as $item) {
            if (!$predicate($item)) return false;
        }
        return true;
    }

    public static function cardinality(array $set): int {
        return count(array_unique(array_map(fn($v) => is_array($v) || is_object($v) ? serialize($v) : $v, $set)));
    }

    public static function filter(array $set, \Closure $predicate): array {
        return array_values(array_filter($set, $predicate));
    }
}
```

### 2. Guarded Actions in `src/Engine/ModelChecker.php`

Extend `registerAction` to accept an optional guard:

```php
public function registerAction(string $name, callable $transition, ?\Closure $guard = null): void {
    $this->actions[$name] = ['transition' => $transition, 'guard' => $guard ?? fn(): bool => true];
}
```

`invokeAction` checks the guard before running the transition:

```php
public function invokeAction(string $name, mixed $state, mixed ...$arguments): mixed {
    $entry = $this->actions[$name] ?? null;
    if (!$entry) throw new \InvalidArgumentException("Unknown action $name");
    if (!($entry['guard'])($state)) throw new \DomainError("Action $name is disabled in this state");
    return ($entry['transition'])($state, ...$arguments);
}
```

### 3. Pre-conditions and Post-conditions

Add `registerPrecondition($name, $predicate)` and `registerPostcondition($name, $predicate)` to `ModelChecker`. Evaluate pre-condition before the action; evaluate post-condition after. Throw `PreconditionViolationException` or `PostconditionViolationException` if either fails.

### 4. Pest Tests for Set Operators

Write Pest tests asserting:

- `exists([1,2,3], fn($x) => $x > 2)` is `true`
- `forall([2,4,6], fn($x) => $x % 2 === 0)` is `true`
- `cardinality(['a','b','a'])` is `2`
- `filter([1,2,3,4], fn($x) => $x > 2)` is `[3,4]`

## File Checklist

- [ ] `src/Support/SetOperations.php` (new)
- [ ] `src/Engine/ModelChecker.php` (extend with guards, pre/post-conditions)
- [ ] `src/Engine/StateSpaceExplorer.php` (respect guards when choosing actions)
- [ ] `tests/SetOperationsTest.php` (new Pest test)
- [ ] `tests/GuardedActionTest.php` (new Pest test)

## Mini-Project: Dining Philosophers Guard

**Spec:**

- Philosophers are a set: `['P1', 'P2', 'P3']`.
- Forks are a set: `['F1', 'F2', 'F3']`.
- State: `['forks' => ['F1' => null, 'F2' => null, 'F3' => null]]` where `null` means available.
- Action `pickup(p, f)` guard: `\E f \in Forks : forks[f] = null` (fork is free).
- Transition: set `forks[f] = p`.
- Invariant (post-condition): `\A f1, f2 \in Forks : f1 != f2 => forks[f1] != forks[f2]` (no two forks held by same philosopher — actually simpler: no fork is held by two philosophers, which is trivially true since a fork has one owner; better invariant: `\A p \in Philosophers : Cardinality({f \in Forks : forks[f] = p}) <= 1` — a philosopher holds at most one fork).

**Pest test sketch:**

```php
test('no fork is held by two philosophers', function () {
    $checker = new ModelChecker(new StateHasher());
    $checker->registerAction('pickup', fn(array $s, string $p, string $f) => [
        'forks' => array_merge($s['forks'], [$f => $p]),
    ], fn(array $s, string $f): bool => $s['forks'][$f] === null);

    $state = ['forks' => ['F1' => null, 'F2' => null]];

    $result = $checker->invokeAction('pickup', $state, 'P1', 'F1');
    expect($result['forks']['F1'])->toBe('P1');

    expect(fn() => $checker->invokeAction('pickup', $result, 'P2', 'F1'))
        ->toThrow(\DomainError::class, 'Action pickup is disabled');
});
```

## Mastery Checkpoint

> "I can translate `\E`, `\A`, `Cardinality`, and set-filtering into PHP array operations, and I understand that a TLA+ action is a guarded transition: the guard determines whether the action may fire, and the transition computes the successor state."
