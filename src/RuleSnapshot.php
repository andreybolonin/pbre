<?php

declare(strict_types=1);

namespace Pbre;

final readonly class RuleSnapshot
{
    public function __construct(
        public string $id,
        public int $revision,
        public int $version,
        public Rule|RuleSet|null $published,
        public Rule|RuleSet|null $draft,
    ) {
    }
}
