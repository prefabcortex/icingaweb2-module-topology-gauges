<?php

declare(strict_types=1);

namespace Icinga\Module\Topologygauges;

/**
 * What gives a gauge its color
 */
enum Tint: string
{
    /** The thresholds of the check or those the user set */
    case Thresholds = 'thresholds';

    /** The state of the service, whatever its value is */
    case State = 'state';

    /** Nothing, it is always blue */
    case Plain = 'plain';
}
