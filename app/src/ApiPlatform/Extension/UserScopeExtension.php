<?php

declare(strict_types=1);

namespace App\ApiPlatform\Extension;

use ApiPlatform\Doctrine\Orm\Extension\QueryCollectionExtensionInterface;
use ApiPlatform\Doctrine\Orm\Extension\QueryItemExtensionInterface;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use ApiPlatform\Metadata\Operation;
use App\Entity\Monitor;
use App\Entity\User;
use App\Entity\UserOwnedInterface;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bundle\SecurityBundle\Security;

final class UserScopeExtension implements QueryCollectionExtensionInterface, QueryItemExtensionInterface
{
    public function __construct(
        private readonly Security $security,
    ) {
    }

    public function applyToCollection(QueryBuilder $queryBuilder, QueryNameGeneratorInterface $queryNameGenerator, string $resourceClass, ?Operation $operation = null, array $context = []): void
    {
        $this->addOwnerCondition($queryBuilder, $resourceClass);
    }

    public function applyToItem(QueryBuilder $queryBuilder, QueryNameGeneratorInterface $queryNameGenerator, string $resourceClass, array $identifiers, ?Operation $operation = null, array $context = []): void
    {
        $this->addOwnerCondition($queryBuilder, $resourceClass);
    }

    private function addOwnerCondition(QueryBuilder $queryBuilder, string $resourceClass): void
    {
        if (!is_a($resourceClass, UserOwnedInterface::class, true)) {
            return;
        }

        $user = $this->security->getUser();

        if (!$user instanceof User) {
            return;
        }

        $rootAliases = $queryBuilder->getRootAliases();

        if ([] === $rootAliases) {
            return;
        }

        if (!\in_array('ROLE_ADMIN', $user->getRoles(), true)) {
            $queryBuilder
                ->andWhere(\sprintf('%s.user = :current_user', $rootAliases[0]))
                ->setParameter('current_user', $user)
            ;
        }

        if (Monitor::class === $resourceClass) {
            $queryBuilder->andWhere(\sprintf('%s.deletedAt IS NULL', $rootAliases[0]));
        }
    }
}
