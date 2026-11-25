<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Monitor;
use App\Entity\User;
use App\Repository\MonitorRepository;
use Doctrine\ORM\EntityManagerInterface;

final class MonitorRemover
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly MonitorRepository $monitorRepository,
    ) {
    }

    public function remove(Monitor $monitor): void
    {
        foreach ($monitor->getIncidents() as $incident) {
            $this->entityManager->remove($incident);
        }

        $this->entityManager->remove($monitor);
        $this->entityManager->flush();
    }

    public function removeAllForUser(User $user): void
    {
        foreach ($this->monitorRepository->findAllForUserIncludingDeleted($user) as $monitor) {
            $this->remove($monitor);
        }
    }
}
