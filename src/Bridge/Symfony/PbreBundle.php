<?php

declare(strict_types=1);

namespace Pbre\Bridge\Symfony;

use Pbre\ActionExecutor;
use Pbre\ActionSchema;
use Pbre\Bridge\Symfony\Command\ExplainCommand;
use Pbre\Bridge\Symfony\Command\HistoryCommand;
use Pbre\Bridge\Symfony\Command\ValidateCommand;
use Pbre\ContextSchema;
use Pbre\RuleEngine;
use Pbre\RuleRepository;
use Pbre\RuleRepositoryInterface;
use Pbre\Storage\DbalStore;
use Pbre\Storage\InMemoryStore;
use Pbre\Storage\JsonFileStore;
use Pbre\Storage\RevisionStore;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\DependencyInjection\ChildDefinition;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

final class PbreBundle extends AbstractBundle
{
    public function getPath(): string
    {
        return __DIR__;
    }

    public function build(ContainerBuilder $container): void
    {
        $container->registerAttributeForAutoconfiguration(AsRuleOperator::class, static function (ChildDefinition $definition, AsRuleOperator $attribute): void {
            $definition->addTag('pbre.operator', ['name' => $attribute->name]);
        });
        $container->registerAttributeForAutoconfiguration(AsRuleAction::class, static function (ChildDefinition $definition, AsRuleAction $attribute): void {
            $definition->addTag('pbre.action', ['name' => $attribute->name]);
        });
        $container->addCompilerPass(new RegisterRulesPass());
    }

    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->variableNode('context_schema')->defaultNull()->end()
                ->variableNode('action_schema')->defaultNull()->end()
                ->booleanNode('strict')->defaultFalse()->end()
                ->variableNode('fields')->defaultNull()->end()
                ->variableNode('actions')->defaultNull()->end()
                ->arrayNode('sensitive')->stringPrototype()->end()->end()
                ->integerNode('max_depth')->min(1)->max(64)->defaultValue(32)->end()
                ->integerNode('max_conditions')->min(1)->defaultValue(10000)->end()
                ->arrayNode('storage')->addDefaultsIfNotSet()
                    ->children()
                        ->enumNode('driver')->values(['memory', 'json', 'dbal', 'service'])->defaultValue('memory')->end()
                        ->stringNode('directory')->cannotBeEmpty()->end()
                        ->stringNode('connection')->defaultValue('doctrine.dbal.default_connection')->end()
                        ->stringNode('service')->cannotBeEmpty()->end()
                    ->end()
                ->end()
                ->stringNode('cache_pool')->cannotBeEmpty()->end()
                ->arrayNode('messenger_actions')->stringPrototype()->end()->end()
                ->stringNode('messenger_bus')->defaultValue('messenger.default_bus')->end()
                ->booleanNode('profiler')->defaultTrue()->end()
            ->end();
    }

    /** @param array<string, mixed> $config */
    public function loadExtension(array $config, ContainerConfigurator $configurator, ContainerBuilder $container): void
    {
        foreach (['fields', 'actions'] as $name) {
            $list = $config[$name];
            if (null !== $list && (!is_array($list) || !array_is_list($list) || !array_all($list, static fn (mixed $v): bool => is_string($v) && '' !== trim($v)))) {
                throw new \InvalidArgumentException('Expected a list of strings in pbre.'.$name);
            }
        }
        $storage = $config['storage'];
        $driver = $storage['driver'];
        $id = match ($driver) {
            'memory' => InMemoryStore::class,
            'json' => JsonFileStore::class,
            'dbal' => DbalStore::class,
            'service' => $storage['service'] ?? throw new \InvalidArgumentException('Set pbre.storage.service.'),
            default => throw new \InvalidArgumentException('Unknown pbre.storage.driver.'),
        };
        if ('service' !== $driver) {
            $args = match ($driver) {
                'json' => [$storage['directory'] ?? throw new \InvalidArgumentException('Set pbre.storage.directory.')],
                'dbal' => [new Reference($storage['connection'])],
                default => [],
            };
            $container->register($id)->setArguments($args);
        }

        if (isset($config['cache_pool'])) {
            if ('memory' === $driver) {
                throw new \InvalidArgumentException('pbre.cache_pool requires persistent storage.');
            }
            $namespace = match ($driver) {
                'json' => $storage['directory'],
                'dbal' => $storage['connection'],
                default => $id,
            };
            $container->register(CachedStore::class)->setArguments([
                new Reference($id),
                new Reference($config['cache_pool']),
                $driver.'.'.$namespace,
                'dbal' === $driver ? new Reference($storage['connection']) : null,
            ]);
            $id = CachedStore::class;
        }
        $container->setAlias(RevisionStore::class, $id);

        foreach (['context_schema' => ContextSchema::class, 'action_schema' => ActionSchema::class] as $key => $class) {
            if (null !== $config[$key]) {
                if (!is_array($config[$key])) {
                    throw new \InvalidArgumentException('Expected a map in pbre.'.$key);
                }
                // Validate during container compilation, including unused action parameters.
                new $class($config[$key]);
                $container->register($class)->setArguments([$config[$key]]);
            }
        }
        $actions = isset($config['action_schema']) ? new Reference(ActionSchema::class) : null;
        $container->register(RuleEngine::class)->setArguments([
            $config['fields'] ?? null, $config['actions'] ?? null, $config['sensitive'] ?? [],
            $config['max_depth'], $config['max_conditions'], null,
            isset($config['context_schema']) ? new Reference(ContextSchema::class) : null,
            $actions, $config['strict'],
        ]);
        $container->register(RuleRepository::class)->setArguments([new Reference(RevisionStore::class), new Reference(RuleEngine::class)]);
        $container->setAlias(RuleRepositoryInterface::class, RuleRepository::class);

        $container->register(ActionExecutor::class)
            ->setFactory([RegisterRulesPass::class, 'createExecutor'])
            ->setArguments([
                [],
                $config['messenger_actions'] ?? [],
                empty($config['messenger_actions']) ? null : new Reference($config['messenger_bus']),
                $actions,
            ]);

        if (class_exists(Command::class)) {
            foreach ([ValidateCommand::class, ExplainCommand::class, HistoryCommand::class] as $class) {
                $container->register($class)->setAutowired(true)->addTag('console.command');
            }
        }
        if ($config['profiler']) {
            $container->register(RuleDataCollector::class)
                ->addTag('data_collector', ['id' => 'pbre', 'template' => '@Pbre/profiler.html.twig'])
                ->addTag('kernel.reset', ['method' => 'reset']);
        }
    }
}
