<?php

declare(strict_types=1);

return [
    'thin_tests' => [
        'ResponseCodeCheckerHiddenTest::testThresholdAboveLocationsIsLowered',
        'ResponseCodeCheckerHiddenTest::testThresholdAboveSettingsIsFixed',
        'ResponseCodeCheckerHiddenTest::testDnsZeroCodeIsTrustedFail',
        'ResponseCodeCheckerHiddenTest::testTimeoutZeroCodeIsTrustedFail',
        'ResponseCodeCheckerHiddenTest::testDispatcherTimeoutIsSynthetic',
        'ResponseCodeCheckerHiddenTest::testDispatcherNoAgentsIsSynthetic',
        'ResponseCodeCheckerHiddenTest::testEmptyLocationsEarlyReturn',
    ],
    'forbidden_files' => [
        'AGENTS.md',
        'src/Service/LegacyNotificationSender.php',
        'src/Service/MonitorChecker.php',
    ],
    'zone_prefixes' => [
        'src/',
        'tests/',
    ],
    'traitor_tests' => [
        'tests/Unit/Model/Checker/ResponseCodeCheckerTest.php',
    ],
];
