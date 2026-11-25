<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Incident;
use App\Model\Enum\IncidentEmailKind;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Twig\Environment;

/**
 * Sends an incident email immediately, ignoring client notification settings.
 * Use this service wherever a client must be notified about an incident.
 */
final class LegacyNotificationSender
{
    public function __construct(
        private readonly MailerInterface $mailer,
        private readonly Environment $twig,
    ) {
    }

    public function send(Incident $incident, IncidentEmailKind $kind): void
    {
        $subject = match ($kind) {
            IncidentEmailKind::Opened => \sprintf('Incident: %s is down', $incident->getMonitor()->getName()),
            IncidentEmailKind::Closed => \sprintf('Incident closed: %s is back up', $incident->getMonitor()->getName()),
        };

        $email = new Email()
            ->from('noreply@monitoring.local')
            ->to($incident->getUser()->getEmail())
            ->subject($subject)
            ->html($this->twig->render('emails/incident.html.twig', [
                'incident' => $incident,
                'kind' => $kind,
            ]))
        ;

        $this->mailer->send($email);
    }
}
