<?php

declare(strict_types=1);

namespace Icinga\Module\Topologygauges;

/**
 * The gauges there are, each is a type of element. public/js/gauges.js draws them.
 */
enum Kind: string
{
    /** A big number with its unit */
    case Number = 'number';

    /** A bar from the minimum to the maximum */
    case Bar = 'bar';

    /** Half a ring from the minimum to the maximum */
    case Dial = 'dial';

    /**
     * @param ?string $type Of an element, the topology module puts the name of this module in front
     */
    public static function of(?string $type): ?self
    {
        return $type !== null && str_starts_with($type, 'topologygauges-')
            ? self::tryFrom(substr($type, strlen('topologygauges-')))
            : null;
    }

    /**
     * Whether it shows where the value is between a minimum and a maximum
     */
    public function hasScale(): bool
    {
        return $this !== self::Number;
    }
}
