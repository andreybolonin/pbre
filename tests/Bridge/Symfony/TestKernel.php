<?php

declare(strict_types=1);

namespace Pbre\Tests\Bridge\Symfony;

use Pbre\Action;
use Pbre\Bridge\Symfony\PbreBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Bundle\WebProfilerBundle\WebProfilerBundle;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

final class TestKernel extends Kernel
{
    use MicroKernelTrait;

    private string $directory;

    public function getCacheDir(): string
    {
        return $this->directory ??= sys_get_temp_dir().'/pbre-kernel-'.bin2hex(random_bytes(12));
    }

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new TwigBundle();
        yield new WebProfilerBundle();
        yield new PbreBundle();
    }

    private function configureContainer(ContainerBuilder $container): void
    {
        $container->loadFromExtension('framework', [
            'secret' => 'pbre-test',
            'test' => true,
            'profiler' => ['collect' => true],
            'messenger' => [
                'transports' => ['async' => 'in-memory://'],
                'routing' => [Action::class => 'async'],
            ],
        ]);
        $container->loadFromExtension('pbre', [
            'sensitive' => ['order.total'],
            'strict' => true,
            'context_schema' => [
                'order.total' => ['type' => 'int', 'required' => false],
                'customer.country' => ['type' => 'string', 'required' => false],
                'customer.level' => ['type' => 'string', 'required' => false],
                'customer.vip' => ['type' => 'bool', 'required' => false],
                'send' => ['type' => 'bool', 'required' => false],
            ],
            'action_schema' => [
                'approval' => [],
                'apply_discount' => ['percent' => 'int'],
                'notify' => ['amount' => 'int'],
            ],
            'actions' => ['apply_discount', 'approval', 'notify'],
            'messenger_actions' => ['notify'],
            'storage' => ['driver' => 'json', 'directory' => $this->getCacheDir()],
            'cache_pool' => 'cache.app',
        ]);
        $container->register(Even::class)->setAutoconfigured(true);
        $container->register(Approve::class)->setAutoconfigured(true);
        $container->register(CheckoutController::class)->setAutowired(true)->setPublic(true);
    }

    private function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->add('approval', '/approval')->controller(CheckoutController::class);
    }
}
