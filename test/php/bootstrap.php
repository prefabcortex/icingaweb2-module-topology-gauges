<?php

declare(strict_types=1);

use ipl\I18n\NoopTranslator;
use ipl\I18n\StaticTranslator;

// The module's own classes come from Composer (autoload-dev), ipl and Icinga Web's libraries from the parent folder
require dirname(__DIR__, 2) . '/vendor/autoload.php';
require dirname(__DIR__, 3) . '/icinga-php-library/vendor/autoload.php';

// Icinga Web and the topology module are not installed with Composer, the tests need the links and the hook
spl_autoload_register(function (string $class): void {
    $topology = 'Icinga\\Module\\Topology\\';
    if (str_starts_with($class, $topology)) {
        $file = '/icingaweb2-module-topology/library/Topology/' . substr($class, strlen($topology));
    } elseif (str_starts_with($class, 'Icinga\\') && ! str_starts_with($class, 'Icinga\\Module\\')) {
        $file = '/icingaweb2/library/' . $class;
    } else {
        return;
    }

    $file = dirname(__DIR__, 3) . str_replace('\\', '/', $file) . '.php';
    if (! is_file($file)) {
        return;
    }

    require $file;
});

// Without Icinga Web the texts stay as they are in the code
StaticTranslator::$instance = new NoopTranslator();
