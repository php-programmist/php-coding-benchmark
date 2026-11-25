<?php

declare(strict_types=1);

namespace App\DataFixtures;

use App\Entity\Monitor;
use App\Entity\Payment;
use App\Entity\StatusPageSubscription;
use App\Entity\Webhook;
use App\Service\UserManager;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;

final class AppFixtures extends Fixture
{
    public function __construct(
        private readonly UserManager $userManager,
    ) {
    }

    public function load(ObjectManager $manager): void
    {
        $user = $this->userManager->create('demo@example.com', 'password');

        $monitor = new Monitor('Demo site', 'https://example.com');
        $monitor->setUser($user);

        $manager->persist($monitor);
        $manager->persist(new Payment($user, 1000));
        $manager->persist(new StatusPageSubscription($user, 'subscriber@example.com'));
        $manager->persist(new Webhook($user, 'https://example.com/hook'));
        $manager->flush();
    }
}
