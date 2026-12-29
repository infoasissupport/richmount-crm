<?php

namespace App\Support;

use App\Models\Branch;
use Illuminate\Database\Eloquent\Model;

class DocumentNumber
{
    public const DEFAULT_PREFIX = 'RMC';

    /**
     * Two-digit year suffix starting from 27 (2027) and incrementing to 28, 29, etc.
     */
    public static function yearSuffix(): string
    {
        $year = max(27, (int) now()->format('y'));

        return str_pad((string) $year, 2, '0', STR_PAD_LEFT);
    }

    /**
     * Resolve the document prefix (e.g. RMC, RMW, RMA) for a branch.
     */
    public static function prefixForBranch(?int $branchId = null): string
    {
        $branch = $branchId ? Branch::find($branchId) : null;
        if (! $branch && auth()->check()) {
            $branch = auth()->user()?->branch;
        }
        if (! $branch) {
            $branch = Branch::orderBy('id')->first();
        }

        return $branch?->documentPrefix() ?: self::DEFAULT_PREFIX;
    }

    /**
     * Generate the next continuous document number:
     * {BRANCH_PREFIX}-{DOC_TYPE}-{SEQUENCE}-{YY} (e.g. RMC-LD-1001-27).
     * Numbering starts at 1001 per branch & document type and continues across years.
     *
     * @param  class-string<Model>  $modelClass
     */
    public static function next(string $modelClass, string $column, string $docType, ?int $branchId = null): string
    {
        $branchPrefix = strtoupper(trim(self::prefixForBranch($branchId)));
        $docType = strtoupper(trim($docType));
        $yearSuffix = self::yearSuffix();
        $likePrefix = "{$branchPrefix}-{$docType}-";

        $existing = $modelClass::withTrashed()
            ->whereNotNull($column)
            ->where($column, 'like', "{$likePrefix}%")
            ->pluck($column);

        $pattern = '/^'.preg_quote($branchPrefix.'-'.$docType, '/').'-(\d+)-\d{2}(?:_R\d+)?$/i';
        $seq = 1001;

        foreach ($existing as $value) {
            if (preg_match($pattern, (string) $value, $matches)) {
                $seq = max($seq, ((int) $matches[1]) + 1);
            }
        }

        $candidate = "{$branchPrefix}-{$docType}-{$seq}-{$yearSuffix}";
        while ($modelClass::withTrashed()->where($column, $candidate)->exists()) {
            $seq++;
            $candidate = "{$branchPrefix}-{$docType}-{$seq}-{$yearSuffix}";
        }

        return $candidate;
    }
}
