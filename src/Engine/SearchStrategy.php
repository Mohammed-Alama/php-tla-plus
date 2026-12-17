<?php

declare(strict_types=1);

namespace TlaPlusPhp\Engine;

enum SearchStrategy: string
{
    case Bfs = 'bfs';
    case Dfs = 'dfs';
    case Simulation = 'simulation';
}
