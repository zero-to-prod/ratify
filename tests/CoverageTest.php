<?php

use Zerotoprod\Ratify\Coverage;
use Zerotoprod\Ratify\Shapes;

/** @param  array<array-key, mixed>  $shapes */
function coveredShapes(array $shapes, bool $complete = true): Shapes
{
    return new Shapes(__DIR__.'/Fixtures/project', 'Acme', 'src', $shapes, $complete);
}

/** @return list<string> */
function faultsOf(Shapes $Shapes): array
{
    return Coverage::faults($Shapes->coverage(), $Shapes->classes);
}

it('is data, by its folder', function () {
    $Coverage = new Coverage('\Acme\<A>\\', below: false, classes: ['One']);

    expect($Coverage)->key()->toBe('Acme\<A>')->plugins()->toBe([])
        ->and(json_encode($Coverage))->toBe('{"below":false,"optional":false,"classes":["One"]}')
        ->and(Coverage::combine([$Coverage, new Coverage('Acme\<A>', below: false, classes: ['One'])]))->toBe($Coverage)
        ->and(fn () => Coverage::combine([$Coverage, new Coverage('Acme\<A>')]))->toThrow(InvalidArgumentException::class);
});

it('asks nothing without any', function () {
    expect(Coverage::faults([], ['Acme\One']))->toBeEmpty()
        ->and(coveredShapes(['Acme\Rules' => []], complete: false)->coverage())->toBeEmpty();
});

it('reports what is not accounted for', function (array $shapes, array $faults) {
    expect(faultsOf(coveredShapes($shapes)))->toBe($faults);
})->with([
    'all is' => [['Acme' => []], []],
    'folders without a shape' => [['Acme\Actions' => [], 'Acme\Rules' => []], [
        'Acme\Integrations\Google\GoogleClient is in no folder that is accounted for.',
        'Acme\Integrations\Google\Read\ListCall is in no folder that is accounted for.',
        'Acme\Integrations\Mail\Read\FetchCall is in no folder that is accounted for.',
    ]],
    'a folder below one that does not cover it' => [['Acme\Actions' => [], 'Acme\Rules' => [], 'Acme\Integrations\<System>' => ['coversBelow' => false]], [
        'Acme\Integrations\Google\Read\ListCall is in no folder that is accounted for.',
        'Acme\Integrations\Mail\Read\FetchCall is in no folder that is accounted for.',
    ]],
    'a folder written out says how, and not its pattern' => [['Acme' => [], 'Acme\Integrations\<System>\Read' => ['coversBelow' => false], 'Acme\Integrations\Google\Read' => ['classes' => ['Gone' => []]]], [
        'Acme\Integrations\Google\Read\Gone is not there.',
    ]],
    'no folder for a pattern, and none for a name' => [['Acme' => [], 'Acme\Sources\<System>' => [], 'Acme\Values' => [], 'Acme\Old\<A>' => ['optional' => true]], [
        'Acme\Sources\<System> finds no folder.',
        'Acme\Values has no files.',
    ]],
    'a named class in each folder' => [['Acme' => [], 'Acme\Integrations\<System>' => ['classes' => ['<System>Client' => []]]], [
        'Acme\Integrations\Mail\MailClient is not there.',
    ]],
]);

it('counts a file that declares nothing', function () {
    expect(Coverage::faults([new Coverage('Acme\One')], ['Acme\One\_register']))->toBeEmpty();
});

it('reports what the tests of each shape would', function () {
    $folders = [
        'Acme', 'Acme\Actions', 'Acme\Rules', 'Acme\Sources', 'Acme\Integrations', 'Acme\Integrations\<System>', 'Acme\Integrations\Google',
        'Acme\Integrations\<System>\Read', 'Acme\Integrations\Google\Read', 'Acme\<Kind>\Google', 'Acme\Sources\<System>',
    ];
    mt_srand(11);
    $taken = 0;

    for ($run = 0; $run < 600; $run++) {
        $shapes = [];

        for ($folder = mt_rand(1, 5); $folder > 0; $folder--) {
            $shape = [];
            mt_rand(0, 1) === 0 && $shape['coversBelow'] = mt_rand(0, 1) === 0;
            mt_rand(0, 2) === 0 && $shape['optional'] = mt_rand(0, 1) === 0;
            mt_rand(0, 3) === 0 && $shape['classes'] = [pickOf(['GoogleClient', 'ListCall', 'Gone']) => []];
            $at = pickOf($folders);
            str_contains($at, '<System>') && mt_rand(0, 1) === 0 && $shape['classes'] = ['<System>Client' => []];
            $shapes[$at] = $shape;
        }

        try {
            $Shapes = coveredShapes($shapes);
        } catch (InvalidArgumentException) {
            continue;
        }

        $expected = [];

        foreach ($Shapes->classes as $class) {
            $folder = substr($class, 0, (int) strrpos($class, '\\'));

            if (! array_any($Shapes->all, fn (array $shape, string $above): bool => $folder === $above || (($shape['coversBelow'] ?? true) && str_starts_with($folder, "$above\\")))) {
                $expected[] = "$class is in no folder that is accounted for.";
            }
        }

        foreach ($Shapes->shapes as $pattern => $shape) {
            if (str_contains($pattern, '*') && ! ($shape['optional'] ?? false) && $Shapes->matching($pattern) === []) {
                $expected[] = array_combine(array_keys($Shapes->shapes), array_keys($Shapes->written))[$pattern].' finds no folder.';
            }
        }

        foreach ($Shapes->all as $namespace => $shape) {
            if (! ($shape['optional'] ?? false) && $Shapes->below($namespace) === []) {
                $expected[] = "$namespace has no files.";
            }

            foreach (array_keys($shape['classes'] ?? []) as $name) {
                // A folder that is not there has its own fault.
                if ($Shapes->below($namespace) !== [] && ! in_array("$namespace\\$name", $Shapes->classes, true)) {
                    $expected[] = "$namespace\\$name is not there.";
                }
            }
        }

        $expected = array_values(array_unique($expected));
        sort($expected, SORT_STRING);
        $taken++;

        expect([$shapes, faultsOf($Shapes)])->toBe([$shapes, $expected]);
    }

    expect($taken)->toBeGreaterThan(300);
});
