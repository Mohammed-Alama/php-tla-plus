# tla-plus-php v0.1.0-alpha.1 — Design Specification

> **Ubiquitous Language & Decisions:** See [CONTEXT.md](../../../CONTEXT.md) for canonical domain terms and [docs/adr/](../../adr/) (`0001`–`0003`) for architectural trade-offs.

---

## 1. Overview & Release Goal

`tla-plus-php` `v0.1.0-alpha.1` is a public Packagist pre-release of a pure-PHP, TLC-inspired safety model checker with optional Pest integration.

A PHP developer can install the package, declare a **Specification** describing a concurrent workflow, state machine, or protocol, run **ModelChecker** verification in Pest, PHPUnit, or standalone PHP, and immediately receive either proof of safety across all reachable states (`Verified`) or a minimal, deterministic **Counterexample** **Trace**.

### In Scope for `v0.1.0-alpha.1`

- Immutable fluent **Specification** builder (`init` / `initStates`, guarded & parameterized **Actions** via `over`, **Invariants**, two-state **Action Properties**, **State Constraints**, **State View**, **Deadlock** configuration / `terminal()` predicates).
- **ModelChecker** engine supporting **BFS** (default, shortest counterexamples), **DFS**, and seeded **Simulation** (`SeededRandomizer`), plus `findWitness()` reachability search and deterministic `replay()`.
- Content-based SHA-256 **State** hashing (`StateHasher`) for scalars, floats, associative/list arrays, enums, `DateTimeInterface`, immutable objects/DTOs, and immutable `Set` value objects, with circular-reference detection and in-place state-mutation detection.
- Static TLA+ set/quantifier helpers (`Sets`: `exists`, `forall`, `cardinality`, `filter`, `union`, `intersect`, `diff`, `isSubset`, `cartesianProduct`) and immutable `Set` value object.
- **CheckResult** (`Verified`, `Bounded`, `Violated`), per-action firing coverage (`actionCoverage()`, `unfiredActions()`), parent-pointer shortest-path **Trace** reconstruction, and TLC-style `TracePrinter` output with field diffs.
- Optional Pest integration (`expect($spec)->toVerify()`, `toReach()`, `toViolateInvariant()`, `toViolateActionProperty()`, `toDeadlock()`) with zero runtime dependencies.
- Release quality bar: Pest test suite (unit + classic TLA+ integration specs), PHPStan level 8, Laravel Pint, GitHub Actions CI across PHP `8.2`, `8.3`, and `8.4`, and updated [README.md](../../../README.md).

### Explicitly Deferred Past `v0.1.0-alpha.1`

- Temporal logic (`◇`, `□◇`), Weak/Strong Fairness, and SCC/lasso liveness verification (`v0.2.0-alpha`).
- Arazzo 1.0 workflow exporter (`v0.2.0`+ or separate package).
- Java `tlc.jar` CLI wrapper (`TlcWrapperCommand`) — deferred per [ADR-0002](../../adr/0002-defer-java-tlc-wrapper.md).
- Parallel multi-process state exploration workers.
- Native `.tla` / PlusCal text file parsing.

---

## 2. Package Layout & Cleanup

Single PSR-4 namespace tree (`TlaPlusPhp\` mapped to `src/`):

```text
src/
├── Specification/
│   ├── Specification.php
│   └── ActionDefinition.php
├── Engine/
│   ├── ModelChecker.php
│   ├── SearchStrategy.php          # enum: Bfs, Dfs, Simulation
│   ├── CheckOptions.php
│   ├── CheckStatus.php             # enum: Verified, Bounded, Violated
│   ├── CheckResult.php
│   ├── WitnessResult.php
│   ├── SeededRandomizer.php
│   └── Internal/
│       ├── BfsEngine.php
│       ├── DfsEngine.php
│       ├── SimulationEngine.php
│       └── TransitionEvaluator.php
├── Trace/
│   ├── Step.php
│   ├── Trace.php
│   ├── ViolationKind.php           # enum: InvariantViolation, ActionPropertyViolation, Deadlock, ExecutionError
│   ├── Counterexample.php
│   └── TracePrinter.php
├── Exception/
│   ├── TlaException.php            # marker interface extending \Throwable
│   ├── VerificationFailedException.php
│   ├── InvariantViolationException.php
│   ├── ActionPropertyViolationException.php
│   ├── DeadlockException.php
│   ├── StateMutationException.php
│   └── UnhashableStateException.php
├── Support/
│   ├── StateHasher.php
│   ├── Set.php
│   └── Sets.php
└── Pest/
    ├── Autoload.php
    └── PestIntegration.php
```

### Legacy Scaffold Cleanup (Executed During Implementation)

- Remove `src/Console/TlcWrapperCommand.php` (removes `symfony/console` dependency; see [ADR-0002](../../adr/0002-defer-java-tlc-wrapper.md)).
- Remove `plugins/pest-plugin-tla/` (replaced by `src/Pest/`; see [ADR-0003](../../adr/0003-stateless-specification-builder.md)).
- Remove `php-tla-plus-fix.patch`.
- Retain `docs/roadmap/` as reference material for future phases (`v0.2.0`+).

---

## 3. Specification API (`TlaPlusPhp\Specification\Specification`)

`Specification` is an immutable fluent builder: every configuration method clones `$this`, updates the cloned copy, and returns the new instance so shared base specifications can be extended safely across tests.

### Builder Methods

- `Specification::define(): self` — creates an empty specification (`allowDeadlock` defaults to `false`).
- `init(mixed $state): self` — appends a single initial **State**.
- `initStates(iterable $states): self` — appends multiple initial **States**.
- `action(string $name, \Closure $transition, ?\Closure $guard = null, array|\Closure|null $over = null): self`
  - **Unparameterized (`$over === null`)**: invokes `$guard($state)` (if provided) and `$transition($state)`. Recorded step arguments: `[]`.
  - **Parameterized (`$over` is `array` or `\Closure(mixed $state): iterable`)**: iterates each domain value `$arg` in `$over` (calling `$over($state)` if it is a `Closure`), invokes `$guard($state, $arg)` (if provided) and `$transition($state, $arg)`, and records step arguments `[$arg]`. Domain values are **never** auto-splatted when passing to guards or transitions (multi-value parameters are passed as a single tuple/array/DTO `$arg`), eliminating ambiguity when domain elements are themselves arrays.
- `invariant(string $name, \Closure $predicate): self` — state predicate `fn (mixed $state): bool`.
- `actionProperty(string $name, \Closure $predicate): self` — two-state transition predicate `fn (mixed $before, mixed $after, string $action, array $args): bool`.
- `constraint(string $name, \Closure $predicate): self` — **State Constraint** predicate `fn (mixed $state): bool` that prunes out-of-bounds states without failing verification.
- `view(\Closure $projector): self` — sets the **State View** projector `fn (mixed $state): mixed` (last call wins if called more than once).
- `allowDeadlock(bool $allow = true): self` — disables deadlock violation reporting when `true`.
- `terminal(\Closure $predicate): self` — registers a terminal-state predicate `fn (mixed $state): bool`. Multiple `terminal()` calls combine with logical OR: a state is terminal if any registered terminal predicate returns `true`.

### Validation Rules

- Empty or whitespace-only names for `action()`, `invariant()`, `actionProperty()`, or `constraint()` throw `\InvalidArgumentException`.
- Duplicate names within the same category (`actions`, `invariants`, `actionProperties`, or `constraints`) throw `\InvalidArgumentException`.
- Invoking `ModelChecker::check()`, `verify()`, `findWitness()`, or `replay()` (without an explicit initial state) on a **Specification** with zero initial states throws `\InvalidArgumentException`.

---

## 4. State Representation, Immutability & Hashing

### Supported State Values

**States** may be associative arrays, lists, scalars, PHP `UnitEnum`/`BackedEnum`, `DateTimeInterface`, immutable objects/DTOs, and `Set` instances.

### `StateHasher` (`TlaPlusPhp\Support\StateHasher`)

Produces deterministic SHA-256 digests (`hash(mixed $state): string`) over a canonical typed serialization (`serialize(mixed $state): string`):

| Value Type | Canonical Encoding | Notes |
| --- | --- | --- |
| `null` | `N` | |
| `bool` | `B1` / `B0` | |
| `int` | `I{n}` | |
| `float` | `DNAN` / `DINF` / `D-INF` / `D{%.17G}` | `-0.0` normalized to `0.0` before formatting |
| `string` | `S{strlen}:{bytes}` | Length-prefixed to prevent delimiter collisions |
| `array` | `A{count}:{k1}={v1},...` | Integer keys sorted numerically first, followed by string keys sorted lexicographically via `strcmp` |
| `Set` | `SET{count}:{h1},...` | Deduplicated element hashes sorted lexicographically (`Set::of(['A','B'])` === `Set::of(['B','A'])`) |
| `UnitEnum` | `E{class}::{name}` | Handled before generic object reflection |
| `DateTimeInterface` | `DT{class}:{Y-m-d\TH:i:s.uP}:{timezone}` | Handled before generic object reflection |
| Generic `object` | `O{class\|''}:{count}:P{prop}={val},...` | Uses `$object->toArray()` if defined; otherwise reflects all properties across the entire class hierarchy (`getParentClass()` loop for private parent properties), sorted by property name |

**Unhashable values & cycles:**
- `StateHasher` maintains an active `spl_object_id` recursion stack (pushed on object entry, popped on exit). Shared DAG object references hash identically across occurrences, whereas circular object references throw `UnhashableStateException`.
- Resources, `Closure` instances inside state, and nesting beyond `depthLimit` (default `64`) throw `UnhashableStateException` rather than silently producing a colliding sentinel hash.

### In-Place State Mutation Detection

When `detectMutation` is enabled (the default):
1. Before invoking an action transition on `$current`, if `$current` is an object or contains objects, `TransitionEvaluator` computes and saves `$beforeRawHash = $hasher->hash($current)`.
2. Immediately after invoking `$transition`, it recomputes `$hasher->hash($current)`.
3. If the hash changed, `ModelChecker` throws `StateMutationException`, identifying the mutating **Action** name rather than allowing previously visited graph nodes to become silently corrupted.

### `Set` & `Sets` (`TlaPlusPhp\Support`)

- **`Set`** (`final class Set implements \Countable, \IteratorAggregate`): immutable content-deduplicated set backed by `StateHasher`. Methods:
  - Constructors: `Set::empty()`, `Set::of(iterable $elements)`
  - Queries: `contains(mixed $element): bool`, `isEmpty(): bool`, `cardinality(): int`, `count(): int`, `isSubsetOf(self $other): bool`, `equals(self $other): bool`, `toArray(): array`, `getIterator(): \Traversable`
  - Operations (all return new `Set`): `add(mixed $element): self`, `remove(mixed $element): self`, `union(self $other): self`, `intersect(self $other): self`, `diff(self $other): self`, `filter(\Closure $predicate): self`, `map(\Closure $mapper): self`
  - Quantifiers: `exists(\Closure $predicate): bool`, `forall(\Closure $predicate): bool`
- **`Sets`** (`final class Sets`): static utility operations over plain PHP iterables/arrays using `StateHasher` equality for non-scalar elements:
  - `exists(iterable $set, \Closure $predicate): bool`
  - `forall(iterable $set, \Closure $predicate): bool`
  - `cardinality(iterable $set): int`
  - `filter(iterable $set, \Closure $predicate): array`
  - `union(iterable ...$sets): array`
  - `intersect(iterable $a, iterable $b): array`
  - `diff(iterable $a, iterable $b): array`
  - `isSubset(iterable $subset, iterable $superset): bool`
  - `cartesianProduct(iterable ...$sets): array` (returns list of tuples `list<mixed>`)

---

## 5. Model Checker Semantics & Strategies (`TlaPlusPhp\Engine\ModelChecker`)

### Construction & Options

Factory entry points:
- `ModelChecker::bfs(Specification $spec, ?CheckOptions $options = null): self` (default breadth-first search; guarantees shortest **Counterexample** and **Witness**)
- `ModelChecker::dfs(Specification $spec, ?CheckOptions $options = null): self`
- `ModelChecker::simulate(Specification $spec, ?int $seed = null, int $runs = 100, int $maxDepth = 100): self`

Immutable fluent option overrides (each returns a cloned `ModelChecker`):
- `maxDepth(int $maxDepth): self` (default `100`; must be `>= 0`)
- `maxStates(int $maxStates): self` (default `100_000`; must be `>= 1`)
- `withSeed(int $seed): self`
- `runs(int $runs): self` (default `100`; must be `>= 1`)
- `detectMutation(bool $enabled = true): self` (default `true`)

### Verification Methods

- `check(): CheckResult` — runs the configured strategy and returns `CheckResult` (`Verified`, `Bounded`, or `Violated`) without throwing for model violations.
- `verify(bool $exhaustive = false): CheckResult` — calls `check()`:
  - If `CheckStatus::Violated`, throws the matching `VerificationFailedException` subclass carrying the `CheckResult`, `Counterexample`, and formatted `TracePrinter` output in its message (`InvariantViolationException`, `ActionPropertyViolationException`, `DeadlockException`, or `VerificationFailedException` for `ExecutionError`).
  - If `exhaustive: true` and status is `CheckStatus::Bounded`, throws `VerificationFailedException` explaining that bounds (`maxDepth` / `maxStates` or `Simulation` strategy) prevented exhaustive proof.
  - Otherwise returns the `CheckResult`.
- `findWitness(\Closure $predicate): WitnessResult` — executes BFS (respecting constraints, view deduplication, `maxDepth`, and `maxStates`, without treating deadlocks as violations) looking for the earliest reachable **State** where `$predicate($state) === true`. Returns `WitnessResult` with `found(): bool`, `status(): CheckStatus` (`Verified` or `Bounded`), `trace(): ?Trace`, `distinctStates(): int`, `maxDepthReached(): int`.
- `replay(Trace|array $traceOrSteps, mixed $initialState = null): CheckResult` — deterministically replays a recorded `Trace` or explicit list of steps (`['action' => string, 'args' => array]` or `[string, array]`).
  - Initial state resolution: uses `$trace->initialState()` if given a `Trace` and `$initialState === null`; when given an `array` and `$initialState === null`, uses the single initial state of `$spec` (throwing `\InvalidArgumentException` if `$spec` does not have exactly one initial state).
  - Verifies initial constraints and invariants, then for each step resolves the named **Action**, verifies `$args` belongs to `$over` (when parameterized), checks the **Guard**, invokes transition (with mutation check), checks **State Constraints**, evaluates **Action Properties**, and checks **Invariants**. Any failure returns `CheckResult` with `CheckStatus::Violated` and the prefix **Trace** up to the failing step.

### Exact Transition Evaluation Pipeline (`TransitionEvaluator`)

1. **Initial States**:
   - Deduplicate initial states by `StateHasher::hash($view($s0))`.
   - Evaluate all **State Constraints** on `$s0`. If any fails, skip `$s0` (do not add to visited set or fail).
   - If `count($visited) >= $maxStates`, mark `$limitReached = true` and stop seeding further initial states.
   - Evaluate all **Invariants** on `$s0`. If any fail, immediately return `Violated` (`ViolationKind::InvariantViolation`) with a 0-step **Counterexample** starting at `$s0`.
   - Mark `$s0`'s view hash visited (`parentHash = null, step = null, depth = 0`) and enqueue.

2. **Node Expansion (`$current`, `$depth`)**:
   - If `$depth >= $maxDepth`, mark `$limitReached = true` and do not expand outgoing transitions from `$current` (never falsely report a **Deadlock** at the depth cap).
   - Initialize `$enabledCount = 0`.
   - For each registered `ActionDefinition` and each `$args` binding (`[[]]` when `$over === null`, or `[[$item]]` for every item in `$over` resolved against `$current`):
     1. Evaluate **Guard** (`$guard($current, ...$args)`). If `false`, continue.
     2. **Action** is enabled: increment `$enabledCount` and `$actionCoverage[$actionName]`.
     3. Invoke transition (`$transition($current, ...$args)`) and run in-place mutation check on `$current` if `detectMutation` is enabled.
     4. Evaluate **State Constraints** on `$next`. If any returns `false`, prune this transition and continue (the action *was* enabled, so `$enabledCount` remains incremented and no false deadlock triggers).
     5. Increment `$transitionsEvaluated`.
     6. Evaluate all **Action Properties** on `($current, $next, $actionName, $args)`. **Action Properties are always evaluated before visited-set deduplication**, ensuring transitions back to previously visited states are checked. If any fails, construct the **Trace** ending with `Step($actionName, $args, $current, $next)` and return `Violated` (`ViolationKind::ActionPropertyViolation`).
     7. Compute `$nextViewHash = $hasher->hash($view($next))` and check `$isVisited = isset($visited[$nextViewHash])`.
     8. Evaluate all **Invariants** on `$next` unless `$isVisited && !$spec->hasCustomView()` (under a custom `State View`, two states with identical view hashes can differ in unprojected fields inspected by an invariant). If any fails, construct the **Trace** ending with `Step($actionName, $args, $current, $next)` and return `Violated` (`ViolationKind::InvariantViolation`).
     9. If `!$isVisited`:
        - If `count($visited) < $maxStates`: record parent entry (`$visited[$nextViewHash] = ['parent' => $currentViewHash, 'step' => $step]`), update `$maxDepthReached = max($maxDepthReached, $depth + 1)`, and push `$next` to the BFS queue / DFS stack at `$depth + 1`.
        - Else: set `$limitReached = true` (do not add to visited or enqueue).

3. **Deadlock Check**:
   - After expanding all actions from `$current`: if `$enabledCount === 0` and `!$spec->allowsDeadlock()` and `!$spec->isTerminal($current)`, reconstruct the **Trace** to `$current` and return `Violated` (`ViolationKind::Deadlock`).

4. **Search Termination**:
   - When the BFS queue or DFS stack empties without violation: return `CheckStatus::Verified` if `!$limitReached`, or `CheckStatus::Bounded` if `$limitReached`.

5. **Simulation Strategy (`SearchStrategy::Simulation`)**:
   - Uses `SeededRandomizer` with `$options->seed` (generating a cryptographic seed when `null`, and exposing that resolved seed on `CheckResult` and `Counterexample` so every simulated bug can be replayed deterministically).
   - Executes up to `$runs` independent walks of up to `$maxDepth` steps: at each state, gathers all enabled, constraint-satisfying transitions, picks one uniformly via `SeededRandomizer::pick()`, checks **Action Properties** and **Invariants**, and triggers **Deadlock** if zero transitions are enabled (unless allowed/terminal).
   - Records coverage and distinct states seen across all runs. If no violation occurs across all `$runs`, returns `CheckStatus::Bounded` (never `Verified`, since simulation is non-exhaustive).

6. **Unhandled Exceptions in User Closures**:
   - Any unexpected `\Throwable` thrown by user callbacks (`over`, `guard`, `transition`, `constraint`, `invariant`, `actionProperty`, `view`, `terminal`) is caught and converted into `CheckResult` with `CheckStatus::Violated` (`ViolationKind::ExecutionError`), carrying the full **Trace** up to the step that threw (including a partial/failed step when failing during transition/property/invariant evaluation) and preserving the original `\Throwable` on `Counterexample::exception()` and `VerificationFailedException::getPrevious()`.
   - Engine contract errors (`StateMutationException`, `UnhashableStateException`) propagate directly without being swallowed into `ExecutionError`.

### `CheckResult` API

- `status(): CheckStatus` (`Verified`, `Bounded`, `Violated`)
- `passed(): bool` (`true` for `Verified` or `Bounded`)
- `isExhaustive(): bool` (`true` only for `Verified`)
- `isViolated(): bool` (`true` only for `Violated`)
- `counterexample(): ?Counterexample`
- `distinctStates(): int`
- `transitionsEvaluated(): int`
- `maxDepthReached(): int`
- `actionCoverage(): array<string, int>` (every registered action initialized to `0`)
- `unfiredActions(): list<string>`
- `seed(): ?int` (non-null for `Simulation`)

---

## 6. Traces, Counterexamples & Printer (`TlaPlusPhp\Trace`)

- **`Step`**: `readonly` value object containing `string $actionName`, `array $arguments`, `mixed $fromState`, `mixed $toState`. Includes helper `formatActionLabel(): string` rendering `enter('P1')` or `increment` (with readable scalar/array/object formatting for arguments).
- **`Trace`**: holds `mixed $initialState` and `list<Step> $steps`. Exposes `initialState()`, `steps()`, `finalState()`, `stepCount()`, `stateCount()`, and `states()` (`list<mixed>` from initial through final).
  - **BFS shortest-path reconstruction**: during BFS, each visited node stores only `{parentHash, ?Step}` plus its own hash; when a violation or witness is found, `Trace` is reconstructed by walking parent pointers back to `null` and reversing, producing a strictly linear shortest path rather than dumping all explored BFS branches.
- **`Counterexample`**: carries `ViolationKind $kind`, `Trace $trace`, `list<string> $violatedProperties`, `?\Throwable $exception`, `?int $seed`, and human-readable `summary(): string`.
- **`TracePrinter`**: formats `Trace` and `Counterexample` into clean TLA+-styled terminal output:
  - Violation header (kind, failing invariant / action property names or deadlock / exception class + message, simulation seed if applicable).
  - `INITIAL STATE:` formatted cleanly.
  - Numbered `STEP {k}: {actionLabel}` blocks showing concise changed-field diffs for associative arrays / object properties (`changed: key: old -> new`, `added`, `removed`) alongside the resulting state.

---

## 7. Optional Pest Integration (`TlaPlusPhp\Pest`)

`composer.json` registers `src/Pest/Autoload.php` in `autoload.files`. `Autoload.php` checks `class_exists(\Pest\Expectation::class)` before invoking `PestIntegration::register()`, making it a safe no-op for PHPUnit-only or non-test PHP applications. Do **not** additionally gate on `function_exists('expect')`: Composer's `autoload_files.php` topological ordering can load a zero-dependency package's file before `pestphp/pest/src/Functions.php`, while PSR-4 autoloading makes `\Pest\Expectation` available immediately.

### Custom Expectations on `Specification`

- `expect($spec)->toVerify(?int $maxDepth = null, ?int $maxStates = null, bool $exhaustive = false, ?SearchStrategy $strategy = null, ?int $seed = null)`
- `expect($spec)->toReach(\Closure $predicate, ?int $maxDepth = null, ?int $maxStates = null)`
- `expect($spec)->toViolateInvariant(string $name, ?int $maxDepth = null, ?int $maxStates = null)`
- `expect($spec)->toViolateActionProperty(string $name, ?int $maxDepth = null, ?int $maxStates = null)`
- `expect($spec)->toDeadlock(?int $maxDepth = null, ?int $maxStates = null)`

Each expectation increments PHPUnit's assertion count via `Assert::assertTrue(true)` on pass and calls `Assert::fail(...)` containing the formatted `TracePrinter` output on failure (or a clear diagnostic message if an expected violation did not occur).

---

## 8. Packaging, Quality Gates & Verification Plan

### `composer.json`

- `"require"`: `{ "php": "^8.2" }` (zero third-party runtime dependencies).
- `"require-dev"`: `pestphp/pest` (`^3.0|^4.0`), `phpstan/phpstan` (`^2.0`), `laravel/pint` (`^1.0`).
- `"suggest"`: `{ "pestphp/pest": "Required to use the built-in Pest expectation helpers (expect($spec)->toVerify())." }`.
- `"authors"`: `[{ "name": "Mohammed Alama" }]` (placeholder email omitted).
- `"autoload"`: PSR-4 `"TlaPlusPhp\\": "src/"` + `"files": ["src/Pest/Autoload.php"]`.
- `"config"`: enable `"pestphp/pest-plugin": true` under `"allow-plugins"`.

### Static Analysis, Formatting & CI

- `phpstan.neon`: PHPStan level `8` scanning `src` and `tests` (with `tests` excluded from strict Pest dynamic `$this` closure false-positives only where necessary, keeping `src/` 100% strict level 8).
- `pint.json`: Laravel Pint (`per` / `psr12` clean PHP preset).
- `phpunit.xml`: configured for Pest test discovery under `tests/`.
- `.github/workflows/ci.yml`: matrix over PHP `8.2`, `8.3`, and `8.4`, running `composer validate --strict`, Pint `--test`, PHPStan, and Pest.

### Test Suite Plan

**Unit tests (`tests/Unit/`):**
- `StateHasherTest`: scalars, `-0.0`/`NAN`/`INF`, key-order-independent assoc arrays, order-sensitive lists, integer vs string key sorting, `UnitEnum`/`BackedEnum`, `DateTimeInterface`, objects (`toArray()` + private inherited properties), `Set`, shared DAG references vs circular-reference `UnhashableStateException`, resources/`Closure` rejection.
- `SetTest` & `SetsTest`: immutability, deduplication of nested arrays/objects/enums, set algebra (`union`, `intersect`, `diff`, `isSubsetOf`, `equals`), quantifiers (`exists`, `forall`), `cartesianProduct`.
- `SeededRandomizerTest`: determinism across identical seeds, edge bounds (`$min === $max`, large ranges), `pick` empty throws, `shuffle` preserves elements deterministically.
- `SpecificationTest`: immutability on clone, validation errors (empty names, duplicate names, zero init states), parameterized `over` static array + state-dependent closure, no auto-splatting array items.
- `ModelCheckerTest`:
  - BFS vs DFS status (`Verified` vs `Bounded`), `maxDepth` boundary does not trigger false deadlock, `maxStates` bound handling.
  - `check()` non-throwing vs `verify()` throwing typed exceptions (`InvariantViolationException`, `ActionPropertyViolationException`, `DeadlockException`, `VerificationFailedException`).
  - Action properties checked even on back-edges to previously visited states.
  - Constraints pruning states without treating pruning as deadlock or invariant failure.
  - Custom `view` deduplication + still evaluating invariants when `view` projects away checked fields.
  - Action coverage (`actionCoverage()`, `unfiredActions()`).
  - Simulation seed reproducibility and `Bounded` status.
  - In-place object mutation throwing `StateMutationException`.
  - Unexpected `\Throwable` inside user callbacks captured into `ViolationKind::ExecutionError` with full trace and `$previous`.
  - `replay()` on recorded `Trace` and step arrays, catching guard/invariant/action-property mismatches.
  - `findWitness()` shortest path + not-found `Verified`/`Bounded` handling.
- `TracePrinterTest`: formatting for invariant violations, action property violations, deadlocks, execution errors, simulation seeds, and state diffs.
- `PestExpectationsTest`: `toVerify`, `toReach`, `toViolateInvariant`, `toViolateActionProperty`, `toDeadlock` (passing and failing behavior).

**Integration specs (`tests/Integration/`):**
1. **Bounded Counter**: safe variant (`Verified`) + unsafe variant violating invariant at exact shortest depth.
2. **Two-Process Mutual Exclusion (Mutex)**: parameterized `\E p \in ['P1', 'P2']` verifying mutual exclusion across all reachable states (`Verified`) and catching an unsafe `enter` guard (`Violated` shortest counterexample).
3. **Die Hard 3L / 5L Water Jugs**: `findWitness` / `toReach` locating the shortest 6-step path reaching `big === 4`.
4. **Bank Account Transfer / Double-Spend**: catches race/overdraft bug without atomic guard (`Violated` with shortest counterexample + seed replay), verifies fixed spec (`Verified`) including monotonic total-balance `actionProperty`.
5. **Order Workflow**: exercises `terminal()` end states (`delivered`, `cancelled`) to prove valid completion passes deadlock checking while an unfinished stuck state triggers `DeadlockException`.
