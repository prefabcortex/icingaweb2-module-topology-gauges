<?php

declare(strict_types=1);

namespace Icinga\Module\Topologygauges;

use Icinga\Module\Topology\Hook\V1\Reading;
use Icinga\Module\Topologygauges\Tests\FaceTest;

/**
 * What a gauge shows now, as public/js/gauges.js gets it: all numbers are written and placed here, the script
 * only draws.
 *
 * @see FaceTest
 */
final class Face
{
    /**
     * @param ?Reading $reading Null if there is no such value now or the user may not see it
     * @param ?string $state Of its service
     *
     * @return array<string, mixed> empty: nothing is chosen yet. missing: there is no value. Else text and unit,
     *     name, level, and with a scale: part (0 to 1), min and max as texts, zones as [from, to, level]
     */
    public static function of(Gauge $gauge, ?Reading $reading, ?string $state): array
    {
        if ($gauge->value === null) {
            return ['empty' => true];
        }

        if (! $reading instanceof Reading) {
            return ['missing' => true];
        }

        $reading = $gauge->tuned($reading);
        $unit = $gauge->unit === '' ? $reading->unit : $gauge->unit;
        [$text, $after] = Figure::of($reading->value, $unit);
        $face = [
            'text'  => $text,
            'unit'  => $after,
            'name'  => $reading->name,
            'level' => $gauge->level($reading, $state)
        ];
        $part = $reading->part();
        if ($part === null) {
            return $face;
        }

        return [
            ...$face,
            'part'  => round($part, 4),
            'min'   => trim(implode(' ', Figure::of($reading->min ?? 0.0, null))),
            'max'   => trim(implode(' ', Figure::of((float) $reading->max, null))),
            'zones' => $gauge->tint === Tint::Thresholds ? self::zones($reading) : []
        ];
    }

    /**
     * Where on the scale the check warns and where it is critical. A critical threshold below the warning one
     * means that low values are bad.
     *
     * @return list<array{float, float, string}> Each as from, to (0 to 1) and "warning" or "critical"
     */
    public static function zones(Reading $reading): array
    {
        $at = fn(?float $value): ?float => $value === null
            ? null
            : (new Reading($value, $reading->max, $reading->min))->part();
        $warning = $at($reading->warning);
        $critical = $at($reading->critical);
        $falling = $warning !== null && $critical !== null && $critical < $warning;
        $zones = $falling
            ? [[0.0, $critical, 'critical'], [$critical, $warning, 'warning']]
            : [[$warning, $critical ?? 1.0, 'warning'], [$critical, 1.0, 'critical']];

        $drawn = [];
        foreach ($zones as [$from, $to, $level]) {
            if ($from === null || $to === null || $to <= $from) {
                continue;
            }

            $drawn[] = [round($from, 4), round($to, 4), $level];
        }

        return $drawn;
    }
}
