<?php

declare(strict_types=1);

namespace Pbre;

use Pbre\Internal\Evaluation;
use Pbre\Internal\JsonCodec;
use Pbre\Internal\Operators;
use Pbre\Internal\Validator;

final class RuleEngine
{
    private readonly Operators $operators;
    private readonly Validator $validator;

    /**
     * @param list<string>|null $fields
     * @param list<string>|null $actions
     * @param list<string> $sensitive
     * @param (\Closure(string, Decision): void)|null $onDecision
     */
    public function __construct(
        ?array $fields = null,
        ?array $actions = null,
        private readonly array $sensitive = [],
        int $maxDepth = 32,
        int $maxConditions = 10000,
        private readonly ?\Closure $onDecision = null,
        private readonly ?ContextSchema $contextSchema = null,
        private readonly ?ActionSchema $actionSchema = null,
        private readonly bool $strict = false,
    ) {
        $this->operators = new Operators();
        $this->validator = new Validator($this->operators, $fields, $actions, $maxDepth, $maxConditions, $contextSchema, $actionSchema, $strict);
    }

    public function registerOperator(string $name, OperatorInterface $operator): void
    {
        $this->operators->register($name, $operator);
    }

    public function validate(Rule|RuleSet $definition): void
    {
        $this->validator->validate($definition);
    }

    public function fromJson(string $json): Rule|RuleSet
    {
        $definition = JsonCodec::decode($json);
        $this->validate($definition);

        return $definition;
    }

    public function toJson(Rule|RuleSet $definition): string
    {
        $this->validate($definition);

        return JsonCodec::encode($definition);
    }

    /** @param array<array-key, mixed>|Context|ContextProvider $context */
    public function evaluate(
        Rule|RuleSet $definition,
        array|Context|ContextProvider $context,
        bool $trace = false,
        bool $diagnostic = false,
        ?\DateTimeInterface $at = null,
    ): Decision {
        $this->validate($definition);
        $set = $definition instanceof RuleSet ? $definition : RuleSet::create($definition->id)->add($definition);
        if ($context instanceof ContextProvider) {
            $context = $context->toRuleContext();
        }
        $context = is_array($context) ? new Context($context) : $context;
        $this->contextSchema?->validate($context);
        $evaluation = new Evaluation($this->operators, $trace || $diagnostic, $diagnostic, $this->sensitive, $this->actionSchema, $this->strict, $at);
        $decision = $evaluation->run($set, $context);
        if (null !== $this->onDecision) {
            ($this->onDecision)($definition->id, $decision);
        }

        return $decision;
    }

    /**
     * @param iterable<array-key, array<array-key, mixed>|Context|ContextProvider> $dataset
     * @return \Generator<array-key, Decision>
     */
    public function evaluateBatch(Rule|RuleSet $definition, iterable $dataset, ?\DateTimeInterface $at = null): \Generator
    {
        foreach ($dataset as $key => $context) {
            yield $key => $this->evaluate($definition, $context, at: $at);
        }
    }
}
