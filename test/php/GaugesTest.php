<?php

declare(strict_types=1);

namespace Icinga\Module\Topologygauges\Tests;

use Icinga\Module\Topology\Hook\V1\FixedReadings;
use Icinga\Module\Topology\Hook\V1\Item;
use Icinga\Module\Topology\Hook\V1\Kind;
use Icinga\Module\Topology\Hook\V1\PlainSection;
use Icinga\Module\Topology\Hook\V1\Reading;
use Icinga\Module\Topologygauges\ProvidedHook\Gauges;
use ipl\Web\Url;
use PHPUnit\Framework\TestCase;

final class GaugesTest extends TestCase
{
    private const DOWN = 'fw1!wan!down_mbit';

    private const LOAD = 'web01!load!load1';

    public function testItAddsThreeTypesThatAreSizedAndFramed(): void
    {
        $types = (new Gauges())->types();

        self::assertSame(['number', 'bar', 'dial'], array_column($types, 'name'));
        foreach ($types as $type) {
            self::assertTrue($type->resizable);
            self::assertTrue($type->framed);
            self::assertTrue($type->fades);
        }

        self::assertSame(['gauges.js'], (new Gauges())->scripts());
    }

    public function testEachGaugeGetsItsValueWithOneQueryForAll(): void
    {
        $readings = new FixedReadings([
            self::DOWN => new Reading(890, 1000, unit: 'Mbit', name: 'down'),
            self::LOAD => new Reading(0.42)
        ]);
        $dial = $this->gauge(1, 'dial', ['value' => self::DOWN]);
        $number = $this->gauge(2, 'number', ['value' => self::LOAD]);
        $again = $this->gauge(3, 'bar', ['value' => self::DOWN]);
        $gone = $this->gauge(4, 'bar', ['value' => 'gone!gone!gone']);
        $new = $this->gauge(5, 'number', []);
        $host = new Item(Kind::Element, 6, 'web01', ['value' => self::LOAD], 'up', host: 'web01');
        $note = new Item(Kind::Element, 7, '', ['value' => self::LOAD], type: 'topology-note');

        $this->hook()->decorate([$dial, $number, $again, $gone, $new, $host, $note], $readings);

        self::assertSame([self::DOWN, self::LOAD, 'gone!gone!gone'], $readings->loaded());
        self::assertSame('890', $dial->added()['content']['text'] ?? null);
        self::assertSame(0.89, $dial->added()['content']['part'] ?? null);
        self::assertSame('0.42', $number->added()['content']['text'] ?? null);
        self::assertSame($dial->added()['content'], $again->added()['content']);
        self::assertSame(['missing' => true], $gone->added()['content']);
        self::assertSame(['empty' => true], $new->added()['content']);
        self::assertNull($host->added()['content']);
        self::assertNull($note->added()['content']);
        self::assertSame([['name' => 'fw1: wan', 'value' => '890 Mbit']], $dial->added()['tips']);
        self::assertSame([['name' => 'web01: load', 'value' => '0.42']], $number->added()['tips']);
        self::assertSame([], $gone->added()['tips']);
        self::assertSame('/service?name=wan&host.name=fw1', $dial->added()['opens']);
        self::assertNull($gone->added()['opens']);
    }

    public function testAGaugeIsAProblemOnlyIfTheUserWantsThat(): void
    {
        $readings = new FixedReadings(
            [
                self::DOWN => new Reading(990, 1000, warning: 800, critical: 950),
                self::LOAD => new Reading(0.4, warning: 5)
            ],
            ['fw1!wan' => 'warning']
        );
        $quiet = $this->gauge(1, 'dial', ['value' => self::DOWN]);
        $loud = $this->gauge(2, 'dial', ['value' => self::DOWN, 'alarm' => true]);
        $fine = $this->gauge(3, 'number', ['value' => self::LOAD, 'alarm' => true]);
        $state = $this->gauge(4, 'bar', ['value' => self::DOWN, 'alarm' => true, 'tint' => 'state']);
        $plain = $this->gauge(5, 'bar', ['value' => self::DOWN, 'alarm' => true, 'tint' => 'plain']);
        $gone = $this->gauge(6, 'bar', ['value' => 'gone!gone!gone', 'alarm' => true]);

        $this->hook()->decorate([$quiet, $loud, $fine, $state, $plain, $gone], $readings);

        self::assertNull($quiet->added()['shown']);
        self::assertSame(['state' => 'critical', 'handled' => false], $loud->added()['shown']);
        self::assertSame(['state' => 'ok', 'handled' => false], $fine->added()['shown']);
        self::assertSame(['state' => 'warning', 'handled' => false], $state->added()['shown']);
        self::assertNull($plain->added()['shown']);
        // What cannot be read is no problem of the plan: a user who may not see the service would have one
        self::assertNull($gone->added()['shown']);
    }

    public function testOnlyAGaugeHasTheFields(): void
    {
        $gauges = new Gauges();
        $section = new PlainSection();
        $gauges->fields($section, new Item(Kind::Element, 1, 'web01', host: 'web01'));
        $gauges->fields($section, new Item(Kind::Plan, 1, 'Core'));
        $gauges->fields($section, new Item(Kind::Element, 1, '', type: 'topology-note'));
        self::assertSame([], $section->names());

        $settings = ['value' => self::DOWN, 'value_max' => 500.0, 'alarm' => true];
        $gauges->fields($section, $this->gauge(1, 'dial', $settings));

        self::assertSame(
            ['value', 'value_min', 'value_max', 'value_warning', 'value_critical', 'unit', 'tint', 'alarm'],
            $section->names()
        );
        self::assertSame(self::DOWN, $section->value('value'));
        self::assertEquals(500, $section->value('value_max'));
        self::assertSame('thresholds', $section->value('tint'));
        self::assertSame('y', $section->value('alarm'));
        self::assertCount(1, $section->hints());
    }

    public function testWhatTheFieldsHoldIsStoredAndWhatIsWrongIsRefused(): void
    {
        $gauges = new Gauges();
        $item = $this->gauge(1, 'bar', []);
        $section = new PlainSection(['value' => self::DOWN, 'value_max' => '500', 'tint' => 'plain', 'alarm' => 'y']);
        $gauges->fields($section, $item);

        self::assertSame([], $section->errors());
        self::assertSame(
            ['value' => self::DOWN, 'value_max' => 500.0, 'tint' => 'plain', 'alarm' => true],
            $gauges->settings($section->values(), $item)
        );
        self::assertSame([], $gauges->settings($section->values(), new Item(Kind::Element, 2, 'web01')));

        $wrong = new PlainSection(['unit' => str_repeat('m', 13), 'tint' => 'rainbow']);
        $gauges->fields($wrong, $item);
        self::assertCount(2, $wrong->errors());
    }

    private function hook(): Gauges
    {
        return new Gauges(function (string $path, array $params): Url {
            $url = self::createStub(Url::class);
            $url->method('getAbsoluteUrl')->willReturn(
                '/' . basename($path) . '?' . urldecode(http_build_query($params))
            );

            return $url;
        });
    }

    /**
     * @param array<string, mixed> $settings
     */
    private function gauge(int $id, string $kind, array $settings): Item
    {
        return new Item(Kind::Element, $id, '', $settings, type: "topologygauges-$kind");
    }
}
