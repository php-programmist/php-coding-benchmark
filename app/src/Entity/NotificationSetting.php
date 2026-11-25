<?php

declare(strict_types=1);

namespace App\Entity;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use App\Repository\NotificationSettingRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Annotation\Groups;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: NotificationSettingRepository::class)]
#[ApiResource(
    operations: [
        new GetCollection(),
        new Patch(),
    ],
    normalizationContext: ['groups' => ['notification_setting:read']],
    denormalizationContext: ['groups' => ['notification_setting:write']],
)]
class NotificationSetting implements UserOwnedInterface
{
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[ORM\Column]
    #[ApiProperty(identifier: false)]
    private ?int $id = null;

    #[ORM\Column(type: \Doctrine\DBAL\Types\Types::GUID)]
    #[ApiProperty(identifier: true)]
    #[Groups(['notification_setting:read'])]
    private string $uuid;

    #[ORM\OneToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false, unique: true)]
    private User $user;

    #[ORM\Column]
    #[Groups(['notification_setting:read', 'notification_setting:write'])]
    private bool $emailEnabled = true;

    #[ORM\Column]
    #[Groups(['notification_setting:read', 'notification_setting:write'])]
    private int $delayMinutes = 0;

    public function __construct(User $user)
    {
        $this->uuid = Uuid::v4()->toRfc4122();
        $this->user = $user;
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

    public function isEmailEnabled(): bool
    {
        return $this->emailEnabled;
    }

    public function setEmailEnabled(bool $emailEnabled): void
    {
        $this->emailEnabled = $emailEnabled;
    }

    public function getDelayMinutes(): int
    {
        return $this->delayMinutes;
    }

    public function setDelayMinutes(int $delayMinutes): void
    {
        $this->delayMinutes = $delayMinutes;
    }
}
