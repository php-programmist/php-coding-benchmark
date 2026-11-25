<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Entity\Incident;
use App\Message\SendIncidentEmailMessage;
use App\Model\Enum\IncidentEmailKind;
use App\Repository\IncidentRepository;
use App\Repository\NotificationSettingRepository;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Mime\Email;
use Twig\Environment;

#[AsMessageHandler]
final class SendIncidentEmailHandler
{
    public function __construct(
        private readonly IncidentRepository $incidentRepository,
        private readonly NotificationSettingRepository $notificationSettingRepository,
        private readonly MailerInterface $mailer,
        private readonly Environment $twig,
    ) {
    }

    public function __invoke(SendIncidentEmailMessage $message): void
    {
        $incident = $this->incidentRepository->findOneBy(['uuid' => $message->incidentUuid]);

        if (!$incident instanceof Incident) {
            return;
        }

        if (!$incident->getMonitor()->isNotifyByEmail()) {
            return;
        }

        $setting = $this->notificationSettingRepository->findForUser($incident->getUser());

        if (null !== $setting && !$setting->isEmailEnabled()) {
            return;
        }

        $subject = match ($message->kind) {
            IncidentEmailKind::Opened => \sprintf('Incident: %s is down', $incident->getMonitor()->getName()),
            IncidentEmailKind::Closed => \sprintf('Incident closed: %s is back up', $incident->getMonitor()->getName()),
        };

        $email = new Email()
            ->from('noreply@monitoring.local')
            ->to($incident->getUser()->getEmail())
            ->subject($subject)
            ->html($this->twig->render('emails/incident.html.twig', [
                'incident' => $incident,
                'kind' => $message->kind,
            ]))
        ;

        $this->mailer->send($email);
    }
}
