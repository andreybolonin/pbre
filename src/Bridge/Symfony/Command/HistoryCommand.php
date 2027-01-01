<?php

declare(strict_types=1);

namespace Pbre\Bridge\Symfony\Command;

use Pbre\RuleRepositoryInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'rules:history', description: 'Show the audit history of a rule or set')]
final class HistoryCommand extends Command
{
    public function __construct(private readonly RuleRepositoryInterface $repository)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('id', InputArgument::REQUIRED, 'Rule or set ID');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $entries = $this->repository->history($input->getArgument('id'));
        if (!$entries) {
            $output->writeln('No history found.');

            return self::FAILURE;
        }
        foreach ($entries as $entry) {
            $output->writeln(OutputFormatter::escape(sprintf('r%d v%d %s %s %s %s', $entry->revision, $entry->version, $entry->timestamp, $entry->change->value, $entry->actor, $entry->reason)));
        }

        return self::SUCCESS;
    }
}
