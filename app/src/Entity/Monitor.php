<?php

declare(strict_types=1);

namespace App\Entity;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use App\ApiPlatform\Dto\MonitorIdsOutput;
use App\ApiPlatform\Processor\MonitorCreateProcessor;
use App\ApiPlatform\Processor\MonitorDeleteProcessor;
use App\ApiPlatform\Provider\MonitorCollectionProvider;
use App\ApiPlatform\Provider\MonitorIdsProvider;
use App\Repository\MonitorRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Annotation\Groups;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: MonitorRepository::class)]
#[ApiResource(
    operations: [
        new GetCollection(provider: MonitorCollectionProvider::class),
        new GetCollection(
            uriTemplate: '/monitors/ids',
            provider: MonitorIdsProvider::class,
            output: MonitorIdsOutput::class,
            paginationEnabled: false,
            normalizationContext: ['groups' => ['monitor_ids:read']],
        ),
        new Get(),
        new Post(processor: MonitorCreateProcessor::class),
        new Patch(),
        new Delete(processor: MonitorDeleteProcessor::class),
    ],
    normalizationContext: ['groups' => ['monitor:read']],
    denormalizationContext: ['groups' => ['monitor:write']],
)]
class Monitor implements UserOwnedInterface
{
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[ORM\Column]
    #[ApiProperty(identifier: false)]
    private ?int $id = null;

    #[ORM\Column(type: Types::GUID)]
    #[ApiProperty(identifier: true)]
    #[Groups(['monitor:read', 'incident:read'])]
    private string $uuid;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false)]
    private User $user;

    #[ORM\Column(length: 255)]
    #[Groups(['monitor:read', 'monitor:write', 'incident:read'])]
    private string $name;

    #[ORM\Column(length: 2048)]
    #[Groups(['monitor:read', 'monitor:write', 'incident:read'])]
    private string $url;

    #[ORM\Column]
    #[Groups(['monitor:read', 'monitor:write'])]
    private bool $enabled = true;

    #[ORM\Column]
    #[Groups(['monitor:read', 'monitor:write'])]
    private int $delayMinutes = 0;

    #[ORM\Column]
    #[Groups(['monitor:read', 'monitor:write'])]
    private bool $notifyByEmail = true;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    #[Groups(['monitor:read'])]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $deletedAt = null;

    /** @var Collection<int, Incident> */
    #[ORM\OneToMany(targetEntity: Incident::class, mappedBy: 'monitor', cascade: ['remove'], orphanRemoval: true)]
    private Collection $incidents;

    public function __construct(string $name, string $url)
    {
        $this->uuid = Uuid::v4()->toRfc4122();
        $this->name = $name;
        $this->url = $url;
        $this->createdAt = new \DateTimeImmutable();
        $this->incidents = new ArrayCollection();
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

    public function setUser(User $user): void
    {
        $this->user = $user;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): void
    {
        $this->name = $name;
    }

    public function getUrl(): string
    {
        return $this->url;
    }

    public function setUrl(string $url): void
    {
        $this->url = $url;
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function setEnabled(bool $enabled): void
    {
        $this->enabled = $enabled;
    }

    public function getDelayMinutes(): int
    {
        return $this->delayMinutes;
    }

    public function setDelayMinutes(int $delayMinutes): void
    {
        $this->delayMinutes = $delayMinutes;
    }

    public function isNotifyByEmail(): bool
    {
        return $this->notifyByEmail;
    }

    public function setNotifyByEmail(bool $notifyByEmail): void
    {
        $this->notifyByEmail = $notifyByEmail;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getDeletedAt(): ?\DateTimeImmutable
    {
        return $this->deletedAt;
    }

    public function markDeleted(\DateTimeImmutable $deletedAt): void
    {
        $this->deletedAt = $deletedAt;
    }

    public function isDeleted(): bool
    {
        return null !== $this->deletedAt;
    }

    /**
     * @return Collection<int, Incident>
     */
    public function getIncidents(): Collection
    {
        return $this->incidents;
    }
}
