---
status: accepted
---

# Zero Runtime Dependencies with Optional Pest Integration

The core model-checking engine requires only PHP `^8.2` with zero packages in Composer's `require` section, while Pest (`^3.0|^4.0`) lives in `require-dev` and `suggest` and registers its expectations conditionally only when Pest is installed.

## Considered Options

- **Require Pest and Symfony Console at runtime** (previous `composer.json`): forced test-runner and CLI dependencies onto every consumer and locked downstream apps to specific Pest major versions.
- **Separate core and Pest plugin repositories**: clean isolation, but splits maintenance and installation friction too early for an alpha release.
- **Zero-dependency core with conditional Pest registration (chosen)**: works identically in Pest, PHPUnit, and standalone PHP scripts without version conflicts.

## Consequences

- `src/Pest/Autoload.php` must guard all Pest API calls behind `class_exists` / `function_exists` checks so non-Pest consumers never fail during Composer autoloading.
- Future CLI commands (if reintroduced) must treat `symfony/console` as optional or live in a companion package.
