<?php

declare(strict_types=1);

namespace Icinga\Module\Topologygauges\Tests;

use Icinga\Module\Topologygauges\Gauge;
use Icinga\Module\Topologygauges\Kind;
use Icinga\Module\Topologygauges\Tint;
use PHPUnit\Framework\TestCase;

final class GaugeTest extends TestCase
{
    public function testOnlyWhatIsSetIsStored(): void
    {
        self::assertSame([], Gauge::from([])->toArray());
        self::assertSame([], Gauge::from([
            'value' => '  ', 'value_max' => '', 'value_min' => null, 'tint' => 'thresholds', 'alarm' => 'n',
            'unit'  => ''
        ])->toArray());
        self::assertSame(
            ['value' => 'a!b!c', 'value_min' => -5.0, 'value_max' => 100.0, 'tint' => 'state', 'alarm' => true,
                'unit' => '%'],
            Gauge::from([
                'value' => ' a!b!c ', 'value_max' => '100', 'value_min' => '-5', 'tint' => 'state', 'alarm' => 'y',
                'unit' => ' % ', 'other' => 1
            ])->toArray()
        );
    }

    public function testWhatDoesNotFitIsLeftOut(): void
    {
        $gauge = Gauge::from([
            'value' => ['x'], 'value_max' => 'many', 'value_warning' => 'INF', 'tint' => 'rainbow', 'alarm' => 'yes',
            'unit' => str_repeat('m', 40)
        ]);

        self::assertNull($gauge->value);
        self::assertSame([], $gauge->scale);
        self::assertSame(Tint::Thresholds, $gauge->tint);
        self::assertFalse($gauge->alarm);
        self::assertSame(12, mb_strlen($gauge->unit));
    }

    public function testWhatIsStoredComesBackTheSame(): void
    {
        $stored = ['value' => 'a!b!c', 'value_critical' => 0.5, 'tint' => 'plain', 'alarm' => true];

        self::assertSame($stored, Gauge::from($stored)->toArray());
    }

    public function testTheServiceIsTheValueWithoutItsName(): void
    {
        self::assertSame('fw1!wan', Gauge::from(['value' => 'fw1!wan!down_mbit'])->service());
        self::assertSame('fw1!wan', Gauge::from(['value' => 'fw1!wan!a!b'])->service());
        self::assertNull(Gauge::from(['value' => 'fw1!wan'])->service());
        self::assertNull(Gauge::from([])->service());
    }

    public function testAKindIsATypeOfThisModule(): void
    {
        self::assertSame(Kind::Dial, Kind::of('topologygauges-dial'));
        self::assertNull(Kind::of('topology-dial'));
        self::assertNull(Kind::of('topologygauges-clock'));
        self::assertNull(Kind::of(null));
        self::assertFalse(Kind::Number->hasScale());
        self::assertTrue(Kind::Bar->hasScale());
    }
}
