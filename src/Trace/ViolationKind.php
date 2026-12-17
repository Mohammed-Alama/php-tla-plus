<?php

declare(strict_types=1);

namespace TlaPlusPhp\Trace;

enum ViolationKind: string
{
    case InvariantViolation = 'invariant_violation';
    case ActionPropertyViolation = 'action_property_violation';
    case Deadlock = 'deadlock';
    case ExecutionError = 'execution_error';
}
