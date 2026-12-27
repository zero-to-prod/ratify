<?php

use Mago\Sdk\Extension;
use Mago\Sdk\Worker;
use Tests\Interop\Mago\Asked;
use Zerotoprod\Ratify\Ratify;

require dirname(__DIR__, 3).'/vendor/autoload.php';

$definition = $argv[1] ?? '';

new Worker(new Extension('ratify/asked', 'Ratify', '1.0.0', analyzerPlugins: [new Asked(Ratify::load($definition))]))->run();
