<?php

declare(strict_types=1);

namespace TlaPlusPhp\Engine;

enum CheckStatus: string
{
    case Verified = 'verified';
    case Bounded = 'bounded';
    case Violated = 'violated';
}
