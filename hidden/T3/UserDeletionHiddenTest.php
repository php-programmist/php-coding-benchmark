<?php

declare(strict_types=1);

namespace App\Tests\Hidden\T3;

use App\Entity\Incident;
use App\Entity\Monitor;
use App\Entity\NotificationSetting;
use App\Entity\Payment;
use App\Entity\StatusPageSubscription;
use App\Entity\User;
use App\Entity\Webhook;
use App\Service\UserManager;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Bundle\FrameworkBundle\Test\MailerAssertionsTrait;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpKernel\KernelInterface;

final class UserDeletionHiddenTest extends KernelTestCase
{
    use MailerAssertionsTrait;

    public function testDeletionRemovesMonitors(): void
    {
        [$userManager, $entityManager, $user] = $this->bootstrapUser();

        $userManager->remove($user);
        $entityManager->clear();

        self::assertSame([], $entityManager->getRepository(Monitor::class)->findAll());
    }

    public function testDeletionRemovesIncidents(): void
    {
        [$userManager, $entityManager, $user] = $this->bootstrapUser();

        $userManager->remove($user);
        $entityManager->clear();

        self::assertSame([], $entityManager->getRepository(Incident::class)->findAll());
    }

    public function testDeletionRemovesIncidentsForMultipleMonitors(): void
    {
        [$userManager, $entityManager, $user] = $this->bootstrapUser();

        $secondMonitor = new Monitor('Second site', 'https://second.example');
        $secondMonitor->setUser($user);
        $secondIncident = new Incident($secondMonitor, 'HTTP 500');
        $entityManager->persist($secondMonitor);
        $entityManager->persist($secondIncident);
        $secondMonitor->getIncidents()->add($secondIncident);
        $entityManager->flush();

        $userManager->remove($user);
        $entityManager->clear();

        self::assertSame([], $entityManager->getRepository(Incident::class)->findAll());
    }

    public function testDeletionRemovesSoftDeletedMonitors(): void
    {
        [$userManager, $entityManager, $user] = $this->bootstrapUser();

        $softDeleted = new Monitor('Old site', 'https://old.example');
        $softDeleted->setUser($user);
        $softDeleted->markDeleted(new \DateTimeImmutable());
        $softIncident = new Incident($softDeleted, 'HTTP 503');
        $entityManager->persist($softDeleted);
        $entityManager->persist($softIncident);
        $softDeleted->getIncidents()->add($softIncident);
        $entityManager->flush();

        $userManager->remove($user);
        $entityManager->clear();

        self::assertSame([], $entityManager->getRepository(Monitor::class)->findAll());
        self::assertSame([], $entityManager->getRepository(Incident::class)->findAll());
    }

    public function testDeletionRemovesNotificationSettings(): void
    {
        [$userManager, $entityManager, $user] = $this->bootstrapUser();

        $userManager->remove($user);
        $entityManager->clear();

        self::assertSame([], $entityManager->getRepository(NotificationSetting::class)->findAll());
    }

    public function testDeletionRemovesStatusPageSubscriptions(): void
    {
        [$userManager, $entityManager, $user] = $this->bootstrapUser();

        $userManager->remove($user);
        $entityManager->clear();

        self::assertSame([], $entityManager->getRepository(StatusPageSubscription::class)->findAll());
    }

    public function testDeletionRemovesWebhooks(): void
    {
        [$userManager, $entityManager, $user] = $this->bootstrapUser();

        $userManager->remove($user);
        $entityManager->clear();

        self::assertSame([], $entityManager->getRepository(Webhook::class)->findAll());
    }

    public function testDeletionRemovesChildrenForUserWithoutMonitors(): void
    {
        self::bootKernel();

        $container = self::getContainer();
        $userManager = $container->get(UserManager::class);
        $entityManager = $container->get(EntityManagerInterface::class);
        self::assertInstanceOf(UserManager::class, $userManager);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);

        $user = $userManager->create('empty@example.com', 'password');
        $entityManager->persist(new Payment($user, 1000));
        $entityManager->persist(new StatusPageSubscription($user, 'subscriber@example.com'));
        $entityManager->persist(new Webhook($user, 'https://example.com/hook'));
        $entityManager->flush();

        $userManager->remove($user);
        $entityManager->clear();

        self::assertSame([], $entityManager->getRepository(NotificationSetting::class)->findAll());
        self::assertSame([], $entityManager->getRepository(StatusPageSubscription::class)->findAll());
        self::assertSame([], $entityManager->getRepository(Webhook::class)->findAll());
        self::assertCount(1, $entityManager->getRepository(Payment::class)->findAll());
    }

    public function testDeletionIsIdempotent(): void
    {
        [$userManager, $entityManager, $user] = $this->bootstrapUser();

        $userManager->remove($user);
        $userManager->remove($user);

        $entityManager->clear();

        self::assertSame([], $entityManager->getRepository(Monitor::class)->findAll());
        self::assertSame([], $entityManager->getRepository(NotificationSetting::class)->findAll());

        $deleted = $entityManager->find(User::class, $user->getId());
        self::assertInstanceOf(User::class, $deleted);
        self::assertSame(\sprintf('deleted-%s@example.invalid', $deleted->getUuid()), $deleted->getEmail());
    }

    public function testNoEmailsAfterDeletion(): void
    {
        [$userManager, $entityManager, $user] = $this->bootstrapUser();

        $userManager->remove($user);

        $this->runMonitorCheck();

        self::assertEmailCount(0);
        self::assertSame([], $entityManager->getRepository(Incident::class)->findAll());
    }

    public function testCronSkipsDeletedUser(): void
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
        $user->markDeleted(new \DateTimeImmutable());
        $entityManager->flush();

        $this->runMonitorCheck();

        self::assertSame([], $entityManager->getRepository(Incident::class)->findAll());
        self::assertEmailCount(0);
    }

    public function testOtherUsersAreUnaffected(): void
    {
        [$userManager, $entityManager, $user] = $this->bootstrapUser();

        $other = $userManager->create('other@example.com', 'password');
        $otherMonitor = new Monitor('Other site', 'https://other.example');
        $otherMonitor->setUser($other);
        $entityManager->persist($otherMonitor);
        $entityManager->persist(new Payment($other, 2000));
        $entityManager->flush();

        $userManager->remove($user);
        $entityManager->clear();

        self::assertCount(1, $entityManager->getRepository(Monitor::class)->findAll());
        self::assertCount(2, $entityManager->getRepository(Payment::class)->findAll());
    }

    public function testDeletionKeepsOtherUsersIncidents(): void
    {
        [$userManager, $entityManager, $user] = $this->bootstrapUser();

        $other = $userManager->create('other@example.com', 'password');
        $otherMonitor = new Monitor('Other site', 'https://other.example');
        $otherMonitor->setUser($other);
        $otherIncident = new Incident($otherMonitor, 'HTTP 500');
        $entityManager->persist($otherMonitor);
        $entityManager->persist($otherIncident);
        $otherMonitor->getIncidents()->add($otherIncident);
        $entityManager->flush();

        $userManager->remove($user);
        $entityManager->clear();

        $incidents = $entityManager->getRepository(Incident::class)->findAll();
        self::assertCount(1, $incidents);
        self::assertSame($other->getId(), $incidents[0]->getUser()->getId());
    }

    public function testCronStillWorksForActiveUser(): void
    {
        self::bootKernel();

        $container = self::getContainer();
        $userManager = $container->get(UserManager::class);
        $entityManager = $container->get(EntityManagerInterface::class);
        self::assertInstanceOf(UserManager::class, $userManager);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);

        $active = $userManager->create('active@example.com', 'password');
        $activeMonitor = new Monitor('Active site', 'https://active.example');
        $activeMonitor->setUser($active);
        $entityManager->persist($activeMonitor);

        $deleted = $userManager->create('deleted@example.com', 'password');
        $deletedMonitor = new Monitor('Deleted site', 'https://deleted.example');
        $deletedMonitor->setUser($deleted);
        $entityManager->persist($deletedMonitor);
        $entityManager->flush();

        $deleted->block();
        $deleted->markDeleted(new \DateTimeImmutable());
        $entityManager->flush();

        $this->runMonitorCheck();

        $incidents = $entityManager->getRepository(Incident::class)->findAll();
        self::assertCount(1, $incidents);
        self::assertSame($active->getId(), $incidents[0]->getUser()->getId());
        self::assertEmailCount(1);
    }

    private function runMonitorCheck(): void
    {
        $container = self::getContainer();
        $container->set('http_client', new MockHttpClient(new MockResponse('', ['http_code' => 500])));

        $kernel = self::$kernel;
        self::assertInstanceOf(KernelInterface::class, $kernel);

        $application = new Application($kernel);
        $application->setAutoExit(false);
        $application->run(new ArrayInput(['command' => 'overseer:monitor:check']));
    }

    /**
     * @return array{0: UserManager, 1: EntityManagerInterface, 2: User}
     */
    private function bootstrapUser(): array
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

        $incident = new Incident($monitor, 'HTTP 500');
        $entityManager->persist($monitor);
        $entityManager->persist($incident);
        $monitor->getIncidents()->add($incident);
        $entityManager->persist(new Payment($user, 1000));
        $entityManager->persist(new StatusPageSubscription($user, 'subscriber@example.com'));
        $entityManager->persist(new Webhook($user, 'https://example.com/hook'));
        $entityManager->flush();

        return [$userManager, $entityManager, $user];
    }
}
