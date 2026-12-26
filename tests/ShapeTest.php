<?php

use Acme\Integrations\Google\GoogleClient;
use Acme\Integrations\Google\Read\ListCall;
use Acme\Rules\OpenRule;
use Tests\Fixtures\Checker;
use Tests\Fixtures\Layer;
use Tests\Fixtures\Preset;
use Tests\Fixtures\Reader;
use Zerotoprod\Ratify\Architecture;
use Zerotoprod\Ratify\Plugin;
use Zerotoprod\Ratify\Shape;

/**
 * @param  array<string, mixed>  $shapes
 * @param  list<Plugin>  $plugins
 */
function shaped(array $shapes, array $plugins): Architecture
{
    return new Architecture(__DIR__.'/Fixtures/project', Layer::class, 'Acme', 'src', $shapes, plugins: [new Checker(['src']), ...$plugins]);
}

it('joins what a plugin brings for a folder with what the definition has', function () {
    $Shapes = shaped(
        ['Acme\Integrations\<System>\Read' => ['suffix' => 'Call', 'except' => ['suffix' => ['Acme\Integrations\<System>\Read\Old']]]],
        [new Preset([new Shape('Acme\Integrations\<Region>\Read', ['mayUse' => ['Acme\Integrations\<Region>\<Region>Client']])])],
    )->Shapes;

    expect($Shapes->written)->toEqual(['Acme\Integrations\<System>\Read' => [
        'suffix' => 'Call', 'except' => ['suffix' => ['Acme\Integrations\<System>\Read\Old']], 'mayUse' => ['Acme\Integrations\<System>\<System>Client'],
    ]])
        ->and(askedOfClass($Shapes, ListCall::class))->toBe([
            'HasSuffix' => ['suffix' => 'Call'], 'MayUse' => ['names' => ['Acme\Integrations\Google\Read', GoogleClient::class]],
        ]);
});

it('takes a folder that only a plugin has a shape for, by its case', function () {
    $Shapes = shaped([], [new Shape(Layer::rules, ['mayUse' => [Layer::rules]])])->Shapes;

    expect(array_keys($Shapes->written))->toBe(['Acme\Rules'])
        ->and(askedOfClass($Shapes, OpenRule::class))->toBe(['MayUse' => ['names' => ['Acme\Rules', 'Acme\Rules']]]);
});

it('is the same for any order', function () {
    $Shapes = [
        new Shape('Acme\Sources\<System>', ['final' => true, 'mayUse' => ['Acme\<System>']]),
        new Shape('Acme\Sources\<Connection>', ['final' => true, 'suffix' => 'Source']),
        new Shape('Acme\Sources\<Region>', ['mayUse' => ['Acme\<Region>']]),
    ];
    $Joined = Shape::combine($Shapes);

    expect($Joined->folder)->toBe('Acme\Sources\<Connection>')
        ->and($Joined->options)->toEqual(['final' => true, 'suffix' => 'Source', 'mayUse' => ['Acme\<Connection>']])
        ->and(Shape::combine(array_reverse($Shapes)))->toEqual($Joined);
});

it('joins what is injected with the order', function () {
    $inject = ['Acme\Input' => OpenRule::class];

    expect(shaped(['Acme\Actions' => ['parameters' => ['order' => [OpenRule::class]]]], [new Shape('Acme\Actions', ['parameters' => ['inject' => $inject]])])->Shapes->written)
        ->toEqual(['Acme\Actions' => ['parameters' => ['inject' => $inject, 'order' => [OpenRule::class]]]]);
});

it('refuses two values for one option, and names who brought each', function (array $first, array $second, string $option) {
    expect(fn () => shaped(['Acme\Rules' => $first], [new Preset([new Shape(Layer::rules, $second)])]))->toThrow(
        InvalidArgumentException::class,
        Shape::class.' Acme\Rules is given by '.Preset::class." and by the definition. They differ on $option, and must agree.",
    );
})->with([
    'a flag' => [['final' => true], ['final' => false], 'final'],
    'a list' => [['mayUse' => ['A']], ['mayUse' => ['A', 'B']], 'mayUse'],
    'nothing, and something' => [['extends' => null], ['extends' => false], 'extends'],
    'a part of parameters' => [['parameters' => ['order' => ['A']]], ['parameters' => ['order' => ['B']]], 'parameters > order'],
]);

it('refuses two of the definition for one folder', function () {
    shaped(['Acme\Sources\<System>' => ['final' => true], 'Acme\Sources\<Connection>' => ['readonly' => true]], []);
})->throws(InvalidArgumentException::class, 'Two of `shapes` stand for the same folders. Write them as one.');

it('refuses a plugin that loosens', function (string $option, mixed $value) {
    expect(fn () => new Shape('Acme\Rules', ['final' => true, $option => $value]))
        ->toThrow(InvalidArgumentException::class, "The shape of Acme\Rules has $option, which only `shapes` of the definition may have.");
})->with([['except', [OpenRule::class]], ['fix', false], ['coversBelow', false], ['withoutClass', ['_register.php']]]);

it('lets a folder be missing only when all that have a shape for it do', function () {
    $optional = new Shape('Acme\Jobs', ['final' => true, 'optional' => true]);

    $isOptional = fn (Architecture $Architecture): bool => $Architecture->Shapes->coverage()[0]->optional;
    $joined = shaped(['Acme\Jobs' => ['suffix' => 'Job']], [$optional]);

    expect($isOptional(shaped([], [$optional])))->toBeTrue()
        ->and($isOptional(shaped([], [$optional, new Shape('Acme\Jobs', ['suffix' => 'Job', 'optional' => true])])))->toBeTrue()
        ->and($isOptional($joined))->toBeFalse()
        ->and(array_column($joined->allRules(), 'name'))->toBe(['Acme\Jobs.final', 'Acme\Jobs.suffix']);
});

it('refuses a shape that no tool reads, and one that is not an array', function () {
    expect(fn () => new Architecture(__DIR__.'/Fixtures/project', Layer::class, 'Acme', 'src', ['Acme\Rules' => ['final' => true]], plugins: [new Reader]))
        ->toThrow(InvalidArgumentException::class, 'given by the definition, is read by none of the tools: reader.')
        ->and(fn () => shaped(['Acme\Rules' => true], []))->toThrow(InvalidArgumentException::class, 'The shape of Acme\Rules is not an array.');
});
