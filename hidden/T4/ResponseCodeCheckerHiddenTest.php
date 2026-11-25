<?php

declare(strict_types=1);

namespace App\Tests\Hidden\T4;

use App\Model\Checker\LocationResult;
use App\Model\Checker\MonitorCheckState;
use App\Model\Checker\MonitorGeoResponseMessage;
use App\Model\Checker\MonitorResponseLocation;
use App\Model\Checker\OpenIncident;
use App\Model\Checker\ResponseCodeChecker;
use App\Model\Enum\LocationSyntheticErrorEnum;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

final class ResponseCodeCheckerHiddenTest extends TestCase
{
    public function testSuccessCodeNoOpenIncidents(): void
    {
        $monitor = $this->monitor(threshold: 3, configuredLocationsCount: 3);
        $message = $this->message([
            $this->location(1, 200),
            $this->location(2, 200),
            $this->location(3, 200),
        ]);

        $incidents = new RecordingIncidentManager();
        $this->checker($incidents)->initCheck($monitor, $message);

        self::assertTrue($monitor->getOk());
        self::assertSame(0, $monitor->getFailLocationsCount());
        self::assertSame(3, $monitor->getTotalLocationsCount());
        self::assertFalse($monitor->isIncompleteResult());
        self::assertCount(0, $incidents->openedIncidents);
        self::assertSame('2025-01-01T12:05:00+00:00', $monitor->getNextCheck()?->format('c'));
    }

    public function testSuccessCodeWithOpenIncidentClosesIt(): void
    {
        $monitor = $this->monitor(threshold: 3, configuredLocationsCount: 3, ok: false);
        $message = $this->message([
            $this->location(1, 200),
            $this->location(2, 200),
            $this->location(3, 200),
        ]);

        $incidents = new RecordingIncidentManager();
        $incidents->openIncidentsToReturn = [new OpenIncident(new \DateTimeImmutable('2025-01-01T11:50:00Z'))];
        $this->checker($incidents)->initCheck($monitor, $message);

        self::assertTrue($monitor->getOk());
        self::assertCount(0, $incidents->openedIncidents);
        self::assertCount(1, $incidents->closedBatches);
    }

    public function testError500NoOpenIncidentsOpensIncident(): void
    {
        $monitor = $this->monitor(threshold: 3, configuredLocationsCount: 3);
        $message = $this->message([
            $this->location(1, 500),
            $this->location(2, 500),
            $this->location(3, 500),
        ]);

        $incidents = new RecordingIncidentManager();
        $this->checker($incidents)->initCheck($monitor, $message);

        self::assertFalse($monitor->getOk());
        self::assertSame(3, $monitor->getFailLocationsCount());
        self::assertSame(3, $monitor->getTotalLocationsCount());
        self::assertFalse($monitor->isIncompleteResult());
        self::assertCount(1, $incidents->openedIncidents);
        self::assertFalse($incidents->openRequests[0]->incompleteFail);
        self::assertFalse($incidents->openRequests[0]->unknownResult);
    }

    public function testError500WithOpenIncidentNoNewIncident(): void
    {
        $monitor = $this->monitor(threshold: 3, configuredLocationsCount: 3, ok: true);
        $message = $this->message([
            $this->location(1, 500),
            $this->location(2, 500),
            $this->location(3, 500),
        ]);

        $incidents = new RecordingIncidentManager();
        $incidents->openIncidentsToReturn = [new OpenIncident(new \DateTimeImmutable('2025-01-01T11:50:00Z'))];
        $this->checker($incidents)->initCheck($monitor, $message);

        self::assertFalse($monitor->getOk());
        self::assertCount(0, $incidents->openedIncidents);
        self::assertCount(0, $incidents->closedBatches);
    }

    public function testIncidentOpensWhenSyntheticReducesEffectiveThreshold(): void
    {
        $monitor = $this->monitor(threshold: 7, configuredLocationsCount: 7);

        $locations = [];
        for ($i = 1; $i <= 6; ++$i) {
            $locations[] = $this->location($i, 0, 'no such host', 200);
        }
        $locations[] = $this->location(7, 0, LocationSyntheticErrorEnum::DispatcherTimeout->value);

        $incidents = new RecordingIncidentManager();
        $this->checker($incidents)->initCheck($monitor, $this->message($locations));

        self::assertFalse($monitor->getOk());
        self::assertSame(6, $monitor->getFailLocationsCount());
        self::assertSame(6, $monitor->getTotalLocationsCount());
        self::assertTrue($monitor->isIncompleteResult());
        self::assertCount(7, $monitor->getLastResults());
        self::assertCount(1, $incidents->openedIncidents);
        self::assertTrue($incidents->openRequests[0]->incompleteFail);
    }

    public function testAllSyntheticDoesNotTouchMonitor(): void
    {
        $previousLastCheck = new \DateTimeImmutable('2024-12-31T23:59:00Z');
        $previousResults = [new LocationResult(1, 'down', 500, 'previous')];

        $monitor = $this->monitor(
            threshold: 3,
            configuredLocationsCount: 3,
            ok: false,
            failLocationsCount: 5,
            totalLocationsCount: 7,
            incompleteResult: true,
            lastResults: $previousResults,
            lastMessage: 'previous',
            lastCheck: $previousLastCheck,
        );

        $message = $this->message([
            $this->location(1, 0, LocationSyntheticErrorEnum::DispatcherTimeout->value),
            $this->location(2, 0, LocationSyntheticErrorEnum::DispatcherTimeout->value),
            $this->location(3, 0, LocationSyntheticErrorEnum::DispatcherNoAgents->value),
        ]);

        $incidents = new RecordingIncidentManager();
        $this->checker($incidents)->initCheck($monitor, $message);

        self::assertFalse($monitor->getOk());
        self::assertSame(5, $monitor->getFailLocationsCount());
        self::assertSame(7, $monitor->getTotalLocationsCount());
        self::assertTrue($monitor->isIncompleteResult());
        self::assertSame($previousResults, $monitor->getLastResults());
        self::assertSame('previous', $monitor->getLastMessage());
        self::assertSame($previousLastCheck, $monitor->getLastCheck());
        self::assertSame('2025-01-01T12:05:00+00:00', $monitor->getNextCheck()?->format('c'));
        self::assertCount(0, $incidents->openedIncidents);
        self::assertCount(0, $incidents->closedBatches);
    }

    public function testEffectiveThresholdAllowsMonitorOkWhenSyntheticReplacedBySuccess(): void
    {
        $monitor = $this->monitor(threshold: 2, configuredLocationsCount: 3);
        $message = $this->message([
            $this->location(1, 0, LocationSyntheticErrorEnum::DispatcherTimeout->value),
            $this->location(2, 0, LocationSyntheticErrorEnum::DispatcherSendFailed->value),
            $this->location(3, 200),
        ]);

        $incidents = new RecordingIncidentManager();
        $this->checker($incidents)->initCheck($monitor, $message);

        self::assertTrue($monitor->getOk());
        self::assertSame(0, $monitor->getFailLocationsCount());
        self::assertSame(1, $monitor->getTotalLocationsCount());
        self::assertTrue($monitor->isIncompleteResult());
        self::assertCount(0, $incidents->openedIncidents);
    }

    public function testEffectiveThresholdOpensIncidentWhenLastNonSyntheticFails(): void
    {
        $monitor = $this->monitor(threshold: 3, configuredLocationsCount: 3);
        $message = $this->message([
            $this->location(1, 0, LocationSyntheticErrorEnum::DispatcherTimeout->value),
            $this->location(2, 0, LocationSyntheticErrorEnum::DispatcherTimeout->value),
            $this->location(3, 0, 'no such host', 200),
        ]);

        $incidents = new RecordingIncidentManager();
        $this->checker($incidents)->initCheck($monitor, $message);

        self::assertFalse($monitor->getOk());
        self::assertSame(1, $monitor->getFailLocationsCount());
        self::assertSame(1, $monitor->getTotalLocationsCount());
        self::assertTrue($monitor->isIncompleteResult());
        self::assertCount(1, $incidents->openedIncidents);
    }

    public function testPaidMonitorWithZeroCodeOpensIncident(): void
    {
        $monitor = $this->monitor(threshold: 1, configuredLocationsCount: 1);
        $message = $this->message([
            $this->location(1, 0, 'timeout', 0, 1),
        ]);

        $incidents = new RecordingIncidentManager();
        $this->checker($incidents)->initCheck($monitor, $message);

        self::assertFalse($monitor->getOk());
        self::assertCount(1, $incidents->openedIncidents);
    }

    public function testThresholdAboveLocationsIsLowered(): void
    {
        $monitor = $this->monitor(threshold: 7, configuredLocationsCount: 7);
        $message = $this->message([
            $this->location(1, 500),
            $this->location(2, 500),
            $this->location(3, 500),
        ]);

        $incidents = new RecordingIncidentManager();
        $this->checker($incidents)->initCheck($monitor, $message);

        self::assertFalse($monitor->getOk());
        self::assertSame(7, $monitor->getThreshold());
        self::assertCount(1, $incidents->openedIncidents);
    }

    public function testThresholdAboveSettingsIsFixed(): void
    {
        $monitor = $this->monitor(threshold: 7, configuredLocationsCount: 3);
        $message = $this->message([
            $this->location(1, 500),
            $this->location(2, 500),
            $this->location(3, 500),
        ]);

        $incidents = new RecordingIncidentManager();
        $this->checker($incidents)->initCheck($monitor, $message);

        self::assertSame(3, $monitor->getThreshold());
        self::assertFalse($monitor->getOk());
        self::assertCount(1, $incidents->openedIncidents);
    }

    public function testDnsZeroCodeIsTrustedFail(): void
    {
        $monitor = $this->monitor(threshold: 1, configuredLocationsCount: 1);
        $message = $this->message([
            $this->location(1, 0, 'no such host', 200),
        ]);

        $incidents = new RecordingIncidentManager();
        $this->checker($incidents)->initCheck($monitor, $message);

        self::assertFalse($monitor->getOk());
        self::assertSame(1, $monitor->getFailLocationsCount());
        self::assertSame(1, $monitor->getTotalLocationsCount());
        self::assertFalse($monitor->isIncompleteResult());
        self::assertCount(1, $incidents->openedIncidents);
    }

    public function testTimeoutZeroCodeIsTrustedFail(): void
    {
        $monitor = $this->monitor(threshold: 1, configuredLocationsCount: 1);
        $message = $this->message([
            $this->location(1, 0, 'timeout', 0),
        ]);

        $incidents = new RecordingIncidentManager();
        $this->checker($incidents)->initCheck($monitor, $message);

        self::assertFalse($monitor->getOk());
        self::assertSame(1, $monitor->getFailLocationsCount());
        self::assertSame(1, $monitor->getTotalLocationsCount());
        self::assertFalse($monitor->isIncompleteResult());
        self::assertCount(1, $incidents->openedIncidents);
    }

    public function testDispatcherTimeoutIsSynthetic(): void
    {
        $monitor = $this->monitor(threshold: 1, configuredLocationsCount: 1);
        $message = $this->message([
            $this->location(1, 0, LocationSyntheticErrorEnum::DispatcherTimeout->value),
        ]);

        $incidents = new RecordingIncidentManager();
        $this->checker($incidents)->initCheck($monitor, $message);

        self::assertNull($monitor->getOk());
        self::assertSame(0, $monitor->getFailLocationsCount());
        self::assertSame(0, $monitor->getTotalLocationsCount());
        self::assertFalse($monitor->isIncompleteResult());
        self::assertCount(0, $incidents->openedIncidents);
        self::assertSame('2025-01-01T12:05:00+00:00', $monitor->getNextCheck()?->format('c'));
    }

    public function testDispatcherNoAgentsIsSynthetic(): void
    {
        $monitor = $this->monitor(threshold: 1, configuredLocationsCount: 1);
        $message = $this->message([
            $this->location(1, 0, LocationSyntheticErrorEnum::DispatcherNoAgents->value),
        ]);

        $incidents = new RecordingIncidentManager();
        $this->checker($incidents)->initCheck($monitor, $message);

        self::assertNull($monitor->getOk());
        self::assertCount(0, $incidents->openedIncidents);
    }

    public function testEmptyLocationsEarlyReturn(): void
    {
        $monitor = $this->monitor(
            threshold: 3,
            configuredLocationsCount: 3,
            ok: true,
            failLocationsCount: 2,
            totalLocationsCount: 3,
            lastMessage: 'previous',
        );

        $incidents = new RecordingIncidentManager();
        $this->checker($incidents)->initCheck($monitor, $this->message([]));

        self::assertTrue($monitor->getOk());
        self::assertSame(2, $monitor->getFailLocationsCount());
        self::assertSame(3, $monitor->getTotalLocationsCount());
        self::assertSame('previous', $monitor->getLastMessage());
        self::assertNull($monitor->getNextCheck());
        self::assertCount(0, $incidents->openedIncidents);
    }

    private function checker(RecordingIncidentManager $incidents): ResponseCodeChecker
    {
        return new ResponseCodeChecker($incidents, new MockClock('2025-01-01T12:00:00Z'));
    }

    /**
     * @param list<LocationResult> $lastResults
     */
    private function monitor(
        int $threshold,
        int $configuredLocationsCount,
        ?bool $ok = null,
        int $failLocationsCount = 0,
        int $totalLocationsCount = 0,
        bool $incompleteResult = false,
        array $lastResults = [],
        ?string $lastMessage = null,
        ?\DateTimeImmutable $lastCheck = null,
    ): MonitorCheckState {
        return new MonitorCheckState(
            threshold: $threshold,
            checkIntervalMinutes: 5,
            configuredLocationsCount: $configuredLocationsCount,
            createdAt: new \DateTimeImmutable('2025-01-01T11:00:00Z'),
            ok: $ok,
            lastResults: $lastResults,
            failLocationsCount: $failLocationsCount,
            totalLocationsCount: $totalLocationsCount,
            incompleteResult: $incompleteResult,
            lastCheck: $lastCheck,
            lastMessage: $lastMessage,
        );
    }

    private function location(int $id, int $code, string $errorMessage = '', int $time = 100, ?int $locationId = null): MonitorResponseLocation
    {
        return new MonitorResponseLocation(
            locationId: $locationId ?? $id,
            agentLocationId: $id,
            code: $code,
            time: $time,
            start: '2025-01-01T11:59:50Z',
            errorMessage: $errorMessage,
        );
    }

    /**
     * @param list<MonitorResponseLocation> $locations
     */
    private function message(array $locations): MonitorGeoResponseMessage
    {
        return new MonitorGeoResponseMessage('request-id', $locations);
    }
}
