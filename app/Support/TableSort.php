<?php

namespace App\Support;

use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Eloquent\Builder;

/**
 * Column chosen with the up / down arrows of a report table's headings (partials.column-sort).
 * The address holds "<column>-asc" or "<column>-desc"; the Date heading uses plain "asc" / "desc" (DateSort).
 */
class TableSort
{
    /**
     * @param  list<string>  $columns  the only columns that may be chosen
     * @return array{0: string, 1: 'asc'|'desc'}|null
     */
    public static function chosen(string $key, array $columns): ?array
    {
        $value = request()->query($key);
        if (! is_string($value) || ! preg_match('/^([a-z_]+)-(asc|desc)$/', $value, $match) || ! in_array($match[1], $columns, true)) {
            return null;
        }

        return [$match[1], $match[2]];
    }

    /**
     * Orders a query by the chosen column, or by its date when none is chosen.
     *
     * @param  array<string, string|Expression|Builder>  $columns  column name in the address => what to order by
     */
    public static function query(Builder $query, string $key, string $dateColumn, array $columns): Builder
    {
        $chosen = self::chosen($key, array_keys($columns));
        [$orderBy, $direction] = $chosen ? [$columns[$chosen[0]], $chosen[1]] : [$dateColumn, DateSort::direction($key)];

        return $query->orderBy($orderBy, $direction)->orderBy('id', $direction);
    }

    /**
     * Sorts rows already in memory by the chosen column; null when none is chosen.
     *
     * @param  array<array-key, array<string, mixed>>  $rows
     * @param  list<string>  $columns  row keys that may be chosen
     * @return list<array<string, mixed>>|null
     */
    public static function rows(array $rows, string $key, array $columns): ?array
    {
        if (! $chosen = self::chosen($key, $columns)) {
            return null;
        }
        [$column, $direction] = $chosen;

        usort($rows, function (array $first, array $second) use ($column, $direction): int {
            [$a, $b] = [$first[$column] ?? '', $second[$column] ?? ''];
            $order = is_string($a) || is_string($b) ? strnatcasecmp((string) $a, (string) $b) : $a <=> $b;

            return $direction === 'asc' ? $order : -$order;
        });

        return $rows;
    }
}
