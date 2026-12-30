<?php

namespace App\Support;

/**
 * A report value with the look it has on the page: a coloured label, a coloured amount or a small second line.
 * Excel downloads write only the value; PDF downloads draw the rest (pdf.report).
 */
class ReportCell
{
    private function __construct(
        public readonly string|float $value,
        public readonly string $tone = '',
        public readonly bool $isPill = false,
        public readonly ?string $icon = null,
        public readonly ?string $small = null,
    ) {}

    /** Coloured label, with an icon (square corners) or a dot (rounded), as on the page. */
    public static function pill(string $value, string $tone, ?string $icon = null): self
    {
        return new self($value, $tone, true, $icon);
    }

    /** Amount in a page colour: green, amber, red or primary. */
    public static function amount(float $value, string $tone): self
    {
        return new self($value, $tone);
    }

    /** Bold text with a small line under it. */
    public static function withNote(string $value, string $small): self
    {
        return new self($value, small: $small);
    }
}
