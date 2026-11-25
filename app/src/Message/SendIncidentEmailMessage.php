<?php

declare(strict_types=1);

namespace App\Message;

use App\Model\Enum\IncidentEmailKind;

final class SendIncidentEmailMessage
{
    public function __construct(
        public readonly string $incidentUuid,
        public readonly IncidentEmailKind $kind,
    ) {
    }
}
