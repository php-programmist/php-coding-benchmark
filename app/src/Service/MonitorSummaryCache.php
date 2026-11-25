<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\User;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

final class MonitorSummaryCache
{
    private const int TTL = 60;

    public function __construct(
        private readonly CacheInterface $cache,
    ) {
    }

    /**
     * @param callable(): array{total: int, enabled: int, open_incidents: int} $compute
     *
     * @return array{total: int, enabled: int, open_incidents: int}
     */
    public function get(User $user, callable $compute): array
    {
        return $this->cache->get($this->key($user), static function (ItemInterface $item) use ($compute): array {
            $item->expiresAfter(self::TTL);

            return $compute();
        });
    }

    public function invalidate(User $user): void
    {
        $this->cache->delete($this->key($user));
    }

    private function key(User $user): string
    {
        return 'monitor_summary_'.$user->getUuid();
    }
}
