<?php

declare(strict_types=1);

namespace App\ApiPlatform\Provider;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiPlatform\Dto\MonitorIdsOutput;
use App\Entity\Monitor;
use App\Entity\User;
use App\Repository\MonitorRepository;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * @implements ProviderInterface<MonitorIdsOutput>
 */
final class MonitorIdsProvider implements ProviderInterface
{
    public function __construct(
        private readonly MonitorRepository $monitorRepository,
        private readonly Security $security,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): MonitorIdsOutput
    {
        $user = $this->security->getUser();

        if (!$user instanceof User) {
            throw new AccessDeniedException();
        }

        $monitors = \in_array('ROLE_ADMIN', $user->getRoles(), true)
            ? $this->monitorRepository->findAllActive()
            : $this->monitorRepository->findForUser($user);

        return new MonitorIdsOutput(array_map(
            static fn (Monitor $monitor): string => $monitor->getUuid(),
            $monitors,
        ));
    }
}
