<?php

declare(strict_types=1);

namespace App\Command;

use App\Repository\MonitorRepository;
use App\Service\MonitorChecker;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'overseer:monitor:check')]
final class CheckMonitorsCommand extends Command
{
    public function __construct(
        private readonly MonitorRepository $monitorRepository,
        private readonly MonitorChecker $monitorChecker,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $monitors = $this->monitorRepository->findEnabledForCheck();

        foreach ($monitors as $monitor) {
            $this->monitorChecker->check($monitor);
        }

        $output->writeln(\sprintf('Checked %d monitors.', \count($monitors)));

        return Command::SUCCESS;
    }
}
