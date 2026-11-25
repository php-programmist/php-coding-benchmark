<?php

declare(strict_types=1);

namespace App\ApiPlatform\Processor;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\Monitor;
use App\Entity\User;
use App\Service\MonitorSummaryCache;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * @implements ProcessorInterface<Monitor, Monitor>
 */
final class MonitorCreateProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly Security $security,
        private readonly EntityManagerInterface $entityManager,
        private readonly MonitorSummaryCache $summaryCache,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): Monitor
    {
        if (!$data instanceof Monitor) {
            throw new \InvalidArgumentException(\sprintf('Expected %s, got %s.', Monitor::class, get_debug_type($data)));
        }

        $user = $this->security->getUser();

        if (!$user instanceof User) {
            throw new AccessDeniedException();
        }

        $data->setUser($user);

        $this->entityManager->persist($data);
        $this->entityManager->flush();
        $this->summaryCache->invalidate($user);

        return $data;
    }
}
