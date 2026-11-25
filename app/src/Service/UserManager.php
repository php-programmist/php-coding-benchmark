<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\NotificationSetting;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class UserManager
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly MonitorRemover $monitorRemover,
        private readonly MonitorSummaryCache $summaryCache,
        private readonly NotificationSettingRemover $notificationSettingRemover,
        private readonly StatusPageSubscriptionRemover $statusPageSubscriptionRemover,
        private readonly WebhookRemover $webhookRemover,
    ) {
    }

    public function create(string $email, string $plainPassword): User
    {
        $user = new User($email, '');
        $user->setPassword($this->passwordHasher->hashPassword($user, $plainPassword));

        $this->entityManager->persist($user);
        $this->entityManager->persist(new NotificationSetting($user));
        $this->entityManager->flush();

        return $user;
    }

    public function remove(User $user): void
    {
        $this->monitorRemover->removeAllForUser($user);
        $this->notificationSettingRemover->removeForUser($user);
        $this->statusPageSubscriptionRemover->removeAllForUser($user);
        $this->webhookRemover->removeAllForUser($user);

        $user->setEmail(\sprintf('deleted-%s@example.invalid', $user->getUuid()));
        $user->block();
        $user->markDeleted(new \DateTimeImmutable());

        $this->entityManager->flush();
        $this->summaryCache->invalidate($user);
    }
}
