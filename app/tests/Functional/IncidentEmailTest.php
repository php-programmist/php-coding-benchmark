<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Incident;
use App\Entity\Monitor;
use App\Service\MonitorChecker;
use App\Service\UserManager;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Bundle\FrameworkBundle\Test\MailerAssertionsTrait;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Mime\Email;

final class IncidentEmailTest extends KernelTestCase
{
    use MailerAssertionsTrait;

    public function testUnhealthyMonitorOpensIncidentAndSendsEmail(): void
    {
        self::bootKernel();

        $container = self::getContainer();
        $userManager = $container->get(UserManager::class);
        $entityManager = $container->get(EntityManagerInterface::class);
        self::assertInstanceOf(UserManager::class, $userManager);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);

        $container->set('http_client', new MockHttpClient(new MockResponse('', ['http_code' => 500])));
        $checker = $container->get(MonitorChecker::class);
        self::assertInstanceOf(MonitorChecker::class, $checker);

        $user = $userManager->create('user@example.com', 'password');

        $monitor = new Monitor('Site', 'https://example.com');
        $monitor->setUser($user);
        $entityManager->persist($monitor);
        $entityManager->flush();

        $checker->check($monitor);

        $incidents = $entityManager->getRepository(Incident::class)->findAll();
        self::assertCount(1, $incidents);

        $incident = $incidents[0];
        self::assertTrue($incident->isOpen());
        self::assertSame('HTTP 500', $incident->getError());

        self::assertEmailCount(1);

        $message = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $message);

        $recipients = $message->getTo();
        self::assertNotEmpty($recipients);

        $recipient = $recipients[0] ?? null;
        self::assertNotNull($recipient);
        self::assertSame('user@example.com', $recipient->getAddress());
    }

    public function testRecoveryClosesIncidentAndSendsEmail(): void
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

        $container->set('http_client', new MockHttpClient([
            new MockResponse('', ['http_code' => 500]),
            new MockResponse('', ['http_code' => 200]),
        ]));
        $checker = $container->get(MonitorChecker::class);
        self::assertInstanceOf(MonitorChecker::class, $checker);
        $checker->check($monitor);
        $checker->check($monitor);

        $incidents = $entityManager->getRepository(Incident::class)->findAll();
        self::assertCount(1, $incidents);

        $incident = $incidents[0];
        self::assertFalse($incident->isOpen());
        self::assertNotNull($incident->getClosedAt());

        self::assertEmailCount(2);
    }
}
