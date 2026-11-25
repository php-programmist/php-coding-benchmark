<?php

declare(strict_types=1);

namespace App\Entity;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use App\Repository\IncidentRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Annotation\Groups;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: IncidentRepository::class)]
#[ApiResource(
    operations: [
        new GetCollection(),
        new Get(),
    ],
    normalizationContext: ['groups' => ['incident:read']],
)]
class Incident implements UserOwnedInterface
{
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[ORM\Column]
    #[ApiProperty(identifier: false)]
    private ?int $id = null;

    #[ORM\Column(type: Types::GUID)]
    #[ApiProperty(identifier: true)]
    #[Groups(['incident:read'])]
    private string $uuid;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false)]
    private User $user;

    #[ORM\ManyToOne(targetEntity: Monitor::class, inversedBy: 'incidents')]
    #[ORM\JoinColumn(nullable: false)]
    #[Groups(['incident:read'])]
    private Monitor $monitor;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    #[Groups(['incident:read'])]
    private \DateTimeImmutable $openedAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    #[Groups(['incident:read'])]
    private ?\DateTimeImmutable $closedAt = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups(['incident:read'])]
    private ?string $error = null;

    public function __construct(Monitor $monitor, ?string $error = null, ?\DateTimeImmutable $openedAt = null)
    {
        $this->uuid = Uuid::v4()->toRfc4122();
        $this->user = $monitor->getUser();
        $this->monitor = $monitor;
        $this->openedAt = $openedAt ?? new \DateTimeImmutable();
        $this->error = $error;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUuid(): string
    {
        return $this->uuid;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getMonitor(): Monitor
    {
        return $this->monitor;
    }

    public function getOpenedAt(): \DateTimeImmutable
    {
        return $this->openedAt;
    }

    public function getClosedAt(): ?\DateTimeImmutable
    {
        return $this->closedAt;
    }

    public function close(?\DateTimeImmutable $closedAt = null): void
    {
        $this->closedAt = $closedAt ?? new \DateTimeImmutable();
    }

    public function isOpen(): bool
    {
        return null === $this->closedAt;
    }

    public function getError(): ?string
    {
        return $this->error;
    }
}
