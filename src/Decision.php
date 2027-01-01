<?php

declare(strict_types=1);

namespace Pbre;

final readonly class Decision implements \JsonSerializable
{
    /**
     * @internal
     * @param list<string> $matches
     * @param list<Action> $actions
     * @param list<array<string, mixed>> $trace
     */
    public function __construct(
        private array $matches,
        private array $actions,
        private array $trace,
        private float $milliseconds,
    ) {
    }

    public function matched(): bool
    {
        return [] !== $this->matches;
    }

    /** @return list<string> */
    public function matchedRules(): array
    {
        return $this->matches;
    }

    /** @return list<Action> */
    public function actions(): array
    {
        return $this->actions;
    }

    /** @return list<array<string, mixed>> */
    public function trace(): array
    {
        return $this->trace;
    }

    public function executionTime(): float
    {
        return $this->milliseconds;
    }

    /** @return list<array<string, mixed>> */
    public function failedConditions(): array
    {
        return $this->conditions('failed');
    }

    /** @return list<array<string, mixed>> */
    public function skippedConditions(): array
    {
        return $this->conditions('skipped');
    }

    public function explain(): string
    {
        $lines = [];
        foreach ($this->trace as $entry) {
            $lines[] = $entry['id'].' '.$entry['status'].(null === $entry['reason'] ? '' : ' ('.$entry['reason'].')');
            $this->walk($entry['condition'], static function (array $node, int $depth) use (&$lines): void {
                $line = str_repeat('  ', $depth).(isset($node['index']) ? '#'.$node['index'].' ' : '')
                    .(isset($node['field']) ? $node['field'].' ' : '').$node['operator'].' '.$node['status'];
                if (array_key_exists('actual', $node)) {
                    $line .= ' actual='.json_encode($node['actual'], JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);
                }
                if (array_key_exists('expected', $node)) {
                    $line .= ' expected='.json_encode($node['expected'], JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);
                }
                $lines[] = $line;
            });
        }
        if (!$this->trace) {
            $lines[] = $this->matches ? 'Matched '.implode(', ', $this->matches) : 'No rules matched';
        }
        if (!$this->matches && $this->actions) {
            $lines[] = 'Fallback';
        }

        return implode("\n", $lines);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'matchedRules' => $this->matches,
            'actions' => array_map(static fn (Action $a): array => ['type' => $a->type, 'parameters' => $a->parameters], $this->actions),
            'trace' => $this->trace,
            'executionTimeMs' => $this->milliseconds,
        ];
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    /** @return list<array<string, mixed>> */
    private function conditions(string $status): array
    {
        $result = [];
        foreach ($this->trace as $entry) {
            $this->walk($entry['condition'], static function (array $node) use (&$result, $status, $entry): void {
                if ($status === $node['status'] && ('skipped' === $status || isset($node['field']))) {
                    $result[] = ['rule' => $entry['id']] + $node;
                }
            });
        }

        return $result;
    }

    /** @param array<string, mixed> $node */
    private function walk(array $node, \Closure $visit, int $depth = 1): void
    {
        if (!$node) {
            return;
        }
        $visit($node, $depth);
        foreach ($node['children'] ?? [] as $child) {
            $this->walk($child, $visit, $depth + 1);
        }
    }
}
