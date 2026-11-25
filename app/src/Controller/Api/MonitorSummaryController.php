<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\User;
use App\Repository\IncidentRepository;
use App\Repository\MonitorRepository;
use App\Service\MonitorSummaryCache;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

final class MonitorSummaryController
{
    public function __construct(
        private readonly MonitorRepository $monitorRepository,
        private readonly IncidentRepository $incidentRepository,
        private readonly Security $security,
        private readonly MonitorSummaryCache $summaryCache,
    ) {
    }

    #[Route('/api/v1/summary/monitors', name: 'api_monitor_summary', methods: ['GET'])]
    public function __invoke(): JsonResponse
    {
        $user = $this->security->getUser();

        if (!$user instanceof User) {
            throw new AccessDeniedException();
        }

        $summary = $this->summaryCache->get($user, function () use ($user): array {
            if (\in_array('ROLE_ADMIN', $user->getRoles(), true)) {
                $monitors = $this->monitorRepository->findAllActive();
                $openIncidents = $this->incidentRepository->countOpenActive();
            } else {
                $monitors = $this->monitorRepository->findForUser($user);
                $openIncidents = $this->incidentRepository->countOpenForUser($user);
            }

            $enabled = 0;

            foreach ($monitors as $monitor) {
                if ($monitor->isEnabled()) {
                    ++$enabled;
                }
            }

            return [
                'total' => \count($monitors),
                'enabled' => $enabled,
                'open_incidents' => $openIncidents,
            ];
        });

        return new JsonResponse($summary);
    }
}
