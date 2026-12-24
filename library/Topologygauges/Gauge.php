<?php

declare(strict_types=1);

namespace Icinga\Module\Topologygauges;

use Icinga\Module\Topology\Hook\V1\Reading;
use Icinga\Module\Topologygauges\Tests\GaugeTest;

/**
 * What the user set for a gauge. Stored by the topology module as the settings of its element.
 *
 * @see GaugeTest
 */
final readonly class Gauge
{
    /** The numbers of the scale the user can set, see Section::addMeter() of the topology module */
    private const SCALE = ['value_min', 'value_max', 'value_warning', 'value_critical'];

    /**
     * @param ?string $value What it shows, as "host!service!value"
     * @param array<string, float> $scale The numbers of {@see SCALE} the user set
     * @param bool $alarm Whether its color is its state in the plan: frame, problems of its group, focus
     * @param string $unit Instead of the unit of the check
     */
    public function __construct(
        public ?string $value = null,
        public array $scale = [],
        public Tint $tint = Tint::Thresholds,
        public bool $alarm = false,
        public string $unit = ''
    ) {
    }

    /**
     * A gauge from what is stored or what its fields hold. What does not fit is left out, so it is always shown.
     *
     * @param array<string, mixed> $values
     */
    public static function from(array $values): self
    {
        $string = fn(string $name): string => is_string($values[$name] ?? null) ? trim($values[$name]) : '';
        $scale = [];
        foreach (self::SCALE as $name) {
            $number = $values[$name] ?? null;
            if (! is_numeric($number) || ! is_finite((float) $number)) {
                continue;
            }

            $scale[$name] = (float) $number;
        }

        return new self(
            $string('value') === '' ? null : $string('value'),
            $scale,
            Tint::tryFrom($string('tint')) ?? Tint::Thresholds,
            in_array($values['alarm'] ?? null, [true, 'y', '1', 1], true),
            mb_substr($string('unit'), 0, Figure::MAX_UNIT)
        );
    }

    /**
     * Only what is set
     *
     * @return array<string, string|float|bool>
     */
    public function toArray(): array
    {
        return array_filter([
            'value' => $this->value ?? '',
            ...$this->scale,
            'tint'  => $this->tint === Tint::Thresholds ? '' : $this->tint->value,
            'alarm' => $this->alarm,
            'unit'  => $this->unit
        ], fn(string|float|bool $value): bool => $value !== '' && $value !== false);
    }

    /**
     * The service of the value, as "host!service"
     */
    public function service(): ?string
    {
        $parts = explode('!', $this->value ?? '', 3);

        return count($parts) === 3 ? "$parts[0]!$parts[1]" : null;
    }

    /**
     * The reading on the scale of the user. Thresholds are a pair: if the user set one, those of the check do not
     * count, or a critical one of the user below the warning one of the check would turn the scale around.
     */
    public function tuned(Reading $reading): Reading
    {
        $own = isset($this->scale['value_warning']) || isset($this->scale['value_critical']);
        $tuned = $reading->tuned($this->scale);

        return $own
            ? new Reading(
                $tuned->value,
                $tuned->max,
                $tuned->min,
                $tuned->unit,
                $this->scale['value_warning'] ?? null,
                $this->scale['value_critical'] ?? null,
                $tuned->name
            )
            : $tuned;
    }

    /**
     * What colors it: "ok", "warning", "critical", "unknown" or "pending", or "none" for a gauge that is always blue
     *
     * @param ?string $state Of its service, null if the user may not see it
     */
    public function level(Reading $reading, ?string $state): string
    {
        return match ($this->tint) {
            Tint::Thresholds => $this->tuned($reading)->level(),
            Tint::State      => in_array($state, ['ok', 'warning', 'critical', 'pending'], true) ? $state : 'unknown',
            Tint::Plain      => 'none'
        };
    }
}
