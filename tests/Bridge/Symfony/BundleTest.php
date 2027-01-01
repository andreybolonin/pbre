<?php

declare(strict_types=1);

namespace Pbre\Tests\Bridge\Symfony;

use Pbre\Action;
use Pbre\ActionExecutor;
use Pbre\Bridge\Symfony\RuleDataCollector;
use Pbre\Condition;
use Pbre\FieldRef;
use Pbre\Rule;
use Pbre\RuleEngine;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\Request;

final class BundleTest extends TestCase
{
    private TestKernel $kernel;

    protected function setUp(): void
    {
        $this->kernel = new TestKernel('test', true);
        $this->kernel->boot();
    }

    protected function tearDown(): void
    {
        $this->kernel->shutdown();
        (new Filesystem())->remove($this->kernel->getCacheDir());
    }

    public function testHttpRequestWithTaggedOperatorAndExplicitHandler(): void
    {
        $request = Request::create('/approval');
        $response = $this->kernel->handle($request);
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('approved', $response->getContent());
        $this->kernel->terminate($request, $response);

        $services = $this->kernel->getContainer()->get('test.service_container');
        $profile = $services->get('profiler')->loadProfileFromResponse($response);
        $collector = $profile->getCollector('pbre');
        self::assertInstanceOf(RuleDataCollector::class, $collector);
        self::assertSame(1, $collector->getTotal());
        self::assertSame(['approval'], $collector->getRows()[0]['matches']);
        self::assertStringNotContainsString('246810', serialize($collector));
        $template = $services->get('twig')->load('@Pbre/profiler.html.twig');
        self::assertStringContainsString('approval', $template->renderBlock('panel', ['collector' => $collector]));

        $history = new CommandTester((new Application($this->kernel))->find('rules:history'));
        self::assertSame(0, $history->execute(['id' => 'approval']));
        self::assertStringContainsString('Approved', $history->getDisplay());
    }

    public function testMessengerOnlyReceivesExplicitlyExecutedActions(): void
    {
        $services = $this->kernel->getContainer()->get('test.service_container');
        $transport = $services->get('messenger.transport.async');
        $rule = Rule::create('notice')->when(Condition::field('send')->isTrue())->then(Action::create('notify', ['amount' => FieldRef::of('order.total')]));
        $decision = $services->get(RuleEngine::class)->evaluate($rule, ['send' => true, 'order' => ['total' => 210]]);
        self::assertCount(0, $transport->getSent());
        $services->get(ActionExecutor::class)->execute($decision);
        self::assertCount(1, $transport->getSent());
        self::assertSame(['amount' => 210], $transport->getSent()[0]->getMessage()->parameters);
        self::assertSame('notify', $transport->getSent()[0]->getMessage()->type);
    }

    public function testConfiguredContextSchemaRejectsNumericStrings(): void
    {
        $services = $this->kernel->getContainer()->get('test.service_container');
        $rule = Rule::create('approval')->when(Condition::field('order.total')->greaterThan(100))->then(Action::create('approval'));
        $this->expectException(\InvalidArgumentException::class);
        $services->get(RuleEngine::class)->evaluate($rule, ['order' => ['total' => '210']]);
    }

    public function testConsoleAndRedaction(): void
    {
        $app = new Application($this->kernel);
        $path = dirname(__DIR__, 3).'/examples/discount.json';
        $validate = new CommandTester($app->find('rules:validate'));
        self::assertSame(0, $validate->execute(['file' => $path]));
        self::assertStringContainsString('corporate_discount', $validate->getDisplay());
        $explain = new CommandTester($app->find('rules:explain'));
        self::assertSame(0, $explain->execute(['file' => $path, 'context' => '{"order":{"total":246810},"customer":{"vip":true,"country":"DE"}}']));
        self::assertStringContainsString('corporate_discount matched', $explain->getDisplay());
        self::assertStringNotContainsString('246810', $explain->getDisplay());
        self::assertSame(1, $explain->execute(['file' => $path, 'context' => '{']));
    }
}
