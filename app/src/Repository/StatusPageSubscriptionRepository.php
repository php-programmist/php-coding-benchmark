<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\StatusPageSubscription;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<StatusPageSubscription>
 */
class StatusPageSubscriptionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, StatusPageSubscription::class);
    }
}
