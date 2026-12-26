<?php

use Symfony\Component\Finder\Finder;

arch('the core uses nothing but itself, PHP, Finder and the parser')
    ->expect('Zerotoprod\Ratify')
    ->toOnlyUse(['Zerotoprod\Ratify', 'Symfony\Component\Finder', 'PhpParser']);

it('names no tool, and no project, in the core', function () {
    $named = [];

    foreach (Finder::create()->files()->in(dirname(__DIR__).'/src') as $File) {
        // A type is written as an annotation that several analysers read.
        $contents = str_replace('@phpstan-', '@', $File->getContents());
        // `directory` has the name of one in it.
        preg_match_all('/(?<![a-z])(?i:phpstan|psalm|phpunit|pest|pint|rector)|[a-z](?:PhpStan|PHPStan|Psalm|Pest|Pint|Rector)|\bApp\b\\\\?/', $contents, $matches);

        foreach ($matches[0] as $name) {
            $named[] = "{$File->getFilename()}: $name";
        }
    }

    expect($named)->toBeEmpty();
});
