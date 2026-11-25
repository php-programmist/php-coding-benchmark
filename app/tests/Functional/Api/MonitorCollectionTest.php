<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

use App\Service\UserManager;
use App\Tests\Functional\ApiTestCase;

final class MonitorCollectionTest extends ApiTestCase
{
    public function testCollectionContainsOnlyOwnMonitors(): void
    {
        $client = static::createClient();
        $userManager = static::getContainer()->get(UserManager::class);
        self::assertInstanceOf(UserManager::class, $userManager);

        $alice = $userManager->create('alice@example.com', 'password');
        $bob = $userManager->create('bob@example.com', 'password');

        $this->login($client, $alice);
        $client->jsonRequest('POST', '/api/v1/monitors', ['name' => 'Alice site', 'url' => 'https://alice.example']);
        self::assertResponseStatusCodeSame(201);

        $this->login($client, $bob);
        $client->jsonRequest('POST', '/api/v1/monitors', ['name' => 'Bob site', 'url' => 'https://bob.example']);
        self::assertResponseStatusCodeSame(201);

        $client->request('GET', '/api/v1/monitors', server: ['HTTP_ACCEPT' => 'application/json']);
        self::assertResponseIsSuccessful();

        $payload = $this->decodeResponse($client);
        self::assertCount(1, $payload);

        $item = $payload[0] ?? null;
        self::assertIsArray($item);
        self::assertSame('Bob site', $item['name'] ?? null);
    }
}
