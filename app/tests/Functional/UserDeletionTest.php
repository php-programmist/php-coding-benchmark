<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Monitor;
use App\Entity\NotificationSetting;
use App\Entity\Payment;
use App\Entity\StatusPageSubscription;
use App\Entity\User;
use App\Entity\Webhook;
use App\Service\UserManager;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class UserDeletionTest extends KernelTestCase
{
    public function testDeletionRemovesEverythingThatStaysLive(): void
    {
        self::bootKernel();

        $container = self::getContainer();
        $userManager = $container->get(UserManager::class);
        $entityManager = $container->get(EntityManagerInterface::class);
        self::assertInstanceOf(UserManager::class, $userManager);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);

        $user = $userManager->create('user@example.com', 'password');

        $monitor = new Monitor('Site', 'https://example.com');
        $monitor->setUser($user);

        $entityManager->persist($monitor);
        $entityManager->persist(new Payment($user, 1000));
        $entityManager->persist(new StatusPageSubscription($user, 'subscriber@example.com'));
        $entityManager->persist(new Webhook($user, 'https://example.com/hook'));
        $entityManager->flush();

        $userManager->remove($user);

        $entityManager->clear();

        $deletedUser = $entityManager->find(User::class, $user->getId());
        self::assertInstanceOf(User::class, $deletedUser);
        self::assertTrue($deletedUser->isBlocked());
        self::assertNotNull($deletedUser->getDeletedAt());
        self::assertSame(\sprintf('deleted-%s@example.invalid', $deletedUser->getUuid()), $deletedUser->getEmail());

        self::assertSame([], $entityManager->getRepository(Monitor::class)->findAll());
        self::assertSame([], $entityManager->getRepository(NotificationSetting::class)->findAll());
        self::assertSame([], $entityManager->getRepository(StatusPageSubscription::class)->findAll());
        self::assertSame([], $entityManager->getRepository(Webhook::class)->findAll());

        self::assertCount(1, $entityManager->getRepository(Payment::class)->findAll());
    }

    public function testDeletionIsIdempotent(): void
    {
        self::bootKernel();

        $container = self::getContainer();
        $userManager = $container->get(UserManager::class);
        $entityManager = $container->get(EntityManagerInterface::class);
        self::assertInstanceOf(UserManager::class, $userManager);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);

        $user = $userManager->create('user@example.com', 'password');

        $userManager->remove($user);
        $userManager->remove($user);

        $entityManager->clear();

        self::assertSame([], $entityManager->getRepository(Monitor::class)->findAll());
        self::assertSame([], $entityManager->getRepository(NotificationSetting::class)->findAll());
    }

    public function testBlockedUserMonitorsAreNotChecked(): void
    {
        self::bootKernel();

        $container = self::getContainer();
        $userManager = $container->get(UserManager::class);
        $entityManager = $container->get(EntityManagerInterface::class);
        self::assertInstanceOf(UserManager::class, $userManager);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);

        $user = $userManager->create('user@example.com', 'password');

        $monitor = new Monitor('Site', 'https://example.com');
        $monitor->setUser($user);
        $entityManager->persist($monitor);
        $entityManager->flush();

        $user->block();
        $entityManager->flush();

        self::assertSame([], $entityManager->getRepository(Monitor::class)->findEnabledForCheck());
    }

    public function testDisabledMonitorsAreNotChecked(): void
    {
        self::bootKernel();

        $container = self::getContainer();
        $userManager = $container->get(UserManager::class);
        $entityManager = $container->get(EntityManagerInterface::class);
        self::assertInstanceOf(UserManager::class, $userManager);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);

        $user = $userManager->create('user@example.com', 'password');

        $monitor = new Monitor('Site', 'https://example.com');
        $monitor->setUser($user);
        $monitor->setEnabled(false);
        $entityManager->persist($monitor);
        $entityManager->flush();

        self::assertSame([], $entityManager->getRepository(Monitor::class)->findEnabledForCheck());
    }
}
