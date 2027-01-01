<?php

declare(strict_types=1);

namespace Pbre\Bridge\Symfony;

use Pbre\Action;
use Pbre\ActionExecutor;
use Pbre\ActionSchema;
use Pbre\RuleEngine;
use Symfony\Component\DependencyInjection\Argument\ServiceClosureArgument;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Messenger\MessageBusInterface;

/** @internal */
final class RegisterRulesPass implements CompilerPassInterface
{
    public function process(ContainerBuilder $container): void
    {
        $engine = $container->getDefinition(RuleEngine::class);
        foreach ($this->tagged($container, 'pbre.operator') as $name => $id) {
            $engine->addMethodCall('registerOperator', [$name, new Reference($id)]);
        }

        if ($container->hasDefinition(RuleDataCollector::class) && $container->hasDefinition('profiler')) {
            $engine->setArgument(5, (new Definition(\Closure::class, [new Reference(RuleDataCollector::class)]))
                ->setFactory([\Closure::class, 'fromCallable']));
        }

        $executor = $container->getDefinition(ActionExecutor::class);
        $handlers = [];
        foreach ($this->tagged($container, 'pbre.action') as $name => $id) {
            if (in_array($name, $executor->getArgument(1), true)) {
                throw new \LogicException('Action already routed to Messenger: '.$name);
            }
            $handlers[$name] = new ServiceClosureArgument(new Reference($id));
        }
        $executor->setArgument(0, $handlers);
    }

    /**
     * @param array<string, \Closure(): callable> $handlers
     * @param list<string> $messages
     */
    public static function createExecutor(array $handlers, array $messages, ?MessageBusInterface $bus, ?ActionSchema $schema = null): ActionExecutor
    {
        $executor = new ActionExecutor($schema);
        foreach ($handlers as $name => $resolve) {
            $executor->register($name, static function (Action $action) use ($resolve): void {
                $resolve()($action);
            });
        }
        if (null !== $bus) {
            foreach ($messages as $name) {
                $executor->register($name, static function (Action $action) use ($bus): void {
                    $bus->dispatch($action);
                });
            }
        }

        return $executor;
    }

    /** @return array<string, string> */
    private function tagged(ContainerBuilder $container, string $tag): array
    {
        $services = [];
        foreach ($container->findTaggedServiceIds($tag, true) as $id => $tags) {
            foreach ($tags as $attributes) {
                $name = $attributes['name'] ?? '';
                if (!is_string($name) || '' === trim($name) || isset($services[$name])) {
                    throw new \LogicException('Missing or duplicate name for '.$tag.' on '.$id);
                }
                $services[$name] = $id;
            }
        }

        return $services;
    }
}
