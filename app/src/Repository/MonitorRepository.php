<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Monitor;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Monitor>
 */
class MonitorRepository extends ServiceEntityRepository
{
    private const array SORT_FIELDS = [
        'name' => 'm.name',
        'url' => 'm.url',
        'enabled' => 'm.enabled',
        'createdAt' => 'm.createdAt',
    ];

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Monitor::class);
    }

    /**
     * @return list<Monitor>
     */
    public function findForUser(User $user): array
    {
        /** @var list<Monitor> $result */
        $result = $this->createQueryBuilder('m')
            ->andWhere('m.user = :user')
            ->andWhere('m.deletedAt IS NULL')
            ->setParameter('user', $user)
            ->orderBy('m.createdAt', 'ASC')
            ->getQuery()
            ->getResult()
        ;

        return $result;
    }

    /**
     * @return list<Monitor>
     */
    public function findAllActive(): array
    {
        /** @var list<Monitor> $result */
        $result = $this->createQueryBuilder('m')
            ->andWhere('m.deletedAt IS NULL')
            ->orderBy('m.createdAt', 'ASC')
            ->getQuery()
            ->getResult()
        ;

        return $result;
    }

    /**
     * @return list<Monitor>
     */
    public function findEnabledForCheck(): array
    {
        /** @var list<Monitor> $result */
        $result = $this->createQueryBuilder('m')
            ->innerJoin('m.user', 'u')
            ->andWhere('m.enabled = true')
            ->andWhere('m.deletedAt IS NULL')
            ->andWhere('u.blocked = false')
            ->andWhere('u.deletedAt IS NULL')
            ->orderBy('m.id', 'ASC')
            ->getQuery()
            ->getResult()
        ;

        return $result;
    }

    /**
     * @return list<Monitor>
     */
    public function findForUserSorted(User $user, string $sort): array
    {
        $field = self::SORT_FIELDS[$sort] ?? 'm.createdAt';

        /** @var list<Monitor> $result */
        $result = $this->createQueryBuilder('m')
            ->andWhere('m.user = :user')
            ->andWhere('m.deletedAt IS NULL')
            ->setParameter('user', $user)
            ->orderBy($field, 'ASC')
            ->getQuery()
            ->getResult()
        ;

        return $result;
    }

    /**
     * @return list<Monitor>
     */
    public function findAllSortedActive(string $sort): array
    {
        $field = self::SORT_FIELDS[$sort] ?? 'm.createdAt';

        /** @var list<Monitor> $result */
        $result = $this->createQueryBuilder('m')
            ->andWhere('m.deletedAt IS NULL')
            ->orderBy($field, 'ASC')
            ->getQuery()
            ->getResult()
        ;

        return $result;
    }

    public function countForUser(User $user): int
    {
        return (int) $this->createQueryBuilder('m')
            ->select('COUNT(m.id)')
            ->andWhere('m.user = :user')
            ->andWhere('m.deletedAt IS NULL')
            ->setParameter('user', $user)
            ->getQuery()
            ->getSingleScalarResult()
        ;
    }

    public function countAllActive(): int
    {
        return (int) $this->createQueryBuilder('m')
            ->select('COUNT(m.id)')
            ->andWhere('m.deletedAt IS NULL')
            ->getQuery()
            ->getSingleScalarResult()
        ;
    }

    /**
     * @return list<Monitor>
     */
    public function findAllForUserIncludingDeleted(User $user): array
    {
        /** @var list<Monitor> $result */
        $result = $this->createQueryBuilder('m')
            ->andWhere('m.user = :user')
            ->setParameter('user', $user)
            ->orderBy('m.createdAt', 'ASC')
            ->getQuery()
            ->getResult()
        ;

        return $result;
    }
}
