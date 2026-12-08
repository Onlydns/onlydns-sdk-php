<?php

declare(strict_types=1);

namespace OnlyDNS\Models;

enum StatsStep: string
{
    case STEP_1M = '1m';
    case STEP_5M = '5m';
    case STEP_15M = '15m';
    case STEP_1H = '1h';
    case STEP_1D = '1d';
}
