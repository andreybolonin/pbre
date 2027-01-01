<?php

declare(strict_types=1);

namespace Pbre;

use Pbre\Internal\Values;

final readonly class FieldRef implements \JsonSerializable
{
    private function __construct(public string $path)
    {
        Values::path($path);
    }

    public static function of(string $path): self
    {
        return new self($path);
    }

    /** @return array{field: string} */
    public function jsonSerialize(): array
    {
        return ['field' => $this->path];
    }
}
