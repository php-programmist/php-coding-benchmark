<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\User;
use App\Entity\Webhook;
use App\Repository\WebhookRepository;
use Doctrine\ORM\EntityManagerInterface;

final class WebhookRemover
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly WebhookRepository $webhookRepository,
    ) {
    }

    public function removeAllForUser(User $user): void
    {
        $webhooks = $this->webhookRepository->findBy(['user' => $user]);

        foreach ($webhooks as $webhook) {
            if (!$webhook instanceof Webhook) {
                continue;
            }

            $this->entityManager->remove($webhook);
        }

        $this->entityManager->flush();
    }
}
