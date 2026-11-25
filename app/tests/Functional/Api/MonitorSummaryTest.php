<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

use App\Service\UserManager;
use App\Tests\Functional\ApiTestCase;

final class MonitorSummaryTest extends ApiTestCase
{
    public function testSummaryCountsOwnMonitors(): void
    {
        $client = static::createClient();
        $userManager = static::getContainer()->get(UserManager::class);
        self::assertInstanceOf(UserManager::class, $userManager);

        $alice = $userManager->create('alice@example.com', 'password');
        $this->login($client, $alice);

        $client->jsonRequest('POST', '/api/v1/monitors', ['name' => 'Alice site', 'url' => 'https://alice.example']);
        self::assertResponseStatusCodeSame(201);

        $client->request('GET', '/api/v1/summary/monitors', server: ['HTTP_ACCEPT' => 'application/json']);
        self::assertResponseIsSuccessful();

        $payload = $this->decodeResponse($client);
        self::assertSame(1, $payload['total'] ?? null);
        self::assertSame(1, $payload['enabled'] ?? null);
        self::assertSame(0, $payload['open_incidents'] ?? null);
    }
}
