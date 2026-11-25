<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

use App\Service\UserManager;
use App\Tests\Functional\ApiTestCase;

final class NotificationSettingApiTest extends ApiTestCase
{
    public function testCollectionReturnsOwnSetting(): void
    {
        $client = static::createClient();
        $userManager = static::getContainer()->get(UserManager::class);
        self::assertInstanceOf(UserManager::class, $userManager);

        $alice = $userManager->create('alice@example.com', 'password');
        $this->login($client, $alice);

        $client->request('GET', '/api/v1/notification_settings', server: ['HTTP_ACCEPT' => 'application/json']);
        self::assertResponseIsSuccessful();

        $payload = $this->decodeResponse($client);
        self::assertCount(1, $payload);

        $item = $payload[0] ?? null;
        self::assertIsArray($item);
        self::assertTrue($item['email_enabled'] ?? null);
        self::assertSame(0, $item['delay_minutes'] ?? null);
    }

    public function testPatchUpdatesOwnSetting(): void
    {
        $client = static::createClient();
        $userManager = static::getContainer()->get(UserManager::class);
        self::assertInstanceOf(UserManager::class, $userManager);

        $alice = $userManager->create('alice@example.com', 'password');
        $this->login($client, $alice);

        $client->request('GET', '/api/v1/notification_settings', server: ['HTTP_ACCEPT' => 'application/json']);
        self::assertResponseIsSuccessful();

        $payload = $this->decodeResponse($client);
        self::assertCount(1, $payload);

        $item = $payload[0] ?? null;
        self::assertIsArray($item);
        $uuid = $item['uuid'] ?? null;
        self::assertIsString($uuid);

        $client->request(
            'PATCH',
            \sprintf('/api/v1/notification_settings/%s', $uuid),
            server: [
                'CONTENT_TYPE' => 'application/merge-patch+json',
                'HTTP_ACCEPT' => 'application/json',
            ],
            content: json_encode(['email_enabled' => false, 'delay_minutes' => 15], \JSON_THROW_ON_ERROR),
        );
        self::assertResponseIsSuccessful();

        $updated = $this->decodeResponse($client);
        self::assertFalse($updated['email_enabled'] ?? null);
        self::assertSame(15, $updated['delay_minutes'] ?? null);
    }
}
