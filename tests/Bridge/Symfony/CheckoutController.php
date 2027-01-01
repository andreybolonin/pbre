<?php

declare(strict_types=1);

namespace Pbre\Tests\Bridge\Symfony;

use Pbre\Action;
use Pbre\ActionExecutor;
use Pbre\Condition;
use Pbre\Rule;
use Pbre\RuleRepositoryInterface;
use Symfony\Component\HttpFoundation\Response;

final class CheckoutController
{
    public function __construct(
        private RuleRepositoryInterface $repository,
        private ActionExecutor $executor,
        private Approve $handler,
    ) {
    }

    public function __invoke(): Response
    {
        $rule = Rule::create('approval')->when(Condition::field('order.total')->test('even'))->then(Action::create('approval'));
        $this->repository->save($rule, 0, 'editor', 'First draft');
        $this->repository->publish('approval', 1, 'editor', 'Approved');
        $outcome = $this->repository->evaluate('approval', ['order' => ['total' => 246810]], version: 1);
        $this->executor->execute($outcome->decision);

        return new Response($this->handler->called ? 'approved' : 'missing');
    }
}
