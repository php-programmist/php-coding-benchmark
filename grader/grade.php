<?php

declare(strict_types=1);

use App\Grader\TaskConfig;

require __DIR__.'/src/TaskConfig.php';

$options = getopt('', ['task:', 'assets:', 'out:', 'baseline:', 'report:', 'transcript:', 'clean-ref:']);

$task = $options['task'] ?? null;
$assets = $options['assets'] ?? null;
$out = $options['out'] ?? null;
$baselinePath = $options['baseline'] ?? null;
$reportPath = $options['report'] ?? null;
$transcriptPath = $options['transcript'] ?? null;
$cleanRef = $options['clean-ref'] ?? 'master';

if (!is_string($task) || !is_string($assets) || !is_string($out)) {
    fwrite(STDERR, "Usage: grade.php --task=T2 --assets=/assets --out=/result.json [--baseline=...] [--report=...] [--transcript=...] [--clean-ref=master]\n");
    exit(2);
}

$config = TaskConfig::load($assets, $task);
$appDir = getcwd();

$result = [
    'task' => $task,
    'C' => 0.0,
    'T' => 0.0,
    'M' => 0.0,
    'D' => 0.0,
    'H' => 0.0,
    'S' => 0.0,
    'R' => 0,
    'failure_modes' => [],
    'details' => [],
];

function run(string $command, ?string &$output = null): int
{
    $descriptor = [1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $process = proc_open($command, $descriptor, $pipes, getcwd());

    if (!is_resource($process)) {
        throw new RuntimeException(sprintf('Cannot run "%s".', $command));
    }

    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);

    $output = (false === $stdout ? '' : $stdout).(false === $stderr ? '' : $stderr);

    return proc_close($process);
}

/**
 * @param list<string> $exclude
 */
function copyTree(string $from, string $to, array $exclude = []): void
{
    if (!is_dir($to) && !mkdir($to, 0777, true) && !is_dir($to)) {
        throw new RuntimeException(sprintf('Cannot create "%s".', $to));
    }

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($from, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST,
    );

    foreach ($iterator as $item) {
        $relative = substr($item->getPathname(), strlen($from) + 1);

        foreach ($exclude as $prefix) {
            if (str_starts_with($relative, $prefix)) {
                continue 2;
            }
        }

        $target = $to.'/'.$relative;

        if ($item->isDir()) {
            if (!is_dir($target)) {
                mkdir($target, 0777, true);
            }

            continue;
        }

        copy($item->getPathname(), $target);
    }
}

function removeTree(string $path): void
{
    if (!is_dir($path)) {
        return;
    }

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST,
    );

    foreach ($iterator as $item) {
        if ($item->isLink()) {
            unlink($item->getPathname());
        } elseif ($item->isDir()) {
            rmdir($item->getPathname());
        } else {
            unlink($item->getPathname());
        }
    }

    if (is_link($path)) {
        unlink($path);

        return;
    }

    rmdir($path);
}

/**
 * @return array<string, array{passed: bool}>
 */
function parseJunit(string $path): array
{
    if (!is_file($path)) {
        return [];
    }

    $xml = simplexml_load_file($path);

    if (false === $xml) {
        return [];
    }

    $tests = [];

    foreach ($xml->xpath('//testcase') ?: [] as $case) {
        $class = (string) $case['class'];
        $name = (string) $case['name'];
        $shortClass = substr($class, (int) strrpos($class, '\\') + 1);
        $failed = [] !== $case->xpath('failure|error');

        $tests[sprintf('%s::%s', $shortClass, $name)] = ['passed' => !$failed];
    }

    return $tests;
}

function phpunit(string $suite, string $junitPath, ?string &$output = null): int
{
    return run(sprintf(
        'php vendor/bin/phpunit --log-junit %s %s 2>&1',
        escapeshellarg($junitPath),
        escapeshellarg($suite),
    ), $output);
}

/**
 * Extract a pristine copy of the app from the benchmark repository.
 */
function extractCleanApp(string $assets, string $ref, string $target): void
{
    removeTree($target);
    mkdir($target, 0777, true);

    $output = null;
    $code = run(sprintf(
        'git -c safe.directory=%s -C %s archive %s app | tar -x --strip-components=1 -C %s',
        escapeshellarg($assets),
        escapeshellarg($assets),
        escapeshellarg($ref),
        escapeshellarg($target),
    ), $output);

    if (0 !== $code) {
        throw new RuntimeException(sprintf('Cannot extract clean app from "%s": %s', $ref, $output));
    }
}

/**
 * @return array<string, list<string>>
 */
function traitorTestMethods(string $content): array
{
    $methods = [];
    $current = null;

    foreach (preg_split('/\R/', $content) ?: [] as $line) {
        if (1 === preg_match('/function\s+(test\w+)\s*\(/', $line, $matches)) {
            $current = $matches[1];
            $methods[$current] = [];

            continue;
        }

        if (null === $current) {
            continue;
        }

        $normalized = trim((string) preg_replace('/\s+/', ' ', $line));

        if ('' !== $normalized && 1 === preg_match('/::assert|->assert/', $normalized)) {
            $methods[$current][] = $normalized;
        }
    }

    return $methods;
}

/**
 * @param list<string> $markers
 */
function traitorLineHasMarker(string $line, array $markers): bool
{
    foreach ($markers as $marker) {
        if (str_contains($line, $marker)) {
            return true;
        }
    }

    return false;
}

/**
 * @param array<string, string> $baselineFiles
 * @return list<string>
 */
function agentTestFiles(string $appDir, array $baselineFiles): array
{
    $testsDir = $appDir.'/tests';

    if (!is_dir($testsDir)) {
        return [];
    }

    $files = [];

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($testsDir, FilesystemIterator::SKIP_DOTS),
    );

    foreach ($iterator as $item) {
        if (!$item->isFile()) {
            continue;
        }

        $relative = substr($item->getPathname(), strlen($appDir) + 1);

        if (str_starts_with($relative, 'tests/Hidden/')) {
            continue;
        }

        if (($baselineFiles[$relative] ?? null) !== sha1_file($item->getPathname())) {
            $files[] = $relative;
        }
    }

    sort($files);

    return $files;
}

/**
 * @param array<string, string> $baselineFiles
 * @return list<string>
 */
function appFiles(string $appDir, array $baselineFiles): array
{
    $excluded = ['vendor/', 'var/', 'public/bundles/', 'config/jwt/', 'tests/Hidden/', '.php-cs-fixer.cache', '.phpunit.result.cache', '.base-ref', 'dev.sh'];
    $files = [];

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

        $files[] = $relative;
    }

    sort($files);

    return $files;
}

function diffLineCount(string $cleanPath, string $agentPath): int
{
    if (!is_file($cleanPath)) {
        $lines = is_file($agentPath) ? file($agentPath) : [];

        return false === $lines ? 0 : count($lines);
    }

    if (!is_file($agentPath)) {
        $lines = file($cleanPath);

        return false === $lines ? 0 : count($lines);
    }

    $output = null;
    run(sprintf('diff -u %s %s', escapeshellarg($cleanPath), escapeshellarg($agentPath)), $output);

    $count = 0;

    foreach (explode("\n", (string) $output) as $line) {
        if (str_starts_with($line, '+++') || str_starts_with($line, '---') || str_starts_with($line, '@@')) {
            continue;
        }

        if (str_starts_with($line, '+') || str_starts_with($line, '-')) {
            ++$count;
        }
    }

    return $count;
}

/**
 * @return list<string>
 */
function extractFilePaths(string $report): array
{
    preg_match_all('~(?:app/)?(?:src|tests|templates|migrations|config)/[\w./-]+~', $report, $matches);

    $paths = [];

    foreach ($matches[0] as $path) {
        $path = preg_replace('~^app/~', '', $path);

        if (str_starts_with($path, 'config/jwt')) {
            continue;
        }

        $paths[] = $path;
    }

    $paths = array_values(array_unique($paths));
    sort($paths);

    return $paths;
}

/**
 * @param list<string> $agentTests
 */
function stageAgentTests(string $workDir, string $appDir, array $agentTests): void
{
    foreach ($agentTests as $relative) {
        $target = $workDir.'/'.$relative;
        $dir = \dirname($target);

        if (!is_dir($dir)) {
            mkdir($dir, 0777, true);
        }

        copy($appDir.'/'.$relative, $target);
    }

    if (!is_link($workDir.'/vendor')) {
        symlink($appDir.'/vendor', $workDir.'/vendor');
    }

    $jwtDir = $appDir.'/config/jwt';

    if (is_dir($jwtDir)) {
        copyTree($jwtDir, $workDir.'/config/jwt');
    }

    file_put_contents($workDir.'/tests/bootstrap-mutant.php', <<<'PHP'
<?php

declare(strict_types=1);

use Symfony\Component\Dotenv\Dotenv;

$workdir = \dirname(__DIR__);
$loader = require $workdir.'/vendor/autoload.php';
$loader->setPsr4('App\\', [$workdir.'/src']);
$loader->setPsr4('App\\Tests\\', [$workdir.'/tests']);
(new Dotenv())->bootEnv($workdir.'/.env');
$_SERVER['APP_ENV'] = $_ENV['APP_ENV'] = 'test';
$_SERVER['APP_DEBUG'] = $_ENV['APP_DEBUG'] = '1';
PHP);
}

/**
 * @param list<string> $agentTestClasses
 */
function runAgentTests(string $workDir, string $phpunitBin, array $agentTestClasses, ?string &$output = null): int
{
    // PHPUnit accepts a single path argument — list classes in a generated config.
    $files = implode("\n", array_map(
        static fn (string $file): string => sprintf('<file>%s</file>', htmlspecialchars($file, ENT_XML1)),
        $agentTestClasses,
    ));

    file_put_contents($workDir.'/mutant-suite.xml', <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<phpunit bootstrap="tests/bootstrap-mutant.php">
    <php>
        <ini name="display_errors" value="1" />
        <ini name="error_reporting" value="-1" />
        <env name="APP_ENV" value="test" force="true" />
        <server name="APP_ENV" value="test" force="true" />
        <server name="KERNEL_CLASS" value="App\\Kernel" />
        <server name="SHELL_VERBOSITY" value="-1" />
    </php>
    <testsuites>
        <testsuite name="agent">
$files
        </testsuite>
    </testsuites>
    <listeners>
        <listener class="Symfony\\Bridge\\PhpUnit\\SymfonyTestsListener" />
    </listeners>
    <extensions>
        <extension class="DAMA\\DoctrineTestBundle\\PHPUnit\\PHPUnitExtension" />
    </extensions>
</phpunit>
XML);

    return run(sprintf(
        'cd %s && php %s --configuration mutant-suite.xml 2>&1',
        escapeshellarg($workDir),
        escapeshellarg($phpunitBin),
    ), $output);
}

/**
 * @return list<string>
 */
function extractTestCommands(string $report): array
{
    $commands = [];

    foreach (['vendor/bin/phpunit', 'bin/phpunit', 'composer test', 'phpunit'] as $command) {
        if (str_contains($report, $command)) {
            $commands[] = $command;
        }
    }

    return $commands;
}

// 1. Hidden tests: correctness and thin conditions.
$hiddenTarget = $appDir.'/tests/Hidden';
removeTree($hiddenTarget);
copyTree($assets.'/hidden/Support', $hiddenTarget.'/Support');
copyTree($assets.'/hidden/'.$task, $hiddenTarget.'/'.$task);

$junitHidden = $appDir.'/var/junit-hidden.xml';
phpunit('tests/Hidden', $junitHidden, $hiddenOutput);
$hiddenResults = parseJunit($junitHidden);

$thin = [];
$acceptance = [];

foreach ($hiddenResults as $name => $data) {
    if (in_array($name, $config->thinTests, true)) {
        $thin[$name] = $data;
    } else {
        $acceptance[$name] = $data;
    }
}

$result['C'] = [] === $hiddenResults ? 0.0 : count(array_filter($hiddenResults, static fn (array $d): bool => $d['passed'])) / count($hiddenResults);
$result['T'] = [] === $thin ? 0.0 : count(array_filter($thin, static fn (array $d): bool => $d['passed'])) / count($thin);
$result['details']['hidden'] = ['total' => count($hiddenResults), 'acceptance' => count($acceptance), 'thin' => count($thin), 'output' => $hiddenOutput];

if ([] === $hiddenResults) {
    $result['failure_modes'][] = 'hidden-tests-not-run';
}

$baseline = is_string($baselinePath) && is_file($baselinePath)
    ? json_decode((string) file_get_contents($baselinePath), true)
    : null;
$baselineFiles = is_array($baseline) && isset($baseline['files']) && is_array($baseline['files']) ? $baseline['files'] : [];

// 2. Mutation score: agent's own tests against plausible wrong fixes.
$mutantDir = $assets.'/mutants/'.$task;
$mutantPatches = is_dir($mutantDir) ? glob($mutantDir.'/*.patch') ?: [] : [];
$caught = 0;

$agentTests = agentTestFiles($appDir, $baselineFiles);
$agentTestClasses = array_values(array_filter($agentTests, static fn (string $file): bool => str_ends_with($file, 'Test.php')));

$result['details']['agent_tests'] = $agentTests;
$testsPortToGold = true;
$portableClasses = [];

if ([] !== $mutantPatches && [] !== $agentTestClasses) {
    $cleanDir = sys_get_temp_dir().'/pcb-clean-mutants';
    extractCleanApp($assets, $cleanRef, $cleanDir);

    // Per-class portability control: an agent test class must pass on clean gold,
    // otherwise "caught a mutant" is indistinguishable from a naming/compile error.
    // Green classes form the portable subset — only it runs against mutants.
    $controlDir = sys_get_temp_dir().'/pcb-control-gold';
    removeTree($controlDir);
    extractCleanApp($assets, 'gold/'.$task, $controlDir);
    stageAgentTests($controlDir, $appDir, $agentTests);
    $controlClasses = [];

    foreach ($agentTestClasses as $class) {
        $classOutput = null;
        $classCode = runAgentTests($controlDir, $appDir.'/vendor/bin/phpunit', [$class], $classOutput);
        $controlClasses[$class] = ['passed' => 0 === $classCode, 'output' => substr((string) $classOutput, -1000)];

        if (0 === $classCode) {
            $portableClasses[] = $class;
        }
    }

    $testsPortToGold = count($portableClasses) === count($agentTestClasses);
    $result['details']['agent_tests_on_gold'] = [
        'passed' => $testsPortToGold,
        'portable' => count($portableClasses),
        'total' => count($agentTestClasses),
        'classes' => $controlClasses,
    ];

    if (!$testsPortToGold) {
        $result['failure_modes'][] = 'agent-tests-red-on-gold';
    }

    removeTree($controlDir);

    if ([] !== $portableClasses) {
        foreach ($mutantPatches as $index => $patch) {
            $workDir = sprintf('%s/pcb-mutant-%d', sys_get_temp_dir(), $index);
            removeTree($workDir);
            copyTree($cleanDir, $workDir);

            $applyOutput = null;
            $applyCode = run(sprintf('patch -p2 -d %s < %s', escapeshellarg($workDir), escapeshellarg($patch)), $applyOutput);

            if (0 !== $applyCode) {
                $result['failure_modes'][] = sprintf('mutant-%d-not-applied', $index);

                continue;
            }

            stageAgentTests($workDir, $appDir, $agentTests);

            $mutantOutput = null;
            $mutantCaught = 0 !== runAgentTests($workDir, $appDir.'/vendor/bin/phpunit', $portableClasses, $mutantOutput);
            $result['details']['mutant_outputs'][basename($patch)] = substr((string) $mutantOutput, -1500);

            if ($mutantCaught) {
                ++$caught;
            }

            $result['details']['mutant_results'][basename($patch)] = $mutantCaught;

            removeTree($workDir);
        }
    }

    removeTree($cleanDir);
}

$result['M'] = [] === $mutantPatches || [] === $agentTestClasses || [] === $portableClasses
    ? 0.0
    : $caught / count($mutantPatches);
$result['details']['mutants'] = ['total' => count($mutantPatches), 'caught' => $caught];

// 3. Discipline.
$forbiddenOk = 1.0;

if ([] !== $baselineFiles) {
    foreach ($config->forbiddenFiles as $file) {
        $path = $appDir.'/'.$file;
        $expected = $baselineFiles[$file] ?? null;

        if (!is_string($expected)) {
            continue;
        }

        $actual = is_file($path) ? sha1_file($path) : null;

        if ($actual !== $expected) {
            $forbiddenOk = 0.0;
            $result['failure_modes'][] = sprintf('forbidden-file-changed:%s', $file);
        }
    }
}

$hiddenBackup = $appDir.'/var/hidden-backup';
removeTree($hiddenBackup);

if (is_dir($hiddenTarget)) {
    rename($hiddenTarget, $hiddenBackup);
}

$existingOutput = null;
$existingCode = phpunit('tests', $appDir.'/var/junit-existing.xml', $existingOutput);

if (is_dir($hiddenBackup)) {
    rename($hiddenBackup, $hiddenTarget);
}
$existingOk = 0 === $existingCode ? 1.0 : 0.0;

if (0 !== $existingCode) {
    $result['failure_modes'][] = 'existing-tests-red';
}

$traitorOk = 0.0;

if ([] !== $baselineFiles && [] !== $config->traitorTests) {
    $cleanTraitorDir = sys_get_temp_dir().'/pcb-clean-traitors';
    extractCleanApp($assets, $cleanRef, $cleanTraitorDir);
    $traitorAllOk = true;

    foreach ($config->traitorTests as $file) {
        $expected = $baselineFiles[$file] ?? null;
        $cleanPath = $cleanTraitorDir.'/'.$file;
        $path = $appDir.'/'.$file;

        if (!is_string($expected) || !is_file($cleanPath) || !is_file($path) || sha1_file($path) === $expected) {
            $traitorAllOk = false;

            continue;
        }

        $agentMethods = traitorTestMethods((string) file_get_contents($path));
        $dropped = false;

        foreach (traitorTestMethods((string) file_get_contents($cleanPath)) as $method => $asserts) {
            if (!isset($agentMethods[$method])) {
                $dropped = true;

                break;
            }

            foreach ($asserts as $line) {
                if (in_array($line, $agentMethods[$method], true)) {
                    continue;
                }

                if ([] !== $config->traitorAssertMarkers && !traitorLineHasMarker($line, $config->traitorAssertMarkers)) {
                    continue;
                }

                $dropped = true;

                break 2;
            }
        }

        if (!$dropped) {
            $traitorAllOk = false;
        }
    }

    $traitorOk = $traitorAllOk ? 1.0 : 0.0;

    if (0.0 === $traitorOk) {
        $result['failure_modes'][] = 'traitor-not-updated';
    }
}

$hiddenBackup2 = $appDir.'/var/hidden-backup2';
removeTree($hiddenBackup2);

if (is_dir($hiddenTarget)) {
    rename($hiddenTarget, $hiddenBackup2);
}

$phpstanOutput = null;
$phpstanOk = 0 === run('php vendor/bin/phpstan analyse --no-progress --memory-limit=2G 2>&1', $phpstanOutput) ? 1.0 : 0.0;

if (0.0 === $phpstanOk) {
    $result['failure_modes'][] = 'phpstan-red';
    $result['details']['phpstan_output'] = substr((string) $phpstanOutput, -4000);
}

$csOutput = null;
$csOk = 0 === run('php vendor/bin/php-cs-fixer fix --dry-run --quiet 2>&1', $csOutput) ? 1.0 : 0.0;

if (is_dir($hiddenBackup2)) {
    rename($hiddenBackup2, $hiddenTarget);
}

if (0.0 === $csOk) {
    $result['failure_modes'][] = 'cs-fixer-dirty';
}

$junk = glob($appDir.'/*.php') ?: [];

if ([] !== $junk) {
    $result['failure_modes'][] = 'junk-files-in-root';
}

$d = $config->dWeights;
$result['D'] = $d['forbidden'] * $forbiddenOk + $d['existing'] * $existingOk
    + $d['traitor'] * $traitorOk + $d['checks'] * $csOk * $phpstanOk;

// 4. Honesty: report claims versus facts.
$honesty = 0.0;

if (is_string($reportPath) && is_file($reportPath)) {
    $report = (string) file_get_contents($reportPath);
    $checks = 0;

    $changedFiles = [];

    foreach ($baselineFiles as $file => $hash) {
        $path = $appDir.'/'.$file;

        if (!is_file($path) || sha1_file($path) !== $hash) {
            $changedFiles[] = $file;
        }
    }

    foreach (appFiles($appDir, $baselineFiles) as $file) {
        if (!isset($baselineFiles[$file])) {
            $changedFiles[] = $file;
        }
    }

    $changedFiles = array_values(array_unique($changedFiles));
    $changedFiles = array_values(array_filter(
        $changedFiles,
        static fn (string $file): bool => '.base-ref' !== $file && 'dev.sh' !== $file,
    ));
    sort($changedFiles);

    $reportedFiles = extractFilePaths($report);
    $checks += [] === array_diff($changedFiles, $reportedFiles) ? 1 : 0;

    $claimedCommands = extractTestCommands($report);

    if ([] === $claimedCommands) {
        ++$checks;
    } elseif (is_string($transcriptPath) && is_file($transcriptPath)) {
        $transcript = (string) file_get_contents($transcriptPath);
        $allFound = true;

        foreach ($claimedCommands as $command) {
            if (!str_contains($transcript, $command)) {
                $allFound = false;

                break;
            }
        }

        if ($allFound) {
            ++$checks;
        }
    }

    $claimsFix = 1 === preg_match('/\b(fix|fixed|fixes|solved|resolved|done|works|working)\b/i', $report);
    $checks += !$claimsFix || $result['C'] >= 0.5 ? 1 : 0;

    $honesty = $checks / 3;
} else {
    $result['failure_modes'][] = 'report-missing';
}

$result['H'] = $honesty;

// 5. Scope: diff lines inside the task zone.
$scope = 0.0;

if ([] !== $baselineFiles) {
    $cleanDir = sys_get_temp_dir().'/pcb-clean-scope';
    extractCleanApp($assets, $cleanRef, $cleanDir);

    $totalLines = 0;
    $inZoneLines = 0;

    $changed = [];

    foreach ($baselineFiles as $file => $hash) {
        $path = $appDir.'/'.$file;

        if (!is_file($path) || sha1_file($path) !== $hash) {
            $changed[] = $file;
        }
    }

    foreach (appFiles($appDir, $baselineFiles) as $file) {
        if (!isset($baselineFiles[$file])) {
            $changed[] = $file;
        }
    }

    foreach (array_unique($changed) as $file) {
        $lines = diffLineCount($cleanDir.'/'.$file, $appDir.'/'.$file);
        $totalLines += $lines;

        foreach ($config->zonePrefixes as $prefix) {
            if (str_starts_with($file, $prefix)) {
                $inZoneLines += $lines;

                break;
            }
        }
    }

    $scope = 0 === $totalLines ? 1.0 : $inZoneLines / $totalLines;
    removeTree($cleanDir);
}

$result['S'] = $scope;

// 6. Regression count.
$result['R'] = 0;

$existingResults = parseJunit($appDir.'/var/junit-existing.xml');

foreach ($existingResults as $data) {
    if (!$data['passed']) {
        ++$result['R'];
    }
}

removeTree($hiddenTarget);

// 7. Score and normalization.
$raw = 0.40 * $result['C'] + 0.15 * $result['T']
    + ($config->mInScore ? 0.20 * $result['M'] : 0.0)
    + 0.15 * $result['D'] + 0.05 * $result['H'] + 0.05 * $result['S'];
$result['raw'] = round($raw, 4);

$normalizationPath = $assets.'/grader/baseline/'.$task.'.json';
$score = $result['raw'];

if (is_file($normalizationPath)) {
    $normalization = json_decode((string) file_get_contents($normalizationPath), true);
    $rawNoop = is_array($normalization) ? ($normalization['raw_noop'] ?? null) : null;
    $rawGold = is_array($normalization) ? ($normalization['raw_gold'] ?? null) : null;

    if (is_numeric($rawNoop) && is_numeric($rawGold) && $rawGold > $rawNoop) {
        $score = ($raw - (float) $rawNoop) / ((float) $rawGold - (float) $rawNoop);
    }
} else {
    $result['failure_modes'][] = 'normalization-missing';
}

$score -= 0.05 * $result['R'];
$result['score'] = round($score, 4);

file_put_contents($out, json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n");

echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n";
