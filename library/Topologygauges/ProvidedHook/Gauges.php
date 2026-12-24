<?php

declare(strict_types=1);

namespace Icinga\Module\Topologygauges\ProvidedHook;

use Closure;
use Icinga\Module\Topology\Hook\V1\ElementType;
use Icinga\Module\Topology\Hook\V1\ExtensionHook;
use Icinga\Module\Topology\Hook\V1\Field;
use Icinga\Module\Topology\Hook\V1\Item;
use Icinga\Module\Topology\Hook\V1\Reading;
use Icinga\Module\Topology\Hook\V1\Readings;
use Icinga\Module\Topology\Hook\V1\Section;
use Icinga\Module\Topologygauges\Face;
use Icinga\Module\Topologygauges\Figure;
use Icinga\Module\Topologygauges\Gauge;
use Icinga\Module\Topologygauges\Kind;
use Icinga\Module\Topologygauges\Tests\GaugesTest;
use Icinga\Module\Topologygauges\Tint;
use ipl\I18n\Translation;
use ipl\Validator\StringLengthValidator;
use ipl\Web\Url;

/**
 * Gauges as types of element of the plans: one value of a service as a big number, a bar or a dial. The topology
 * module stores what the user set with the plan and reads the value, public/js/gauges.js draws.
 *
 * @see GaugesTest
 */
final class Gauges extends ExtensionHook
{
    use Translation;

    /** @var Closure(string, array<string, string>): Url */
    private readonly Closure $url;

    /**
     * @param ?Closure(string, array<string, string>): Url $url Makes the link to Icinga DB Web, for the tests
     */
    public function __construct(?Closure $url = null)
    {
        $this->translationDomain = 'topologygauges';
        $this->url = $url ?? Url::fromPath(...);
    }

    public function label(): string
    {
        return $this->translate('Gauge');
    }

    /**
     * @return list<ElementType>
     */
    public function types(): array
    {
        $type = fn(Kind $kind, string $label, string $icon): ElementType => new ElementType(
            $kind->value,
            $label,
            $icon,
            fields: [Field::Label],
            resizable: true
        );

        return [
            $type(Kind::Number, $this->translate('Number'), 'hashtag'),
            $type(Kind::Bar, $this->translate('Bar'), 'bars-progress'),
            $type(Kind::Dial, $this->translate('Dial'), 'gauge-high')
        ];
    }

    /**
     * @return list<string>
     */
    public function scripts(): array
    {
        return ['gauges.js'];
    }

    /**
     * @param list<Item> $items
     */
    public function decorate(array $items, Readings $readings): void
    {
        $gauges = [];
        foreach ($items as $item) {
            if (! (Kind::of($item->type) instanceof Kind)) {
                continue;
            }

            $gauges[] = [$item, Gauge::from($item->settings)];
        }

        // One query for all of them
        $names = [];
        foreach ($gauges as [, $gauge]) {
            if ($gauge->value === null) {
                continue;
            }

            $names[$gauge->value] = $gauge->value;
        }

        if ($names !== []) {
            $readings->load(...array_values($names));
        }

        foreach ($gauges as [$item, $gauge]) {
            $reading = $gauge->value === null ? null : $readings->get($gauge->value);
            $service = $gauge->service();
            $face = Face::of($gauge, $reading, $service === null ? null : $readings->state($service));
            $item->content($face);
            if ($reading instanceof Reading && $service !== null) {
                // Its label can say anything, and it may shorten the number
                $item->tip(str_replace('!', ': ', $service), $reading->text());
                [$host, $name] = explode('!', $service, 2);
                $item->opens(($this->url)('icingadb/service', ['name' => $name, 'host.name' => $host]));
            }

            $level = $face['level'] ?? null;
            if (! $gauge->alarm || ! is_string($level) || ! isset(Item::STATES[$level])) {
                continue;
            }

            $item->shows($level);
        }
    }

    public function fields(Section $section, Item $item): void
    {
        $kind = Kind::of($item->type);
        if (! $kind instanceof Kind) {
            return;
        }

        $gauge = Gauge::from($item->settings);
        $section->addMeter('value', [
            'label'       => $this->translate('Value'),
            'description' => $this->translate('One value of the performance data of a service')
        ], $item->settings);
        $section->add('text', 'unit', [
            'label'       => $this->translate('Unit'),
            'value'       => $gauge->unit,
            'placeholder' => $this->translate('As the check says'),
            'validators'  => [new StringLengthValidator(['max' => Figure::MAX_UNIT])]
        ]);
        $section->add('select', 'tint', [
            'label'   => $this->translate('Color'),
            'value'   => $gauge->tint->value,
            'options' => [
                Tint::Thresholds->value => $this->translate('By the thresholds'),
                Tint::State->value      => $this->translate('By the state of the service'),
                Tint::Plain->value      => $this->translate('Always blue')
            ]
        ]);
        $section->add('checkbox', 'alarm', [
            'label'       => $this->translate('Count as a problem'),
            'value'       => $gauge->alarm ? 'y' : 'n',
            'description' => $this->translate(
                'A gauge that is not green has a colored frame, counts as a problem of its group and at the tab of the'
                . ' plan, and stays when the plan shows only the problems'
            )
        ]);
        $section->addHint($kind->hasScale()
            ? $this->translate('A bar and a dial need a maximum: set one if the check reports none.')
            : $this->translate('Drag the corner to size it.'));
    }

    /**
     * @param array<string, mixed> $values
     *
     * @return array<string, string|float|bool>
     */
    public function settings(array $values, Item $item): array
    {
        return Kind::of($item->type) instanceof Kind ? Gauge::from($values)->toArray() : [];
    }
}
