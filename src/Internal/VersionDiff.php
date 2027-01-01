<?php

declare(strict_types=1);

namespace Pbre\Internal;

/** @internal */
final class VersionDiff
{
    /** @return list<array<string, mixed>> */
    public static function compare(string $before, string $after): array
    {
        $changes = [];
        self::walk(json_decode($before, false, 192, JSON_THROW_ON_ERROR), json_decode($after, false, 192, JSON_THROW_ON_ERROR), '', $changes);

        return $changes;
    }

    /** @param list<array<string, mixed>> $changes */
    private static function walk(mixed $a, mixed $b, string $path, array &$changes): void
    {
        if ($a === $b) {
            return;
        }

        if (($a instanceof \stdClass && $b instanceof \stdClass) || (is_array($a) && is_array($b))) {
            $before = (array) $a;
            $after = (array) $b;
            // Delete trailing list items in reverse order so indices stay valid.
            foreach (array_reverse(array_keys(array_diff_key($before, $after))) as $key) {
                $changes[] = ['op' => 'remove', 'path' => self::path($path, $key)];
            }
            foreach ($after as $key => $value) {
                $child = self::path($path, $key);
                if (!array_key_exists($key, $before)) {
                    $changes[] = ['op' => 'add', 'path' => $child, 'value' => $value];
                } else {
                    self::walk($before[$key], $value, $child, $changes);
                }
            }

            return;
        }

        $changes[] = ['op' => 'replace', 'path' => $path, 'value' => $b];
    }

    private static function path(string $path, int|string $key): string
    {
        return $path.'/'.str_replace(['~', '/'], ['~0', '~1'], (string) $key);
    }
}
