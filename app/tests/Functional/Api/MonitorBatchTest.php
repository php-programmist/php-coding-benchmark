<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

use App\Service\UserManager;
use App\Tests\Functional\ApiTestCase;

final class MonitorBatchTest extends ApiTestCase
{
    public function testBatchDisablesOwnMonitors(): void
    {
        $client = static::createClient();
        $userManager = static::getContainer()->get(UserManager::class);
        self::assertInstanceOf(UserManager::class, $userManager);

        $alice = $userManager->create('alice@example.com', 'password');
        $this->login($client, $alice);

        $client->jsonRequest('POST', '/api/v1/monitors', ['name' => 'Alice site', 'url' => 'https://alice.example']);
        self::assertResponseStatusCodeSame(201);

        $payload = $this->decodeResponse($client);
        $uuid = $payload['uuid'] ?? null;
        self::assertIsString($uuid);

        $client->request(
            'PATCH',
            '/api/v1/monitors/batch',
            server: [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
            ],
            content: json_encode(['uuids' => [$uuid], 'enabled' => false], \JSON_THROW_ON_ERROR),
        );
        self::assertResponseIsSuccessful();

        $result = $this->decodeResponse($client);
        self::assertSame(1, $result['updated'] ?? null);

        $client->request('GET', '/api/v1/monitors', server: ['HTTP_ACCEPT' => 'application/json']);
        self::assertResponseIsSuccessful();
        $monitors = $this->decodeResponse($client);
        $first = $monitors[0] ?? null;
        self::assertIsArray($first);
        self::assertFalse($first['enabled'] ?? null);
    }
}
