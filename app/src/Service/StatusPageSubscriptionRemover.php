<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\StatusPageSubscription;
use App\Entity\User;
use App\Repository\StatusPageSubscriptionRepository;
use Doctrine\ORM\EntityManagerInterface;

final class StatusPageSubscriptionRemover
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly StatusPageSubscriptionRepository $statusPageSubscriptionRepository,
    ) {
    }

    public function removeAllForUser(User $user): void
    {
        $subscriptions = $this->statusPageSubscriptionRepository->findBy(['user' => $user]);

        foreach ($subscriptions as $subscription) {
            if (!$subscription instanceof StatusPageSubscription) {
                continue;
            }

            $this->entityManager->remove($subscription);
        }

        $this->entityManager->flush();
    }
}
