<?php

declare(strict_types=1);

namespace Pbre\Bridge\Symfony;

use Pbre\Decision;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\DataCollector\DataCollectorInterface;

final class RuleDataCollector implements DataCollectorInterface
{
    /** @var list<array{id: string, matches: list<string>, actions: int, ms: float}> */
    private array $rows = [];
    private int $total = 0;

    public function __invoke(string $id, Decision $decision): void
    {
        if (++$this->total <= 100) {
            $this->rows[] = [
                'id' => $id,
                'matches' => $decision->matchedRules(),
                'actions' => count($decision->actions()),
                'ms' => $decision->executionTime(),
            ];
        }
    }

    public function getName(): string
    {
        return 'pbre';
    }

    public function collect(Request $request, Response $response, ?\Throwable $exception = null): void
    {
    }

    public function reset(): void
    {
        $this->rows = [];
        $this->total = 0;
    }

    public function getTotal(): int
    {
        return $this->total;
    }

    /** @return list<array{id: string, matches: list<string>, actions: int, ms: float}> */
    public function getRows(): array
    {
        return $this->rows;
    }
}
