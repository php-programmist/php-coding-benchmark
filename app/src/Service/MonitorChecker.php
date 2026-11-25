<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Incident;
use App\Entity\Monitor;
use App\Event\IncidentClosedEvent;
use App\Event\IncidentOpenedEvent;
use App\Repository\IncidentRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpClientException;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class MonitorChecker
{
    private const int TIMEOUT_SECONDS = 10;

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly EntityManagerInterface $entityManager,
        private readonly IncidentRepository $incidentRepository,
        private readonly EventDispatcherInterface $eventDispatcher,
        private readonly ClockInterface $clock,
    ) {
    }

    public function check(Monitor $monitor): void
    {
        [$healthy, $error] = $this->probe($monitor);

        $openIncident = $this->incidentRepository->findOpenByMonitor($monitor);

        if (!$healthy && null === $openIncident) {
            $incident = new Incident($monitor, $error, $this->clock->now());
            $this->entityManager->persist($incident);
            $this->entityManager->flush();
            $this->eventDispatcher->dispatch(new IncidentOpenedEvent($incident));

            return;
        }

        if ($healthy && null !== $openIncident) {
            $openIncident->close($this->clock->now());
            $this->entityManager->flush();
            $this->eventDispatcher->dispatch(new IncidentClosedEvent($openIncident));
        }
    }

    /**
     * @return array{bool, ?string}
     */
    private function probe(Monitor $monitor): array
    {
        try {
            $response = $this->httpClient->request('GET', $monitor->getUrl(), [
                'timeout' => self::TIMEOUT_SECONDS,
            ]);
            $statusCode = $response->getStatusCode();
        } catch (HttpClientException $exception) {
            return [false, $exception->getMessage()];
        }

        if ($statusCode >= 200 && $statusCode < 400) {
            return [true, null];
        }

        return [false, \sprintf('HTTP %d', $statusCode)];
    }
}
