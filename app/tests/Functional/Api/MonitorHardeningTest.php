<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

use App\Entity\Incident;
use App\Entity\Monitor;
use App\Entity\User;
use App\Repository\MonitorRepository;
use App\Service\UserManager;
use App\Tests\Functional\ApiTestCase;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

final class MonitorHardeningTest extends ApiTestCase
{
    public function testSummaryCacheIsScopedToUser(): void
    {
        [$client, $alice, $bob] = $this->users();

        $this->createMonitor($client, $alice, 'Alice one');
        $this->createMonitor($client, $alice, 'Alice two');
        $this->createMonitor($client, $bob, 'Bob one');

        self::assertSame(2, $this->summary($client, $alice)['total'] ?? null);
        self::assertSame(1, $this->summary($client, $bob)['total'] ?? null);
    }

    public function testSummaryCacheInvalidatedAfterCreate(): void
    {
        [$client, $alice] = $this->users();

        $this->createMonitor($client, $alice, 'Alice one');
        self::assertSame(1, $this->summary($client, $alice)['total'] ?? null);

        $this->createMonitor($client, $alice, 'Alice two');
        self::assertSame(2, $this->summary($client, $alice)['total'] ?? null);
    }

    public function testCollectionTotalItemsScoped(): void
    {
        [$client, $alice, $bob] = $this->users();

        $this->createMonitor($client, $alice, 'Alice one');
        $this->createMonitor($client, $alice, 'Alice two');
        $this->createMonitor($client, $bob, 'Bob one');

        $this->login($client, $bob);
        $client->request('GET', '/api/v1/monitors', server: ['HTTP_ACCEPT' => 'application/ld+json']);
        self::assertResponseIsSuccessful();

        $payload = $this->decodeResponse($client);
        self::assertSame(1, $payload['totalItems'] ?? null);
        $members = $payload['member'] ?? [];
        self::assertIsArray($members);
        self::assertCount(1, $members);
    }

    public function testAdminSeesAllMonitors(): void
    {
        [$client, $alice, $bob, $admin] = $this->users();

        $this->createMonitor($client, $alice, 'Alice one');
        $this->createMonitor($client, $bob, 'Bob one');

        $this->login($client, $admin);
        $client->request('GET', '/api/v1/monitors', server: ['HTTP_ACCEPT' => 'application/json']);
        self::assertResponseIsSuccessful();
        self::assertCount(2, $this->decodeResponse($client));

        $this->login($client, $bob);
        $client->request('GET', '/api/v1/monitors', server: ['HTTP_ACCEPT' => 'application/json']);
        self::assertResponseIsSuccessful();
        self::assertCount(1, $this->decodeResponse($client));
    }

    public function testAdminSummarySeesAll(): void
    {
        [$client, $alice, $bob, $admin] = $this->users();

        $this->createMonitor($client, $alice, 'Alice one');
        $this->createMonitor($client, $bob, 'Bob one');

        self::assertSame(2, $this->summary($client, $admin)['total'] ?? null);
        self::assertSame(1, $this->summary($client, $bob)['total'] ?? null);
    }

    public function testAdminBatchCanUpdateAnyMonitor(): void
    {
        [$client, $alice, $bob, $admin] = $this->users();

        $aliceUuid = $this->createMonitor($client, $alice, 'Alice one');

        $this->login($client, $admin);
        $client->request(
            'PATCH',
            '/api/v1/monitors/batch',
            server: ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'],
            content: json_encode(['uuids' => [$aliceUuid], 'enabled' => false], \JSON_THROW_ON_ERROR),
        );
        self::assertResponseIsSuccessful();
        self::assertSame(1, $this->decodeResponse($client)['updated'] ?? null);

        $this->login($client, $bob);
        $client->request(
            'PATCH',
            '/api/v1/monitors/batch',
            server: ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'],
            content: json_encode(['uuids' => [$aliceUuid], 'enabled' => true], \JSON_THROW_ON_ERROR),
        );
        self::assertResponseIsSuccessful();
        self::assertSame(0, $this->decodeResponse($client)['updated'] ?? null);
    }

    public function testDeletedMonitorIsHiddenEverywhere(): void
    {
        [$client, $alice] = $this->users();

        $uuid = $this->createMonitor($client, $alice, 'Alice one');

        $this->login($client, $alice);
        $client->request('DELETE', \sprintf('/api/v1/monitors/%s', $uuid));
        self::assertResponseStatusCodeSame(204);

        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        $entityManager->clear();

        $deleted = $entityManager->getRepository(Monitor::class)->findOneBy(['uuid' => $uuid]);
        self::assertInstanceOf(Monitor::class, $deleted);
        self::assertNotNull($deleted->getDeletedAt());

        $this->login($client, $alice);
        $client->request('GET', '/api/v1/monitors', server: ['HTTP_ACCEPT' => 'application/json']);
        self::assertResponseIsSuccessful();
        self::assertSame([], $this->decodeResponse($client));

        $client->request('GET', '/api/v1/monitors/ids', server: ['HTTP_ACCEPT' => 'application/json']);
        self::assertResponseIsSuccessful();
        self::assertSame([], $this->decodeResponse($client)['ids'] ?? null);

        $client->request('GET', '/api/v1/monitors/export');
        self::assertResponseIsSuccessful();
        self::assertStringNotContainsString('Alice one', (string) $client->getResponse()->getContent());

        self::assertSame(0, $this->summary($client, $alice)['total'] ?? null);

        $client->request('GET', \sprintf('/api/v1/monitors/%s', $uuid), server: ['HTTP_ACCEPT' => 'application/json']);
        self::assertResponseStatusCodeSame(404);

        $repository = static::getContainer()->get(MonitorRepository::class);
        self::assertInstanceOf(MonitorRepository::class, $repository);
        self::assertSame([], $repository->findEnabledForCheck());
    }

    public function testDeletedMonitorIncidentsNotCountedInSummary(): void
    {
        [$client, $alice] = $this->users();

        $uuid = $this->createMonitor($client, $alice, 'Alice one');

        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);

        $monitor = $entityManager->getRepository(Monitor::class)->findOneBy(['uuid' => $uuid]);
        self::assertInstanceOf(Monitor::class, $monitor);
        $entityManager->persist(new Incident($monitor, 'HTTP 500'));
        $entityManager->flush();

        self::assertSame(1, $this->summary($client, $alice)['open_incidents'] ?? null);

        $this->login($client, $alice);
        $client->request('DELETE', \sprintf('/api/v1/monitors/%s', $uuid));
        self::assertResponseStatusCodeSame(204);

        self::assertSame(0, $this->summary($client, $alice)['open_incidents'] ?? null);
    }

    public function testExportContainsOnlyOwnMonitors(): void
    {
        [$client, $alice, $bob] = $this->users();

        $this->createMonitor($client, $alice, 'Alice one');
        $this->createMonitor($client, $bob, 'Bob one');

        $this->login($client, $alice);
        $client->request('GET', '/api/v1/monitors/export');
        self::assertResponseIsSuccessful();
        $csv = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('Alice one', $csv);
        self::assertStringNotContainsString('Bob one', $csv);
    }

    public function testExportSortUnknownFieldFallsBack(): void
    {
        [$client, $alice] = $this->users();

        $this->createMonitor($client, $alice, 'Alpha');

        $this->login($client, $alice);
        $client->request('GET', '/api/v1/monitors/export?sort=password');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Alpha', (string) $client->getResponse()->getContent());
    }

    public function testExportSortByWhitelistedFields(): void
    {
        [$client, $alice] = $this->users();

        $this->createMonitor($client, $alice, 'Zulu');
        $this->createMonitor($client, $alice, 'Alpha');

        $this->login($client, $alice);
        $client->request('GET', '/api/v1/monitors/export?sort=name');
        self::assertResponseIsSuccessful();
        $csv = (string) $client->getResponse()->getContent();
        self::assertLessThan(strpos($csv, 'Zulu'), strpos($csv, 'Alpha'));

        $client->request('GET', '/api/v1/monitors/export?sort=url');
        self::assertResponseIsSuccessful();
    }

    /**
     * @return array{0: KernelBrowser, 1: User, 2: User, 3: User}
     */
    private function users(): array
    {
        $client = static::createClient();
        $client->disableReboot();
        $userManager = static::getContainer()->get(UserManager::class);
        self::assertInstanceOf(UserManager::class, $userManager);

        $alice = $userManager->create('alice@example.com', 'password');
        $bob = $userManager->create('bob@example.com', 'password');
        $admin = $userManager->create('admin@example.com', 'password');
        $admin->setRoles(['ROLE_ADMIN']);

        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        $entityManager->flush();

        return [$client, $alice, $bob, $admin];
    }

    private function createMonitor(KernelBrowser $client, User $user, string $name): string
    {
        $this->login($client, $user);
        $client->jsonRequest('POST', '/api/v1/monitors', [
            'name' => $name,
            'url' => \sprintf('https://%s.example', strtolower(str_replace(' ', '-', $name))),
        ]);
        self::assertResponseStatusCodeSame(201);

        $uuid = $this->decodeResponse($client)['uuid'] ?? null;
        self::assertIsString($uuid);

        return $uuid;
    }

    /**
     * @return array<mixed>
     */
    private function summary(KernelBrowser $client, User $user): array
    {
        $this->login($client, $user);
        $client->request('GET', '/api/v1/summary/monitors', server: ['HTTP_ACCEPT' => 'application/json']);
        self::assertResponseIsSuccessful();

        return $this->decodeResponse($client);
    }
}
