<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

use App\Service\UserManager;
use App\Tests\Functional\ApiTestCase;

final class MonitorExportTest extends ApiTestCase
{
    public function testExportContainsOwnMonitors(): void
    {
        $client = static::createClient();
        $userManager = static::getContainer()->get(UserManager::class);
        self::assertInstanceOf(UserManager::class, $userManager);

        $alice = $userManager->create('alice@example.com', 'password');
        $this->login($client, $alice);

        $client->jsonRequest('POST', '/api/v1/monitors', ['name' => 'Alice site', 'url' => 'https://alice.example']);
        self::assertResponseStatusCodeSame(201);

        $client->request('GET', '/api/v1/monitors/export');
        self::assertResponseIsSuccessful();

        $csv = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('uuid,name,url,enabled', $csv);
        self::assertStringContainsString('Alice site', $csv);
    }

    public function testExportSortsByName(): void
    {
        $client = static::createClient();
        $userManager = static::getContainer()->get(UserManager::class);
        self::assertInstanceOf(UserManager::class, $userManager);

        $alice = $userManager->create('alice@example.com', 'password');
        $this->login($client, $alice);

        $client->jsonRequest('POST', '/api/v1/monitors', ['name' => 'Zulu', 'url' => 'https://zulu.example']);
        self::assertResponseStatusCodeSame(201);
        $client->jsonRequest('POST', '/api/v1/monitors', ['name' => 'Alpha', 'url' => 'https://alpha.example']);
        self::assertResponseStatusCodeSame(201);

        $client->request('GET', '/api/v1/monitors/export?sort=name');
        self::assertResponseIsSuccessful();

        $csv = (string) $client->getResponse()->getContent();
        self::assertLessThan(strpos($csv, 'Zulu'), strpos($csv, 'Alpha'));
    }
}
