<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

use App\Service\UserManager;
use App\Tests\Functional\ApiTestCase;

final class MonitorApiTest extends ApiTestCase
{
    public function testCreateMonitorIsOwnedByCurrentUser(): void
    {
        $client = static::createClient();
        $userManager = static::getContainer()->get(UserManager::class);
        self::assertInstanceOf(UserManager::class, $userManager);

        $alice = $userManager->create('alice@example.com', 'password');
        $this->login($client, $alice);

        $client->jsonRequest('POST', '/api/v1/monitors', [
            'name' => 'Alice site',
            'url' => 'https://alice.example',
        ]);

        self::assertResponseStatusCodeSame(201);

        $payload = $this->decodeResponse($client);
        self::assertIsString($payload['uuid'] ?? null);
        self::assertSame('Alice site', $payload['name'] ?? null);
        self::assertSame('https://alice.example', $payload['url'] ?? null);
    }
}
