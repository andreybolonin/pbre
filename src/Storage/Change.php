<?php

declare(strict_types=1);

namespace Pbre\Storage;

enum Change: string
{
    case Saved = 'saved';
    case Published = 'published';
    case DraftDiscarded = 'draft_discarded';
    case Archived = 'archived';
    case RolledBack = 'rolled_back';

    public function publishes(): bool
    {
        return self::Published === $this || self::RolledBack === $this;
    }
}
