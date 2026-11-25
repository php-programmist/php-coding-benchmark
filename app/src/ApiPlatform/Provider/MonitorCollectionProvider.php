<?php

declare(strict_types=1);

namespace App\ApiPlatform\Provider;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\Pagination\TraversablePaginator;
use ApiPlatform\State\ProviderInterface;
use App\Entity\Monitor;
use App\Entity\User;
use App\Repository\MonitorRepository;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * @implements ProviderInterface<Monitor>
 */
final class MonitorCollectionProvider implements ProviderInterface
{
    public function __construct(
        private readonly MonitorRepository $monitorRepository,
        private readonly Security $security,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): iterable
    {
        $user = $this->security->getUser();

        if (!$user instanceof User) {
            throw new AccessDeniedException();
        }

        if (\in_array('ROLE_ADMIN', $user->getRoles(), true)) {
            $monitors = $this->monitorRepository->findAllActive();
            $total = $this->monitorRepository->countAllActive();
        } else {
            $monitors = $this->monitorRepository->findForUser($user);
            $total = $this->monitorRepository->countForUser($user);
        }

        return new TraversablePaginator(
            new \ArrayIterator($monitors),
            1,
            30,
            $total,
        );
    }
}
