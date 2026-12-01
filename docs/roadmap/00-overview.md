# tla-plus-php — Learning & Development Roadmap

## Overview

This roadmap is two things at once:

1. **A software architecture blueprint** — the order in which you should build the package's features.
2. **A self-study curriculum for mastering TLA+** — each phase teaches you one core TLA+ concept by forcing you to implement it in PHP.

Work through the phases **in order**. Do not start Phase N until you can explain the Phase N-1 concept in your own words _and_ the corresponding implementation passes its own Pest tests.

## Directory Layout

```
docs/roadmap/
├── 00-overview.md            # This file — how to use the roadmap
├── 01-phase1-foundations.md  # State, transitions, prime operator
├── 02-phase2-operators.md    # Set theory, quantifiers, guards
├── 03-phase3-exploration.md  # BFS/DFS, dedup, invariants, TLC
├── 04-phase4-temporal.md     # Safety, liveness, fairness, lassos
└── 05-phase5-dx.md           # Pest DSL, Arazzo export, CLI
```

Source code lives under `src/` and `plugins/pest-plugin-tla/` as described in `composer.json` and `README.md`.

## How to Use Each Phase

Every phase document follows the same structure:

| Section                           | Purpose                                                           |
| --------------------------------- | ----------------------------------------------------------------- |
| **Core TLA+ Concept**             | The formal-methods idea you are learning this phase.              |
| **Mental Model**                  | The intuition you should walk away with.                          |
| **PHP/Pest Implementation Layer** | What code to write in the package.                                |
| **File Checklist**                | Exact files to create or modify.                                  |
| **Mini-Project**                  | A concrete TLA+ spec to implement and verify.                     |
| **Mastery Checkpoint**            | One sentence you must be able to truthfully say before moving on. |

## Recommended Workflow

1. Read the **Core TLA+ Concept** and sketch the spec in pseudocode (or actual TLA+/PlusCal if you have the toolbox).
2. Write a **failing Pest test** describing the expected behavior.
3. Implement the **PHP/Pest Implementation Layer**.
4. Run your **Mini-Project** spec; confirm the trace or violation matches your TLA+ intuition.
5. Write down one sentence explaining _why_ the PHP feature behaves the way TLA+ predicts — that sentence is your mastery checkpoint.
6. Only then proceed to the next phase.

## Phase Summary Table

| Phase | TLA+ Concept                                                      | PHP Layer                                                                                    | Key Deliverable                        |
| ----- | ----------------------------------------------------------------- | -------------------------------------------------------------------------------------------- | -------------------------------------- |
| 1     | `Init`, `Next`, `x'`                                              | `State`, `StateSpaceExplorer` (random), `SeededRandomizer`, Trace                            | Reproducible random walks              |
| 2     | `\E`, `\A`, `Cardinality`, `{x \in S : P}`, guards                | `Predicate`, `exists()`/`forall()`, guarded actions                                          | Guarded transitions + set logic        |
| 3     | BFS state graph, visited set, invariant violation, counterexample | `ModelChecker`, `exploreBFS()`, `StateHasher`, `InvariantViolationException`                 | Exhaustive finite-state model checking |
| 4     | `□`, `◇`, `□◇`, fairness, liveness/lassos                         | `LivenessTracker`, `weakFairness`/`strongFairness`, cycle detection                          | Safety vs. liveness verification       |
| 5     | DSL ergonomics, trace as artifact                                 | Pest plugin (`modelCheck`, `invariant`, `action`), `ArazzoExporter`, TLC-style trace printer | Fluent Pest DSL + Arazzo export        |

## Suggested Order of Execution

1. **Finish Phase 1 & 2 together** — the prime-operator simulation and guard/set operators are two halves of the same action design.
2. **Phase 3** — this is the biggest lift; it turns your random explorer into a real model checker.
3. **Phase 4** — layer liveness on top of the BFS/dedup engine from Phase 3.
4. **Phase 5** — wrap everything in the Pest DSL once the engine is solid.

## Definition of Done

When you finish all five phases:

- `tla-plus-php` is a functioning, Pest-integrated model checker.
- You have rebuilt the core mechanics of TLC in PHP.
- You can read any TLA+ spec and mentally translate it into PHP closures, sets, guards, and invariants.
