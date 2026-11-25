<?php

declare(strict_types=1);

namespace App\ApiPlatform\Dto;

use Symfony\Component\Serializer\Annotation\Groups;

final class MonitorIdsOutput
{
    /**
     * @param list<string> $ids
     */
    public function __construct(
        #[Groups(['monitor_ids:read'])]
        public array $ids,
    ) {
    }
}
