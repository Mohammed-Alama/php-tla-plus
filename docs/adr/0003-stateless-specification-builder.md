---
status: accepted
---

# Stateless Immutable Specification Builder Over Global Pest DSL Singletons

Users define systems through an immutable fluent `Specification` builder everywhere (plain PHP, PHPUnit, and Pest), paired with thin Pest expectations (`expect($spec)->toVerify()`) rather than global `action()` / `invariant()` helper functions backed by static singleton state.

## Considered Options

- **Global Pest helper functions (`modelCheck()`, `action()`, `invariant()`)**: shorter in toy examples, but relied on a static singleton (`Helpers::$modelChecker`) that leaked actions and invariants across tests and diverged between Pest and PHPUnit usage.
- **Immutable fluent `Specification` builder (chosen)**: zero global state, safe to share and derive base specifications across tests, full IDE autocompletion, and identical code across Pest and PHPUnit.

## Consequences

- The separate `plugins/pest-plugin-tla/` directory and global `action()`/`invariant()` helpers will be replaced by `src/Pest/` expectations built directly on `Specification`.
- Every fluent method on `Specification` returns a cloned instance so extending a shared base specification in one test never mutates another test.
