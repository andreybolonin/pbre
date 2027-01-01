<?php

declare(strict_types=1);

namespace Pbre;

enum Strategy: string
{
    case FirstMatch = 'first_match';
    case HighestPriority = 'highest_priority';
    case AllMatches = 'all_matches';
    case Unique = 'unique';
    case Collect = 'collect';
}
