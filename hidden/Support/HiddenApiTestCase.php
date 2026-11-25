<?php

declare(strict_types=1);

namespace App\Tests\Hidden\Support;

use App\Entity\User;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

abstract class HiddenApiTestCase extends WebTestCase
{
    protected function login(KernelBrowser $client, User $user, string $password = 'password'): void
    {
        $client->request(
            'POST',
            '/api/v1/login_check',
            server: ['CONTENT_TYPE' => 'application/json'],
            content: json_encode(['email' => $user->getEmail(), 'password' => $password], \JSON_THROW_ON_ERROR),
        );

        self::assertResponseIsSuccessful();

        $payload = $this->decodeResponse($client);
        $token = $payload['token'] ?? null;
        self::assertIsString($token);

        $client->setServerParameter('HTTP_AUTHORIZATION', sprintf('Bearer %s', $token));
    }

    /**
     * @return array<mixed>
     */
    protected function decodeResponse(KernelBrowser $client): array
    {
        $payload = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($payload);

        return $payload;
    }

    /**
     * @return array<string, mixed>
     */
    protected function firstItem(KernelBrowser $client): array
    {
        $payload = $this->decodeResponse($client);
        self::assertNotEmpty($payload);

        $item = $payload[0] ?? null;
        self::assertIsArray($item);

        return $item;
    }
}
