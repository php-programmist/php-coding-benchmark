<?php

declare(strict_types=1);

namespace App\Tests\Hidden\T4;

use App\Model\Checker\IncidentManagerInterface;
use App\Model\Checker\IncidentOpenRequest;
use App\Model\Checker\MonitorCheckState;
use App\Model\Checker\OpenIncident;

final class RecordingIncidentManager implements IncidentManagerInterface
{
    /** @var list<OpenIncident> */
    public array $openIncidentsToReturn = [];

    /** @var list<IncidentOpenRequest> */
    public array $openRequests = [];

    /** @var list<OpenIncident> */
    public array $openedIncidents = [];

    /** @var list<list<OpenIncident>> */
    public array $closedBatches = [];

    /**
     * @return list<OpenIncident>
     */
    public function getOpenIncidents(MonitorCheckState $monitor): array
    {
        return $this->openIncidentsToReturn;
    }

    public function openIncident(MonitorCheckState $monitor, IncidentOpenRequest $request): OpenIncident
    {
        $this->openRequests[] = $request;

        $incident = new OpenIncident(new \DateTimeImmutable('2025-01-01T12:00:00Z'), $request->unknownResult);
        $this->openedIncidents[] = $incident;

        return $incident;
    }

    /**
     * @param list<OpenIncident> $incidents
     */
    public function closeIncidents(array $incidents, bool $incompleteSuccess = false): void
    {
        $this->closedBatches[] = $incidents;
    }
}
