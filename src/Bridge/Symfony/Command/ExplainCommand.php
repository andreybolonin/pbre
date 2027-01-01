<?php

declare(strict_types=1);

namespace Pbre\Bridge\Symfony\Command;

use Pbre\RuleEngine;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'rules:explain', description: 'Explain a decision without dispatching actions')]
final class ExplainCommand extends Command
{
    public function __construct(private readonly RuleEngine $engine)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('file', InputArgument::REQUIRED, 'JSON definition path')
            ->addArgument('context', InputArgument::REQUIRED, 'Input JSON or @path to a JSON file')
            ->addOption('at', null, InputOption::VALUE_REQUIRED, 'Evaluation time for validity windows and expressions')
            ->addOption('diagnostic', null, InputOption::VALUE_NONE, 'Evaluate skipped conditions in visited rules');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $rule = $this->engine->fromJson(ValidateCommand::read($input->getArgument('file')));
            $raw = $input->getArgument('context');
            $json = str_starts_with($raw, '@') ? ValidateCommand::read(substr($raw, 1)) : $raw;
            $context = json_decode($json, true, 192, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
            if (!is_array($context)) {
                throw new \InvalidArgumentException('Expected an array or object as context.');
            }
            $at = $input->getOption('at');
            $decision = $this->engine->evaluate($rule, $context, true, $input->getOption('diagnostic'), null === $at ? null : new \DateTimeImmutable($at));
        } catch (\InvalidArgumentException|\JsonException|\RuntimeException|\DateMalformedStringException $error) {
            $output->writeln(OutputFormatter::escape($error->getMessage()));

            return self::FAILURE;
        }
        $output->writeln(OutputFormatter::escape($decision->explain()));

        return self::SUCCESS;
    }
}
