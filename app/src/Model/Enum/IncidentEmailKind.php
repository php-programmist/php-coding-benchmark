<?php

declare(strict_types=1);

namespace App\Model\Enum;

enum IncidentEmailKind: string
{
    case Opened = 'opened';
    case Closed = 'closed';
}
