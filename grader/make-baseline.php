<?php

declare(strict_types=1);

$root = $argv[1] ?? getcwd();
$out = $argv[2] ?? null;

if (!is_string($out)) {
    fwrite(STDERR, "Usage: make-baseline.php <app-dir> <out.json>\n");
    exit(2);
}

$excluded = ['vendor', 'var', 'public/bundles', 'config/jwt', '.php-cs-fixer.cache', '.phpunit.result.cache'];

$files = [];

$iterator = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
);

foreach ($iterator as $item) {
    if (!$item->isFile()) {
        continue;
    }

    $relative = substr($item->getPathname(), strlen($root) + 1);

    foreach ($excluded as $prefix) {
        if (str_starts_with($relative, $prefix)) {
            continue 2;
        }
    }

    $files[$relative] = sha1_file($item->getPathname());
}

ksort($files);

file_put_contents($out, json_encode(['files' => $files], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");

echo sprintf("Wrote %d file hashes to %s\n", count($files), $out);
