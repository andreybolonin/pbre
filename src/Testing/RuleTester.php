<?php

declare(strict_types=1);

namespace Pbre\Testing;

use Pbre\Action;
use Pbre\Context;
use Pbre\ContextProvider;
use Pbre\Decision;
use Pbre\Rule;
use Pbre\RuleEngine;
use Pbre\RuleSet;
use PHPUnit\Framework\Assert;

final class RuleTester
{
    private ?Decision $decision = null;

    private function __construct(private Rule|RuleSet $definition, private RuleEngine $engine)
    {
    }

    public static function for(Rule|RuleSet $rule, RuleEngine $engine = new RuleEngine()): self
    {
        return new self($rule, $engine);
    }

    /** @param array<array-key, mixed>|Context|ContextProvider $context */
    public function withContext(array|Context|ContextProvider $context, ?\DateTimeInterface $at = null): self
    {
        $copy = clone $this;
        $copy->decision = $this->engine->evaluate($this->definition, $context, trace: true, at: $at);

        return $copy;
    }

    public function assertMatched(?string $ruleId = null): self
    {
        $decision = $this->decision();
        Assert::assertTrue(null === $ruleId ? $decision->matched() : in_array($ruleId, $decision->matchedRules(), true), $decision->explain());

        return $this;
    }

    public function assertNotMatched(?string $ruleId = null): self
    {
        $decision = $this->decision();
        Assert::assertFalse(null === $ruleId ? $decision->matched() : in_array($ruleId, $decision->matchedRules(), true), $decision->explain());

        return $this;
    }

    /** @param array<string, mixed>|null $parameters */
    public function assertAction(string $type, ?array $parameters = null): self
    {
        $decision = $this->decision();
        $found = array_any($decision->actions(), static fn (Action $action): bool =>
            $action->type === $type && (null === $parameters || $action->parameters === $parameters)
        );
        Assert::assertTrue($found, 'Action '.$type.' not found. '.$decision->explain());

        return $this;
    }

    public function decision(): Decision
    {
        return $this->decision ?? throw new \LogicException('Call withContext() first.');
    }
}
