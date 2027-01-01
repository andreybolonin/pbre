<?php

declare(strict_types=1);

namespace Pbre;

final class RuleSet
{
    /** @var list<Rule> */
    public private(set) array $rules = [];
    /** @var list<Action> */
    public private(set) array $fallback = [];
    public private(set) Strategy $strategy = Strategy::AllMatches;

    private function __construct(public readonly string $id)
    {
        if ('' === trim($id)) {
            throw new \InvalidArgumentException('A set needs an ID.');
        }
    }

    public static function create(string $id): self
    {
        return new self($id);
    }

    public function strategy(Strategy $strategy): self
    {
        $copy = clone $this;
        $copy->strategy = $strategy;

        return $copy;
    }

    public function add(Rule $rule, Rule ...$more): self
    {
        $copy = clone $this;
        $copy->rules = [...$this->rules, $rule, ...array_values($more)];

        return $copy;
    }

    public function fallback(Action $action, Action ...$more): self
    {
        $copy = clone $this;
        $copy->fallback = [$action, ...array_values($more)];

        return $copy;
    }
}
