<?php

use Acme\Actions\SendAction;
use Acme\Integrations\Google\GoogleClient;
use Acme\Integrations\Google\Read\ListCall;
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

it('fills in what a name stands for', function () {
    $Shapes = shapes(['Acme\Integrations\<System>\Read' => ['mayUse' => ['Acme\Integrations\<System>\<System>Client']]]);

    expect(askedOfClass($Shapes, ListCall::class))->toBe(['MayUse' => ['names' => ['Acme\Integrations\Google\Read', GoogleClient::class]]]);
});

it('takes a case as its value', function () {
    $Shapes = shapes([Layer::calls->value => ['mayUse' => [Layer::calls, Layer::rules, 'Acme\Actions\Can*'], 'except' => ['final' => Layer::rules]]]);

    expect(askedOfClass($Shapes, ListCall::class))->toBe([
        'MayUse' => ['names' => ['Acme\Integrations\Google\Read', 'Acme\Integrations\Google\Read', 'Acme\Rules', 'Acme\Actions\Can*']],
    ]);
});

it('takes each option from the most specific pattern', function () {
    $Shapes = shapes([
        'Acme\Integrations\Google' => ['final' => false],
        'Acme\Integrations\<System>' => ['final' => true, 'readonly' => true],
    ]);

    expect(askedOfClass($Shapes, GoogleClient::class))->toBe(['IsReadonly' => []]);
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
    expect(askedOfClass(shapes($shapes), ListCall::class))->toBe(askedOfClass(shapes(array_reverse($shapes)), ListCall::class))
        ->toBe(['IsFinal' => [], 'IsReadonly' => []]);
})->with([
    'they agree' => [['Acme\Integrations\<System>\Read' => ['final' => true], 'Acme\<Kind>\Google\Read' => ['final' => true, 'readonly' => true]]],
    'one that is more specific settles it' => [[
        'Acme\Integrations\<System>\Read' => ['final' => true], 'Acme\<Kind>\Google\Read' => ['final' => false, 'readonly' => true],
        'Acme\Integrations\Google\Read' => ['final' => true],
    ]],
]);

it('leaves to the folder above what a deeper one exempts', function () {
    $Shapes = shapes([
        'Acme' => ['final' => true, 'suffix' => 'Thing'],
        'Acme\Rules' => ['final' => true, 'except' => [OpenRule::class]],
        'Acme\Actions' => ['classes' => ['SendAction' => ['readonly' => true]]],
    ]);
    $held = ['HasSuffix' => ['suffix' => 'Thing'], 'IsFinal' => []];

    expect(askedOfClass($Shapes, OpenRule::class))->toBe($held)
        ->and(askedOfClass($Shapes, MinimumRule::class))->toBe($held)
        ->and(askedOfClass($Shapes, SendAction::class))->toBe([...$held, 'IsReadonly' => []]);
});
