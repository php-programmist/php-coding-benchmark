<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\User;
use App\Repository\NotificationSettingRepository;
use Doctrine\ORM\EntityManagerInterface;

final class NotificationSettingRemover
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly NotificationSettingRepository $notificationSettingRepository,
    ) {
    }

    public function removeForUser(User $user): void
    {
        $setting = $this->notificationSettingRepository->findForUser($user);

        if (null === $setting) {
            return;
        }

        $this->entityManager->remove($setting);
        $this->entityManager->flush();
    }
}
