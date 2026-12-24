<?php

declare(strict_types=1);

namespace Icinga\Module\Topologygauges;

use Icinga\Module\Topologygauges\Tests\FigureTest;

/**
 * A number as a gauge writes it: short enough for a small box, whatever its size
 *
 * @see FigureTest
 */
final class Figure
{
    /** How long a unit can be, in letters */
    public const MAX_UNIT = 12;

    /** From where on a number is written in thousands, millions and so on */
    private const LONG = 100000;

    private const STEPS = ['k' => 1e3, 'M' => 1e6, 'G' => 1e9, 'T' => 1e12, 'P' => 1e15];

    /**
     * @return array{string, string} The number and what is written after it, like ["890.5", "Mbit"] or
     *     ["1.2", "M req"]
     */
    public static function of(float $value, ?string $unit): array
    {
        $unit = mb_substr(trim($unit ?? ''), 0, self::MAX_UNIT);
        if (! is_finite($value)) {
            return ['–', $unit];
        }

        $size = abs($value);
        if ($size < self::LONG) {
            return [self::round($value), $unit];
        }

        $step = 'k';
        $divisor = self::STEPS[$step];
        foreach (self::STEPS as $name => $factor) {
            if ($size < $factor) {
                continue;
            }

            $step = $name;
            $divisor = $factor;
        }

        // 1.5 GB reads better than 1.5 G B, but 1.5 M % is no unit
        $joined = preg_match('/^(B|bit|b|Hz|W|V|A)$/', $unit) === 1;
        $number = $value / $divisor;
        if (abs($number) >= self::LONG) {
            return [sprintf('%.1e', $value), $unit];
        }

        return [self::round($number), $joined ? $step . $unit : trim("$step $unit")];
    }

    /**
     * Three digits that matter are enough to read a gauge
     */
    private static function round(float $value): string
    {
        $size = abs($value);
        $digits = match (true) {
            $size >= 100 => 0,
            $size >= 10  => 1,
            default      => 2
        };

        // No "-0"
        return (string) (round($value, $digits) + 0.0);
    }
}
