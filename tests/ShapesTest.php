<?php

use Acme\Actions\SendAction;
use Acme\Integrations\Google\GoogleClient;
use Acme\Rules\MinimumRule;
use Acme\Rules\OpenRule;
use Tests\Fixtures\Layer;
use Zerotoprod\Ratify\Shapes;

/** @param  array<array-key, mixed>  $shapes */
function shapes(array $shapes): Shapes
{
    return new Shapes(__DIR__.'/Fixtures/project', 'Acme', 'src', $shapes);
}

it('refuses what it cannot use', function (array $shapes, string $message) {
    expect(fn () => shapes($shapes))->toThrow(InvalidArgumentException::class, $message);
})->with([
    'a namespace outside its own' => [['Tests\Actions' => []], 'Tests\Actions is not in Acme'],
    'a shape that is not an array' => [['Acme\Actions' => true], 'The shape of Acme\Actions is not an array'],
    'a misspelled option' => [['Acme\Actions' => ['finl' => true]], 'Acme\Actions has unknown options: finl'],
    'a misspelled option of one class' => [['Acme\Traits' => ['classes' => ['IsRequest' => ['finl' => true]]]], 'Acme\Traits\IsRequest has unknown options: finl'],
    'a flag' => [['Acme\Actions' => ['final' => 'yes']], 'wrong kind of value for final'],
    'a name' => [['Acme\Actions' => ['suffix' => ['Action']]], 'wrong kind of value for suffix'],
    'a parent' => [['Acme\Actions' => ['extends' => true]], 'wrong kind of value for extends'],
    'a kind' => [['Acme\Actions' => ['kind' => 'classes']], 'wrong kind of value for kind'],
    'what onlyHere cannot keep' => [['Acme\Actions' => ['onlyHere' => ['final']]], 'wrong kind of value for onlyHere'],
    'a list' => [['Acme\Actions' => ['traits' => 'Acme\Traits\DataModel']], 'wrong kind of value for traits'],
    'classes that are not an array' => [['Acme\Actions' => ['classes' => 'One']], 'wrong kind of value for classes'],
    'an unknown option for parameters' => [['Acme\Actions' => ['parameters' => ['sort' => []]]], 'wrong kind of value for parameters'],
    'an exception to an unknown option' => [['Acme\Actions' => ['except' => ['finl' => ['Acme\Actions\One']]]], 'wrong kind of value for except'],
    'a star in a key' => [['Acme\Integrations\*' => []], 'Acme\Integrations\* has a * or $1. Write <Name>'],
    'a number in a key' => [['Acme\Integrations\$1' => []], 'Acme\Integrations\$1 has a * or $1. Write <Name>'],
    'a number in an option' => [['Acme\Integrations\<System>' => ['mayUse' => ['Acme\Sources\$1']]], 'has Acme\Sources\$1. Write the <Name>'],
    'a name that the key does not have' => [['Acme\Integrations\<System>' => ['mayUse' => ['Acme\Sources\<Sytsem>']]], 'has no <Sytsem>'],
    'a name twice in a key' => [['Acme\<System>\<System>' => []], 'has <System> twice'],
    'two keys for the same folders' => [['Acme\Sources\<System>' => [], 'Acme\Sources\<Connection>' => []], 'the same folders as another shape'],
]);

it('refuses a file that returns something else', function (string $code, string $message) {
    $file = (string) tempnam(sys_get_temp_dir(), 'architecture');
    file_put_contents($file, "<?php return $code;");

    try {
        expect(fn () => Shapes::load($file))->toThrow(InvalidArgumentException::class, $message);
    } finally {
        unlink($file);
    }
})->with([
    'no array' => ['1', 'does not return an Architecture or an array'],
    'a misspelled key' => ["['shape' => []]", 'unknown keys: shape'],
    'the wrong kind of value' => ["['namespace' => 'Acme', 'path' => 1]", 'needs a string'],
    'no namespace' => ["['path' => 'src']", 'needs a string'],
    'no path' => ["['namespace' => 'Acme']", 'needs a string'],
]);

it('fills in what a name stands for', function () {
    $shapes = shapes(['Acme\Integrations\<System>\Read' => ['mayUse' => ['Acme\Integrations\<System>\<System>Client']]])->all;

    expect($shapes)->toHaveKey('Acme\Integrations\Google\Read')
        ->and($shapes['Acme\Integrations\Google\Read']['mayUse'] ?? null)->toBe([GoogleClient::class]);
});

it('takes a case as its value', function () {
    $shapes = shapes([Layer::calls->value => ['mayUse' => [Layer::calls, Layer::rules, 'Acme\Actions\Can*'], 'except' => ['final' => Layer::rules]]])->all;

    expect($shapes['Acme\Integrations\Google\Read'] ?? null)->toBe([
        'mayUse' => ['Acme\Integrations\Google\Read', 'Acme\Rules', 'Acme\Actions\Can*'],
        'except' => [],
    ]);
});

it('takes each option from the most specific pattern', function () {
    $shapes = shapes([
        'Acme\Integrations\Google' => ['final' => false],
        'Acme\Integrations\<System>' => ['final' => true, 'readonly' => true],
    ])->all;

    expect($shapes['Acme\Integrations\Google'])->toMatchArray(['final' => false, 'readonly' => true]);
});

it('refuses two that only their order settles', function (array $first, array $second, string $option) {
    // `Google\Read` is what both stand for.
    $shapes = ['Acme\Integrations\<System>\Read' => $first, 'Acme\<Kind>\Google\Read' => $second];
    $message = "as specific, and differ for Acme\Integrations\Google\Read on $option or its `except`.";

    expect(fn () => shapes($shapes))->toThrow(InvalidArgumentException::class, "Acme\Integrations\<System>\Read and Acme\<Kind>\Google\Read are $message")
        ->and(fn () => shapes(array_reverse($shapes)))->toThrow(InvalidArgumentException::class, $message);
})->with([
    'another value' => [['final' => true, 'suffix' => 'Call'], ['final' => false], 'final'],
    'other exceptions' => [['final' => true], ['final' => true, 'except' => ['final' => [OpenRule::class]]], 'final'],
]);

it('takes two that are as specific when nothing is left to their order', function (array $shapes) {
    expect(shapes($shapes)->all['Acme\Integrations\Google\Read'])->toEqual(shapes(array_reverse($shapes))->all['Acme\Integrations\Google\Read'])
        ->toMatchArray(['final' => true, 'readonly' => true]);
})->with([
    'they agree' => [['Acme\Integrations\<System>\Read' => ['final' => true], 'Acme\<Kind>\Google\Read' => ['final' => true, 'readonly' => true]]],
    'one that is more specific settles it' => [[
        'Acme\Integrations\<System>\Read' => ['final' => true], 'Acme\<Kind>\Google\Read' => ['final' => false, 'readonly' => true],
        'Acme\Integrations\Google\Read' => ['final' => true],
    ]],
]);

it('reads the shapes of a definition, or of an array', function () {
    $file = __DIR__.'/Fixtures/project/shapes.php';

    expect(Shapes::load(__DIR__.'/Fixtures/project/architecture.php')->shapes)->toHaveKey('Acme\Integrations\*\Read')
        ->and(Shapes::load($file)->all)->toHaveKey('Acme\Rules')
        ->and(Shapes::load($file)->root)->toBe(dirname($file));
});

it('says which folder holds a class to an option', function () {
    $Shapes = shapes([
        'Acme' => ['final' => true, 'suffix' => 'Thing'],
        'Acme\Rules' => ['final' => true, 'except' => [OpenRule::class]],
        'Acme\Actions' => ['classes' => ['SendAction' => ['readonly' => true]]],
    ]);

    expect($Shapes->held('Acme\Rules', 'final'))->toBe([MinimumRule::class])
        ->and($Shapes->held('Acme', 'final'))->toContain(OpenRule::class, SendAction::class)->not->toContain(MinimumRule::class)
        ->and($Shapes->held('Acme\Rules', 'suffix'))->toBeEmpty()
        ->and(shapes(['Acme\Rules' => []])->held('Acme\Rules', 'final'))->toBeEmpty()
        ->and($Shapes->nearest(OpenRule::class))->toBe('Acme\Rules')
        ->and($Shapes->nearest(GoogleClient::class))->toBe('Acme')
        ->and($Shapes->shapeOf('Acme\Actions', 'SendAction'))->toBe(['readonly' => true]);
});
