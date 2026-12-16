# TLA+ Model Checking

A formal verification context for declaring finite-state systems and exhaustively checking safety properties across all reachable behaviors.

## Language

### System Definition

**Specification**:
A complete formal declaration of a system's initial states, actions, safety properties, state constraints, and state view.
_Avoid_: Model, Schema, Blueprint

**State**:
An immutable snapshot assigning values to every system variable at a single instant in time. Two states with identical values under the active state view are the same state.
_Avoid_: Snapshot, Context, Payload

**Action**:
A named guarded transition—optionally parameterized over a domain of values—describing how the system may move from a current state to one or more successor states.
_Avoid_: Command, Event, Handler, Step

**Guard**:
A boolean precondition on a state (and optional action parameter) that determines whether an action is enabled in that state.
_Avoid_: Filter, Check, Precondition

**State Constraint**:
A predicate that bounds exploration by pruning states outside the region of interest without treating them as violations.
_Avoid_: Invariant, Limit, Guard

**State View**:
An optional projection of a state that defines which variable values determine state equivalence during deduplication.
_Avoid_: Hash Key, Projection, Fingerprint

### Safety Properties

**Invariant**:
A state predicate that must hold in every reachable state, including every initial state.
_Avoid_: Assertion, Rule, Postcondition

**Action Property**:
A two-state predicate over a `(before, after)` state pair that must hold on every enabled transition, even when the successor state has already been visited.
_Avoid_: Transition Invariant, Step Rule, Postcondition

**Deadlock**:
A reachable non-terminal state in which no action is enabled. Treated as a safety violation unless explicitly permitted by the specification.
_Avoid_: Stall, Hang, Cycle

### Verification & Outcomes

**Model Checker**:
The verification engine that explores a specification's reachable state space using a configured search strategy (breadth-first, depth-first, or seeded simulation) to verify safety properties or locate witnesses.
_Avoid_: Explorer, Runner, Executor

**Check Result**:
The structured outcome of a model-checking run: its status (`Verified`, `Bounded`, or `Violated`), exploration statistics, per-action firing coverage, and an optional counterexample.
_Avoid_: Report, Summary, Output

**Trace**:
A linear sequence of states connected by labeled action transitions, starting from an initial state.
_Avoid_: Log, History, State Graph

**Counterexample**:
A failing trace paired with the exact reason verification failed: violated invariants, a violated action property, a deadlock, or an unhandled error raised while evaluating the specification.
_Avoid_: Error Trace, Failure Log

**Witness**:
A trace proving that a state satisfying a target reachability predicate is reachable from an initial state.
_Avoid_: Proof, Positive Trace
