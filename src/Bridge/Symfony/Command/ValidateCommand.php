<?php

declare(strict_types=1);

namespace Pbre\Bridge\Symfony\Command;

use Pbre\RuleEngine;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'rules:validate', description: 'Validate a PBRe JSON rule or rule set')]
final class ValidateCommand extends Command
{
    public function __construct(private readonly RuleEngine $engine)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('file', InputArgument::REQUIRED, 'JSON definition path');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $rule = $this->engine->fromJson(self::read($input->getArgument('file')));
        } catch (\InvalidArgumentException|\JsonException|\RuntimeException $error) {
            $output->writeln(OutputFormatter::escape($error->getMessage()));

            return self::FAILURE;
        }
        $output->writeln('Valid definition '.OutputFormatter::escape($rule->id));

        return self::SUCCESS;
    }

    public static function read(string $path): string
    {
        if (!is_file($path) || !is_readable($path) || false === $contents = file_get_contents($path)) {
            throw new \RuntimeException('Cannot read '.$path);
        }

        return $contents;
    }
}
