<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

use App\Service\UserManager;
use App\Tests\Functional\ApiTestCase;

final class MonitorIdsTest extends ApiTestCase
{
    public function testIdsContainOnlyOwnUuids(): void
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

        $bobPayload = $this->decodeResponse($client);
        $bobUuid = $bobPayload['uuid'] ?? null;
        self::assertIsString($bobUuid);

        $client->request('GET', '/api/v1/monitors/ids', server: ['HTTP_ACCEPT' => 'application/json']);
        self::assertResponseIsSuccessful();

        $payload = $this->decodeResponse($client);
        self::assertSame([$bobUuid], $payload['ids'] ?? null);
    }
}
