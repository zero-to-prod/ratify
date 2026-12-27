<?php

declare(strict_types=1);

use Pest\Rector\Set\PestSetList;
use Rector\Config\RectorConfig;

return RectorConfig::configure()
    ->withPaths([
        __DIR__.'/src',
        __DIR__.'/tests',
    ])
    // It loses its workers now and then, and then fails for files that nothing is wrong with.
    ->withoutParallel()
    // It is Stringable without saying so, which is what it is there for.
    ->withSkip([__DIR__.'/tests/Fixtures/Subjects/Talker.php'])
    ->withPhpSets(php84: true)
    ->withSets([
        PestSetList::CODING_STYLE,
    ]);
