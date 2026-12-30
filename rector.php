<?php

declare(strict_types=1);

use Pest\Rector\Set\PestSetList;
use Rector\Config\RectorConfig;
use Rector\Php55\Rector\String_\StringClassNameToClassConstantRector;

return RectorConfig::configure()
    ->withPaths([
        __DIR__.'/src',
        __DIR__.'/tests',
    ])
    ->withoutParallel()
    ->withSkip([
        __DIR__.'/tests/Fixtures/Subjects/Talker.php',
        StringClassNameToClassConstantRector::class => [__DIR__.'/tests'],
    ])
    ->withPhpSets(php84: true)
    ->withSets([
        PestSetList::CODING_STYLE,
    ]);
