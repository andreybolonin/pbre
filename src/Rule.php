<?php

declare(strict_types=1);

namespace Pbre;

final class Rule
{
    private ?Condition $conditions = null;
    /** @var list<Action> */
    public private(set) array $actions = [];
    public private(set) int $priority = 0;
    public private(set) bool $enabled = true;
    public private(set) ?string $exclusiveGroup = null;
    public private(set) ?string $from = null;
    public private(set) ?string $until = null;

    private function __construct(public readonly string $id, public readonly ?string $name)
    {
        if ('' === trim($id)) {
            throw new \InvalidArgumentException('A rule needs an ID.');
        }
    }

    public static function create(string $id, ?string $name = null): self
    {
        return new self($id, $name);
    }

    public function condition(): Condition
    {
        return $this->conditions ?? throw new \InvalidArgumentException('Missing condition on '.$this->id);
    }

    public function when(Condition $condition): self
    {
        $copy = clone $this;
        $copy->conditions = $condition;

        return $copy;
    }

    public function then(Action $action, Action ...$more): self
    {
        $copy = clone $this;
        $copy->actions = [...$this->actions, $action, ...array_values($more)];

        return $copy;
    }

    public function priority(int $priority): self
    {
        $copy = clone $this;
        $copy->priority = $priority;

        return $copy;
    }

    public function enabled(bool $enabled): self
    {
        $copy = clone $this;
        $copy->enabled = $enabled;

        return $copy;
    }

    public function exclusiveGroup(string $group): self
    {
        if ('' === trim($group)) {
            throw new \InvalidArgumentException('An exclusive group needs a name.');
        }
        $copy = clone $this;
        $copy->exclusiveGroup = $group;

        return $copy;
    }

    public function validDuring(?string $from, ?string $until): self
    {
        $start = null === $from ? null : Internal\Values::date($from);
        $end = null === $until ? null : Internal\Values::date($until);
        if (null !== $start && null !== $end && $start >= $end) {
            throw new \InvalidArgumentException('Invalid validity period.');
        }
        $copy = clone $this;
        $copy->from = $from;
        $copy->until = $until;

        return $copy;
    }
}
