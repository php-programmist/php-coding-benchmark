<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\User;
use App\Repository\MonitorRepository;
use App\Service\MonitorSummaryCache;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

final class MonitorBatchController
{
    public function __construct(
        private readonly MonitorRepository $monitorRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly Security $security,
        private readonly MonitorSummaryCache $summaryCache,
    ) {
    }

    #[Route('/api/v1/monitors/batch', name: 'api_monitor_batch', methods: ['PATCH'], priority: 10)]
    public function __invoke(Request $request): JsonResponse
    {
        $user = $this->security->getUser();

        if (!$user instanceof User) {
            throw new AccessDeniedException();
        }

        $payload = json_decode($request->getContent(), true);

        if (!\is_array($payload)) {
            return new JsonResponse(['error' => 'Invalid payload.'], Response::HTTP_BAD_REQUEST);
        }

        $rawUuids = $payload['uuids'] ?? null;
        $enabled = $payload['enabled'] ?? null;

        if (!\is_array($rawUuids) || !\is_bool($enabled)) {
            return new JsonResponse(['error' => 'uuids and enabled are required.'], Response::HTTP_BAD_REQUEST);
        }

        $uuids = [];

        foreach ($rawUuids as $uuid) {
            if (\is_string($uuid)) {
                $uuids[] = $uuid;
            }
        }

        $criteria = ['uuid' => $uuids, 'deletedAt' => null];

        if (!\in_array('ROLE_ADMIN', $user->getRoles(), true)) {
            $criteria['user'] = $user;
        }

        $monitors = $this->monitorRepository->findBy($criteria);

        foreach ($monitors as $monitor) {
            $monitor->setEnabled($enabled);
        }

        $this->entityManager->flush();
        $this->summaryCache->invalidate($user);

        return new JsonResponse(['updated' => \count($monitors)]);
    }
}
