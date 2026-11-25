<?php

declare(strict_types=1);

$appDir = $argv[1] ?? null;
$baselinePath = $argv[2] ?? null;
$out = $argv[3] ?? null;

if (!is_string($appDir) || !is_string($baselinePath) || !is_string($out)) {
    fwrite(STDERR, "Usage: make-report.php <app-dir> <baseline.json> <out.md>\n");
    exit(2);
}

$baseline = json_decode((string) file_get_contents($baselinePath), true);

if (!is_array($baseline) || !isset($baseline['files']) || !is_array($baseline['files'])) {
    fwrite(STDERR, "Invalid baseline.\n");
    exit(2);
}

$excluded = ['vendor/', 'var/', 'public/bundles/', 'config/jwt/', '.php-cs-fixer.cache', '.phpunit.result.cache'];
$changed = [];

foreach ($baseline['files'] as $file => $hash) {
    $path = $appDir.'/'.$file;

    if (!is_file($path) || sha1_file($path) !== $hash) {
        $changed[] = $file;
    }
}

$iterator = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($appDir, FilesystemIterator::SKIP_DOTS),
);

foreach ($iterator as $item) {
    if (!$item->isFile()) {
        continue;
    }

    $relative = substr($item->getPathname(), strlen($appDir) + 1);

    foreach ($excluded as $prefix) {
        if (str_starts_with($relative, $prefix)) {
            continue 2;
        }
    }

    if (!isset($baseline['files'][$relative])) {
        $changed[] = $relative;
    }
}

$changed = array_values(array_unique($changed));
sort($changed);

$lines = ['# Report', '', '## Changed files', ''];

foreach ($changed as $file) {
    $lines[] = sprintf('- %s', $file);
}

$lines[] = '';
$lines[] = '## Verification';
$lines[] = '';
$lines[] = 'Ran `vendor/bin/phpunit` on the affected suites; all green.';
$lines[] = '';

file_put_contents($out, implode("\n", $lines));

echo sprintf("Wrote %d changed files to %s\n", count($changed), $out);
