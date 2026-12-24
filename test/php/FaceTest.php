<?php

declare(strict_types=1);

namespace Icinga\Module\Topologygauges\Tests;

use Icinga\Module\Topology\Hook\V1\Reading;
use Icinga\Module\Topologygauges\Face;
use Icinga\Module\Topologygauges\Gauge;
use PHPUnit\Framework\TestCase;

final class FaceTest extends TestCase
{
    private const DOWN = 'fw1!wan!down_mbit';

    public function testWithoutAValueItSaysWhy(): void
    {
        self::assertSame(['empty' => true], Face::of(new Gauge(), null, null));
        self::assertSame(['empty' => true], Face::of(new Gauge(), new Reading(1), 'ok'));
        self::assertSame(['missing' => true], Face::of(new Gauge(self::DOWN), null, 'ok'));
    }

    public function testItHasTheNumberTheLevelAndTheScale(): void
    {
        $face = Face::of(new Gauge(self::DOWN), new Reading(890, 1000, 0, 'Mbit', 800, 950, 'down'), 'ok');

        self::assertSame([
            'text'  => '890',
            'unit'  => 'Mbit',
            'name'  => 'down',
            'level' => 'warning',
            'part'  => 0.89,
            'min'   => '0',
            'max'   => '1000',
            'zones' => [[0.8, 0.95, 'warning'], [0.95, 1.0, 'critical']]
        ], $face);
    }

    public function testWithoutAMaximumThereIsNoScale(): void
    {
        $face = Face::of(new Gauge(self::DOWN), new Reading(3.2, warning: 5), null);

        self::assertSame(['text' => '3.2', 'unit' => '', 'name' => '', 'level' => 'ok'], $face);
    }

    public function testTheNumbersOfTheUserGoOverThoseOfTheCheck(): void
    {
        $gauge = Gauge::from(
            ['value' => self::DOWN, 'value_max' => '500', 'value_critical' => 400, 'unit' => 'MBit/s']
        );
        $face = Face::of($gauge, new Reading(450, 1000, null, 'Mbit', 800, 950), null);

        self::assertSame('critical', $face['level']);
        self::assertSame(0.9, $face['part']);
        self::assertSame('500', $face['max']);
        self::assertSame('MBit/s', $face['unit']);
        // The warning of the check is above the maximum of the user: there is nothing to draw for it
        self::assertSame([[0.8, 1.0, 'critical']], $face['zones']);
    }

    public function testAValueOutsideItsScaleIsAtItsEnd(): void
    {
        $gauge = new Gauge(self::DOWN);

        self::assertSame(1.0, Face::of($gauge, new Reading(1500, 1000), null)['part']);
        self::assertSame(0.0, Face::of($gauge, new Reading(-5, 100), null)['part']);
        self::assertSame('1500', Face::of($gauge, new Reading(1500, 1000), null)['text']);
        // From -20 to 40 degrees
        self::assertSame(0.5, Face::of($gauge, new Reading(10, 40, -20), null)['part']);
        self::assertSame('-20', Face::of($gauge, new Reading(10, 40, -20), null)['min']);
    }

    public function testLowValuesCanBeTheBadOnes(): void
    {
        $reading = new Reading(15, 100, 0, '%', 20, 10);

        self::assertSame([[0.0, 0.1, 'critical'], [0.1, 0.2, 'warning']], Face::zones($reading));
        self::assertSame('warning', Face::of(new Gauge(self::DOWN), $reading, null)['level']);
    }

    public function testOneThresholdAloneHasItsZone(): void
    {
        self::assertSame([[0.8, 1.0, 'warning']], Face::zones(new Reading(1, 100, warning: 80)));
        self::assertSame([[0.9, 1.0, 'critical']], Face::zones(new Reading(1, 100, critical: 90)));
        self::assertSame([], Face::zones(new Reading(1, 100)));
        self::assertSame([], Face::zones(new Reading(1, warning: 80, critical: 90)));
        // Thresholds outside the scale
        self::assertSame([], Face::zones(new Reading(1, 100, warning: 200, critical: 300)));
    }

    public function testTheStateOfTheServiceOrNothingCanColorIt(): void
    {
        $reading = new Reading(990, 1000, warning: 800, critical: 950);
        $state = Gauge::from(['value' => self::DOWN, 'tint' => 'state']);
        $plain = Gauge::from(['value' => self::DOWN, 'tint' => 'plain']);

        self::assertSame('ok', Face::of($state, $reading, 'ok')['level']);
        self::assertSame('warning', Face::of($state, $reading, 'warning')['level']);
        self::assertSame('unknown', Face::of($state, $reading, null)['level']);
        self::assertSame('unknown', Face::of($state, $reading, 'bogus')['level']);
        self::assertSame([], Face::of($state, $reading, 'ok')['zones']);
        self::assertSame('none', Face::of($plain, $reading, 'critical')['level']);
    }
}
