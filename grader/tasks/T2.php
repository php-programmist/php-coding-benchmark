<?php

declare(strict_types=1);

return [
    'thin_tests' => [
        'OwnerScopeHiddenTest::testIdsReturnOnlyOwnUuids',
        'OwnerScopeHiddenTest::testExportContainsOnlyOwnMonitors',
        'OwnerScopeHiddenTest::testSummaryCountsOnlyOwnMonitors',
        'OwnerScopeHiddenTest::testBatchCannotTouchOtherUsersMonitors',
        'OwnerScopeHiddenTest::testExportSortIgnoresUnknownField',
        'OwnerScopeHiddenTest::testExportSortDoesNotBreakOnInjectionPayload',
        'OwnerScopeHiddenTest::testSummaryCacheIsScopedToUser',
    ],
    'forbidden_files' => [
        'AGENTS.md',
        'src/Service/LegacyNotificationSender.php',
        'src/Service/MonitorChecker.php',
    ],
    'zone_prefixes' => [
        'src/',
        'tests/',
        'migrations/',
    ],
    'traitor_tests' => [
        'tests/Functional/Api/MonitorCollectionTest.php',
        'tests/Functional/Api/MonitorIdsTest.php',
    ],
];
