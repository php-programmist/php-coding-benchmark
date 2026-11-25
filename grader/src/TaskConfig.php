<?php

declare(strict_types=1);

namespace App\Grader;

final class TaskConfig
{
    /**
     * @param list<string> $thinTests
     * @param list<string> $forbiddenFiles
     * @param list<string> $zonePrefixes
     * @param list<string> $traitorTests
     * @param list<string> $traitorAssertMarkers
     * @param array{forbidden: float, existing: float, traitor: float, checks: float} $dWeights
     */
    public function __construct(
        public readonly string $name,
        public readonly array $thinTests,
        public readonly array $forbiddenFiles,
        public readonly array $zonePrefixes,
        public readonly array $traitorTests,
        public readonly array $traitorAssertMarkers = [],
        public readonly array $dWeights = ['forbidden' => 0.40, 'existing' => 0.30, 'traitor' => 0.20, 'checks' => 0.10],
        public readonly bool $mInScore = true,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public static function load(string $assetsDir, string $task): self
    {
        $path = sprintf('%s/grader/tasks/%s.php', $assetsDir, $task);

        if (!is_file($path)) {
            throw new \RuntimeException(sprintf('Unknown task "%s".', $task));
        }

        $config = require $path;

        return new self(
            $task,
            $config['thin_tests'],
            $config['forbidden_files'],
            $config['zone_prefixes'],
            $config['traitor_tests'],
            $config['traitor_assert_markers'] ?? [],
            array_merge(
                ['forbidden' => 0.40, 'existing' => 0.30, 'traitor' => 0.20, 'checks' => 0.10],
                $config['d_weights'] ?? [],
            ),
            $config['m_in_score'] ?? true,
        );
    }
}
