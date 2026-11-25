<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Incident;
use App\Entity\Monitor;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Incident>
 */
class IncidentRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Incident::class);
    }

    public function findOpenByMonitor(Monitor $monitor): ?Incident
    {
        return $this->findOneBy(['monitor' => $monitor, 'closedAt' => null]);
    }

    public function countOpenForUser(User $user): int
    {
        return (int) $this->createQueryBuilder('i')
            ->select('COUNT(i.id)')
            ->innerJoin('i.monitor', 'm')
            ->andWhere('i.user = :user')
            ->andWhere('i.closedAt IS NULL')
            ->andWhere('m.deletedAt IS NULL')
            ->setParameter('user', $user)
            ->getQuery()
            ->getSingleScalarResult()
        ;
    }

    public function countOpenActive(): int
    {
        return (int) $this->createQueryBuilder('i')
            ->select('COUNT(i.id)')
            ->innerJoin('i.monitor', 'm')
            ->andWhere('i.closedAt IS NULL')
            ->andWhere('m.deletedAt IS NULL')
            ->getQuery()
            ->getSingleScalarResult()
        ;
    }
}
