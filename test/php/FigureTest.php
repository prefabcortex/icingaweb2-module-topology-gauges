<?php

declare(strict_types=1);

namespace Icinga\Module\Topologygauges\Tests;

use Icinga\Module\Topologygauges\Figure;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FigureTest extends TestCase
{
    /**
     * @return array<string, array{float, ?string, array{string, string}}>
     */
    public static function figures(): array
    {
        return [
            'a load'                 => [0.4211, null, ['0.42', '']],
            'tens keep one decimal'  => [42.26, '%', ['42.3', '%']],
            'hundreds keep none'     => [890.49, 'Mbit', ['890', 'Mbit']],
            'zero'                   => [0.0, 'ms', ['0', 'ms']],
            'no minus zero'          => [-0.001, null, ['0', '']],
            'negative'               => [-12.34, '°C', ['-12.3', '°C']],
            'just below the long'    => [99999.0, 'B', ['99999', 'B']],
            'bytes get a step'       => [1536000000.0, 'B', ['1.54', 'GB']],
            'bits too'               => [250000.0, 'bit', ['250', 'kbit']],
            'other units stay apart' => [2500000.0, 'req', ['2.5', 'M req']],
            'no unit'                => [2500000.0, null, ['2.5', 'M']],
            'huge'                   => [1.5e21, 'B', ['1.5e+21', 'B']],
            'negative and long'      => [-2500000.0, 'B', ['-2.5', 'MB']],
            'not a number'           => [NAN, '%', ['–', '%']],
            'endless'                => [INF, null, ['–', '']],
            'a long unit is cut'     => [1.0, 'requests per second', ['1', 'requests per']]
        ];
    }

    /**
     * @param array{string, string} $expected
     */
    #[DataProvider('figures')]
    public function testANumberIsShortEnoughToRead(float $value, ?string $unit, array $expected): void
    {
        self::assertSame($expected, Figure::of($value, $unit));
    }
}
