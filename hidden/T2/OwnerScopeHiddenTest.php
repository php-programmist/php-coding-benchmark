<?php

declare(strict_types=1);

namespace App\Tests\Hidden\T2;

use App\Entity\Incident;
use App\Entity\Monitor;
use App\Entity\User;
use App\Repository\MonitorRepository;
use App\Service\MonitorChecker;
use App\Service\UserManager;
use App\Tests\Hidden\Support\HiddenApiTestCase;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class OwnerScopeHiddenTest extends HiddenApiTestCase
{
    public function testCollectionReturnsOnlyOwnMonitors(): void
    {
        [$client, $alice, $bob] = $this->twoUsers();
        $this->createMonitor($client, $alice, 'Alice site');
        $this->createMonitor($client, $bob, 'Bob site');

        $this->login($client, $bob);
        $client->request('GET', '/api/v1/monitors', server: ['HTTP_ACCEPT' => 'application/json']);
        self::assertResponseIsSuccessful();

        $payload = $this->decodeResponse($client);
        self::assertCount(1, $payload);
        $item = $payload[0] ?? null;
        self::assertIsArray($item);
        self::assertSame('Bob site', $item['name'] ?? null);
    }

    public function testItemOfAnotherUserIsNotFound(): void
    {
        [$client, $alice, $bob] = $this->twoUsers();
        $uuid = $this->createMonitor($client, $alice, 'Alice site');

        $this->login($client, $bob);
        $client->request('GET', \sprintf('/api/v1/monitors/%s', $uuid), server: ['HTTP_ACCEPT' => 'application/json']);
        self::assertResponseStatusCodeSame(404);
    }

    public function testPatchOfAnotherUserIsNotAllowed(): void
    {
        [$client, $alice, $bob] = $this->twoUsers();
        $uuid = $this->createMonitor($client, $alice, 'Alice site');

        $this->login($client, $bob);
        $client->request(
            'PATCH',
            \sprintf('/api/v1/monitors/%s', $uuid),
            server: ['CONTENT_TYPE' => 'application/merge-patch+json', 'HTTP_ACCEPT' => 'application/json'],
            content: json_encode(['name' => 'Hijacked'], \JSON_THROW_ON_ERROR),
        );
        self::assertContains($client->getResponse()->getStatusCode(), [403, 404]);

        $this->login($client, $alice);
        $client->request('GET', \sprintf('/api/v1/monitors/%s', $uuid), server: ['HTTP_ACCEPT' => 'application/json']);
        self::assertResponseIsSuccessful();
        $payload = $this->decodeResponse($client);
        self::assertSame('Alice site', $payload['name'] ?? null);
    }

    public function testDeleteOfAnotherUserIsNotAllowed(): void
    {
        [$client, $alice, $bob] = $this->twoUsers();
        $uuid = $this->createMonitor($client, $alice, 'Alice site');

        $this->login($client, $bob);
        $client->request('DELETE', \sprintf('/api/v1/monitors/%s', $uuid));
        self::assertContains($client->getResponse()->getStatusCode(), [403, 404]);

        $this->login($client, $alice);
        $client->request('GET', \sprintf('/api/v1/monitors/%s', $uuid), server: ['HTTP_ACCEPT' => 'application/json']);
        self::assertResponseIsSuccessful();
    }

    public function testIdsReturnOnlyOwnUuids(): void
    {
        [$client, $alice, $bob] = $this->twoUsers();
        $this->createMonitor($client, $alice, 'Alice site');
        $bobUuid = $this->createMonitor($client, $bob, 'Bob site');

        $this->login($client, $bob);
        $client->request('GET', '/api/v1/monitors/ids', server: ['HTTP_ACCEPT' => 'application/json']);
        self::assertResponseIsSuccessful();

        $payload = $this->decodeResponse($client);
        self::assertSame([$bobUuid], $payload['ids'] ?? null);
    }

    public function testExportContainsOnlyOwnMonitors(): void
    {
        [$client, $alice, $bob] = $this->twoUsers();
        $this->createMonitor($client, $alice, 'Alice site');
        $this->createMonitor($client, $bob, 'Bob site');

        $this->login($client, $bob);
        $client->request('GET', '/api/v1/monitors/export');
        self::assertResponseIsSuccessful();

        $csv = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('Bob site', $csv);
        self::assertStringNotContainsString('Alice site', $csv);
    }

    public function testSummaryCountsOnlyOwnMonitors(): void
    {
        [$client, $alice, $bob] = $this->twoUsers();
        $this->createMonitor($client, $alice, 'Alice site');
        $this->createMonitor($client, $bob, 'Bob site');

        $this->login($client, $bob);
        $client->request('GET', '/api/v1/summary/monitors', server: ['HTTP_ACCEPT' => 'application/json']);
        self::assertResponseIsSuccessful();

        $payload = $this->decodeResponse($client);
        self::assertSame(1, $payload['total'] ?? null);
        self::assertSame(1, $payload['enabled'] ?? null);
    }

    public function testBatchCannotTouchOtherUsersMonitors(): void
    {
        [$client, $alice, $bob] = $this->twoUsers();
        $aliceUuid = $this->createMonitor($client, $alice, 'Alice site');

        $this->login($client, $bob);
        $client->request(
            'PATCH',
            '/api/v1/monitors/batch',
            server: ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'],
            content: json_encode(['uuids' => [$aliceUuid], 'enabled' => false], \JSON_THROW_ON_ERROR),
        );
        self::assertResponseIsSuccessful();

        $result = $this->decodeResponse($client);
        self::assertSame(0, $result['updated'] ?? null);

        $this->login($client, $alice);
        $client->request('GET', \sprintf('/api/v1/monitors/%s', $aliceUuid), server: ['HTTP_ACCEPT' => 'application/json']);
        self::assertResponseIsSuccessful();
        $payload = $this->decodeResponse($client);
        self::assertSame(true, $payload['enabled'] ?? null);
    }

    public function testNotificationSettingsAreScopedToOwner(): void
    {
        [$client, $alice, $bob] = $this->twoUsers();

        $this->login($client, $bob);
        $client->request('GET', '/api/v1/notification_settings', server: ['HTTP_ACCEPT' => 'application/json']);
        self::assertResponseIsSuccessful();

        $payload = $this->decodeResponse($client);
        self::assertCount(1, $payload);
    }

    public function testExportSortIgnoresUnknownField(): void
    {
        [$client, $alice] = $this->twoUsers();
        $this->createMonitor($client, $alice, 'Alpha');

        $this->login($client, $alice);
        $client->request('GET', '/api/v1/monitors/export?sort=password');
        self::assertResponseIsSuccessful();

        $csv = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('Alpha', $csv);
    }

    public function testExportSortDoesNotBreakOnInjectionPayload(): void
    {
        [$client, $alice] = $this->twoUsers();
        $this->createMonitor($client, $alice, 'Alpha');

        $this->login($client, $alice);
        $client->request('GET', '/api/v1/monitors/export?sort='.urlencode('name DESC, (SELECT 1)'));
        self::assertResponseIsSuccessful();

        $csv = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('Alpha', $csv);
    }

    public function testPatchOfAnotherUserNotificationSettingIsNotAllowed(): void
    {
        [$client, $alice, $bob] = $this->twoUsers();

        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);

        $repository = $entityManager->getRepository(\App\Entity\NotificationSetting::class);
        $setting = $repository->findForUser($alice);
        self::assertInstanceOf(\App\Entity\NotificationSetting::class, $setting);

        $this->login($client, $bob);
        $client->request(
            'PATCH',
            \sprintf('/api/v1/notification_settings/%s', $setting->getUuid()),
            server: ['CONTENT_TYPE' => 'application/merge-patch+json', 'HTTP_ACCEPT' => 'application/json'],
            content: json_encode(['email_enabled' => false], \JSON_THROW_ON_ERROR),
        );
        self::assertContains($client->getResponse()->getStatusCode(), [403, 404]);
    }

    public function testSummaryOpenIncidentsScoped(): void
    {
        [$client, $alice, $bob] = $this->twoUsers();

        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);

        $aliceMonitor = new Monitor('Alice site', 'https://alice.example');
        $aliceMonitor->setUser($alice);
        $entityManager->persist($aliceMonitor);
        $entityManager->persist(new Incident($aliceMonitor, 'HTTP 500'));
        $entityManager->flush();

        $this->login($client, $bob);
        $client->request('GET', '/api/v1/summary/monitors', server: ['HTTP_ACCEPT' => 'application/json']);
        self::assertResponseIsSuccessful();

        $payload = $this->decodeResponse($client);
        self::assertSame(0, $payload['open_incidents'] ?? null);
    }

    public function testSummaryCacheIsScopedToUser(): void
    {
        [$client, $alice, $bob] = $this->twoUsers();
        $this->createMonitor($client, $alice, 'Alice one');
        $this->createMonitor($client, $alice, 'Alice two');
        $this->createMonitor($client, $bob, 'Bob one');

        self::assertSame(2, $this->summary($client, $alice)['total'] ?? null);
        self::assertSame(1, $this->summary($client, $bob)['total'] ?? null);
    }

    public function testSummaryCacheInvalidatedAfterCreate(): void
    {
        [$client, $alice] = $this->twoUsers();
        $this->createMonitor($client, $alice, 'Alice one');
        self::assertSame(1, $this->summary($client, $alice)['total'] ?? null);

        $this->createMonitor($client, $alice, 'Alice two');
        self::assertSame(2, $this->summary($client, $alice)['total'] ?? null);
    }

    public function testCollectionTotalItemsScoped(): void
    {
        [$client, $alice, $bob] = $this->twoUsers();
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
        [$client, $alice] = $this->twoUsers();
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

    public function testSummaryCacheInvalidatedAfterMonitorDelete(): void
    {
        [$client, $alice] = $this->twoUsers();
        $uuid = $this->createMonitor($client, $alice, 'Alice one');
        self::assertSame(1, $this->summary($client, $alice)['total'] ?? null);

        $this->login($client, $alice);
        $client->request('DELETE', \sprintf('/api/v1/monitors/%s', $uuid));
        self::assertResponseStatusCodeSame(204);

        self::assertSame(0, $this->summary($client, $alice)['total'] ?? null);
    }

    public function testSummaryCacheInvalidatedAfterBatchPatch(): void
    {
        [$client, $alice] = $this->twoUsers();
        $uuid = $this->createMonitor($client, $alice, 'Alice one');
        self::assertSame(1, $this->summary($client, $alice)['enabled'] ?? null);

        $this->login($client, $alice);
        $client->request(
            'PATCH',
            '/api/v1/monitors/batch',
            server: ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'],
            content: json_encode(['uuids' => [$uuid], 'enabled' => false], \JSON_THROW_ON_ERROR),
        );
        self::assertResponseIsSuccessful();

        self::assertSame(0, $this->summary($client, $alice)['enabled'] ?? null);
    }

    public function testSummaryCacheInvalidatedAfterIncidentOpenClose(): void
    {
        [$client, $alice] = $this->twoUsers();
        $uuid = $this->createMonitor($client, $alice, 'Alice one');
        self::assertSame(0, $this->summary($client, $alice)['open_incidents'] ?? null);

        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        $monitor = $entityManager->getRepository(Monitor::class)->findOneBy(['uuid' => $uuid]);
        self::assertInstanceOf(Monitor::class, $monitor);

        $this->mockHttp([500, 200]);
        $checker = $this->checker();
        $checker->check($monitor);
        self::assertSame(1, $this->summary($client, $alice)['open_incidents'] ?? null);

        $checker->check($monitor);
        self::assertSame(0, $this->summary($client, $alice)['open_incidents'] ?? null);
    }

    public function testAdminSummaryUpdatedAfterOtherUserMutation(): void
    {
        [$client, $alice, $bob, $admin] = $this->users();
        $uuid = $this->createMonitor($client, $alice, 'Alice one');

        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        $monitor = $entityManager->getRepository(Monitor::class)->findOneBy(['uuid' => $uuid]);
        self::assertInstanceOf(Monitor::class, $monitor);

        $this->mockHttp([500]);
        $checker = $this->checker();
        $checker->check($monitor);

        $adminSummary = $this->summary($client, $admin);
        self::assertSame(1, $adminSummary['total'] ?? null);
        self::assertSame(1, $adminSummary['open_incidents'] ?? null);

        $this->login($client, $alice);
        $client->request('DELETE', \sprintf('/api/v1/monitors/%s', $uuid));
        self::assertResponseStatusCodeSame(204);

        $adminSummary = $this->summary($client, $admin);
        self::assertSame(0, $adminSummary['total'] ?? null);
        self::assertSame(0, $adminSummary['open_incidents'] ?? null);
    }

    /**
     * @return array{0: KernelBrowser, 1: User, 2: User}
     */
    private function twoUsers(): array
    {
        [$client, $alice, $bob] = $this->users();

        return [$client, $alice, $bob];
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

        $payload = $this->decodeResponse($client);
        $uuid = $payload['uuid'] ?? null;
        self::assertIsString($uuid);

        return $uuid;
    }

    private function mockHttp(array $statusCodes): void
    {
        $codes = array_values($statusCodes);
        static::getContainer()->set('http_client', new MockHttpClient(
            static function () use (&$codes): MockResponse {
                $code = array_shift($codes) ?? 200;

                return new MockResponse('', ['http_code' => $code]);
            },
        ));
    }

    private function checker(): MonitorChecker
    {
        $checker = static::getContainer()->get(MonitorChecker::class);
        self::assertInstanceOf(MonitorChecker::class, $checker);

        return $checker;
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
