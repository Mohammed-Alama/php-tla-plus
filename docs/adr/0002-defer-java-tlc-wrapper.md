---
status: accepted
---

# Defer Java TLC Wrapper Out of v0.1.0-alpha

We are removing `TlcWrapperCommand` from the `v0.1.0-alpha` scope so the release focuses exclusively on the native in-memory PHP model checker and testing integration.

## Considered Options

- **Fix and ship `TlcWrapperCommand` in alpha**: required fixing `tla2tools.jar` download/classpath invocation, implementing non-blocking process streaming, shipping a `bin/` executable, and maintaining a JVM + `symfony/console` surface alongside a brand-new PHP engine.
- **Defer to a later milestone or companion package (chosen)**: keeps `v0.1.0-alpha` focused, dependency-free, and fast to stabilize.

## Consequences

- `src/Console/TlcWrapperCommand.php` will be removed during alpha implementation; Java TLC interoperability can be reintroduced cleanly after the native engine and API settle.
