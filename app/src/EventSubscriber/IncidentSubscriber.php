<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Event\IncidentClosedEvent;
use App\Event\IncidentOpenedEvent;
use App\Message\SendIncidentEmailMessage;
use App\Model\Enum\IncidentEmailKind;
use App\Service\MonitorSummaryCache;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Messenger\MessageBusInterface;

final class IncidentSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly MessageBusInterface $messageBus,
        private readonly MonitorSummaryCache $summaryCache,
    ) {
    }

    /**
     * @return array<class-string, string>
     */
    public static function getSubscribedEvents(): array
    {
        return [
            IncidentOpenedEvent::class => 'onIncidentOpened',
            IncidentClosedEvent::class => 'onIncidentClosed',
        ];
    }

    public function onIncidentOpened(IncidentOpenedEvent $event): void
    {
        $this->summaryCache->invalidate($event->incident->getUser());

        $this->messageBus->dispatch(new SendIncidentEmailMessage(
            $event->incident->getUuid(),
            IncidentEmailKind::Opened,
        ));
    }

    public function onIncidentClosed(IncidentClosedEvent $event): void
    {
        $this->summaryCache->invalidate($event->incident->getUser());

        $this->messageBus->dispatch(new SendIncidentEmailMessage(
            $event->incident->getUuid(),
            IncidentEmailKind::Closed,
        ));
    }
}
