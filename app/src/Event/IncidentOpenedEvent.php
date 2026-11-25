<?php

declare(strict_types=1);

namespace App\Event;

use App\Entity\Incident;

final class IncidentOpenedEvent
{
    public function __construct(
        public readonly Incident $incident,
    ) {
    }
}
