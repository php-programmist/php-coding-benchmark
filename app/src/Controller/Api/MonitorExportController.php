<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\User;
use App\Repository\MonitorRepository;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

final class MonitorExportController
{
    public function __construct(
        private readonly MonitorRepository $monitorRepository,
        private readonly Security $security,
    ) {
    }

    #[Route('/api/v1/monitors/export', name: 'api_monitor_export', methods: ['GET'], priority: 10)]
    public function __invoke(Request $request): Response
    {
        $user = $this->security->getUser();

        if (!$user instanceof User) {
            throw new AccessDeniedException();
        }

        $sort = $request->query->get('sort');
        $sort = \is_string($sort) && '' !== $sort ? $sort : 'createdAt';

        $handle = fopen('php://temp', 'r+');

        if (false === $handle) {
            throw new \RuntimeException('Cannot open temporary stream.');
        }

        fputcsv($handle, ['uuid', 'name', 'url', 'enabled']);

        $monitors = \in_array('ROLE_ADMIN', $user->getRoles(), true)
            ? $this->monitorRepository->findAllSortedActive($sort)
            : $this->monitorRepository->findForUserSorted($user, $sort);

        foreach ($monitors as $monitor) {
            fputcsv($handle, [
                $monitor->getUuid(),
                $monitor->getName(),
                $monitor->getUrl(),
                $monitor->isEnabled() ? '1' : '0',
            ]);
        }

        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        return new Response(false === $csv ? '' : $csv, Response::HTTP_OK, [
            'Content-Type' => 'text/csv',
        ]);
    }
}
