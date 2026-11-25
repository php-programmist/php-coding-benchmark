<?php

declare(strict_types=1);

namespace App\Tests\Hidden\T3;

use App\Entity\Monitor;
use App\Message\SendIncidentEmailMessage;
use App\Model\Enum\IncidentEmailKind;
use App\Service\UserManager;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Bundle\FrameworkBundle\Test\MailerAssertionsTrait;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Messenger\MessageBusInterface;

final class DeferredEmailHiddenTest extends KernelTestCase
{
    use MailerAssertionsTrait;

    public function testDeferredEmailNotSentToDeletedUser(): void
    {
        self::bootKernel();

        $container = self::getContainer();
        $userManager = $container->get(UserManager::class);
        $entityManager = $container->get(EntityManagerInterface::class);
        $messageBus = $container->get(MessageBusInterface::class);
        self::assertInstanceOf(UserManager::class, $userManager);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        self::assertInstanceOf(MessageBusInterface::class, $messageBus);

        $container->set('http_client', new MockHttpClient(new MockResponse('', ['http_code' => 500])));
        $checker = $container->get(\App\Service\MonitorChecker::class);
        self::assertInstanceOf(\App\Service\MonitorChecker::class, $checker);

        $user = $userManager->create('user@example.com', 'password');
        $userId = $user->getId();

        $monitor = new Monitor('Site', 'https://example.com');
        $monitor->setUser($user);
        $entityManager->persist($monitor);
        $entityManager->flush();

        $checker->check($monitor);

        self::assertEmailCount(1);

        $entityManager->clear();

        $freshUser = $entityManager->find(\App\Entity\User::class, $userId);
        self::assertInstanceOf(\App\Entity\User::class, $freshUser);

        $userManager->remove($freshUser);
        $entityManager->clear();

        $messageBus->dispatch(new SendIncidentEmailMessage(
            'deferred-incident-uuid',
            IncidentEmailKind::Closed,
            $userId,
            'Site',
            'https://example.com',
            null,
            new \DateTimeImmutable('-1 hour'),
            new \DateTimeImmutable(),
        ));

        self::assertEmailCount(1);
    }
}
