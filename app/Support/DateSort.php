<?php

namespace App\Support;

/**
 * Direction chosen with the up / down arrows of a table's date heading (partials.date-sort).
 */
class DateSort
{
    /**
     * "asc" or "desc" from the page address, or the table's own default when no arrow was used.
     */
    public static function direction(string $key, ?string $default = 'desc'): ?string
    {
        $direction = request()->query($key);

        return in_array($direction, ['asc', 'desc'], true) ? $direction : $default;
    }

    /**
     * Sorts report rows by their "date" text; rows without a date stay last.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    public static function rows(array $rows, string $direction): array
    {
        $time = fn (array $row): int|false => strtotime((string) ($row['date'] ?? ''));

        usort($rows, function (array $a, array $b) use ($time, $direction): int {
            [$first, $second] = [$time($a), $time($b)];
            if ($first === false || $second === false) {
                return ($first === false) <=> ($second === false);
            }

            return $direction === 'asc' ? $first <=> $second : $second <=> $first;
        });

        return $rows;
    }
}
