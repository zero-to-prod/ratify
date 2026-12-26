<?php

use Acme\Rules\OpenRule;
use Tests\Fixtures\Checker;
use Tests\Fixtures\CheckerRule;
use Tests\Fixtures\Formatter;
use Tests\Fixtures\Layer;
use Tests\Fixtures\MissingLayer;
use Zerotoprod\Ratify\Architecture;
use Zerotoprod\Ratify\Difference;
use Zerotoprod\Ratify\Exemption;

function project(): string
{
    return __DIR__.'/Fixtures/project';
}

/**
 * @param  array<string, mixed>  $shapes
 * @param  list<string>  $planted
 * @param  list<Exemption>  $exemptions
 */
function architecture(array $shapes = [], array $planted = [], array $exemptions = [], Checker $Checker = new Checker(['src'])): Architecture
{
    return new Architecture(project(), Layer::class, 'Acme', 'src', $shapes, $planted, $exemptions, [$Checker, new Formatter(['docs']), new CheckerRule('checker.final'), new CheckerRule('checker.suffix')]);
}

it('refuses what is not there', function (Closure $build, string $message) {
    expect($build)->toThrow(InvalidArgumentException::class, $message);
})->with([
    'a layer without a folder' => [
        fn () => new Architecture(project(), MissingLayer::class, 'Acme', 'src'),
        'MissingLayer::ghosts names Acme\<System>\Ghosts, and there is no such folder.',
    ],
    'planted files' => [fn () => architecture(planted: ['tests/Missing']), 'planted names tests/Missing, which does not exist.'],
    'an exemption for a rule that no tool owns' => [
        fn () => architecture(exemptions: [new Exemption(['checker.finl'], ['src'], 'A test.')]),
        'exemptions names checker.finl, which is a rule of none of the tools: checker, formatter.',
    ],
    'an exemption for a class' => [
        fn () => architecture(exemptions: [new Exemption(['checker.final'], ['Acme\Rules\MissingRule'], 'A test.')]),
        'exemptions names Acme\Rules\MissingRule, which does not exist.',
    ],
    'an exemption for a path' => [
        fn () => architecture(exemptions: [new Exemption(['checker.final'], ['databaze'], 'A test.')]),
        'exemptions names databaze, which does not exist.',
    ],
    'a plugin' => [
        fn () => new Architecture(project(), Layer::class, 'Acme', 'src')->plugin(Checker::class),
        'Checker is not one of the plugins.',
    ],
]);

it('refuses a file that returns something else', function () {
    expect(fn () => Architecture::load(project().'/shapes.php'))->toThrow(InvalidArgumentException::class, 'does not return an Architecture');
});

it('gives a tool the paths that each of its rules is off in', function () {
    $root = project();
    $Architecture = architecture(exemptions: [
        new Exemption(['checker.final'], [Layer::calls, OpenRule::class, 'planted'], 'A test.'),
        new Exemption(['checker.final', 'checker.suffix'], [OpenRule::class], 'Another.'),
    ]);

    expect($Architecture->exempt($Architecture->plugin(Checker::class)))->toBe([
        'checker.final' => ["$root/src/Integrations/Google/Read", "$root/src/Integrations/Mail/Read", "$root/src/Rules/OpenRule.php", "$root/planted"],
        'checker.suffix' => ["$root/src/Rules/OpenRule.php"],
    ]);
});

it('refuses an option of a shape that no tool checks', function (array $shape, string $rule) {
    expect(fn () => architecture(['Acme\Rules' => $shape]))->toThrow(InvalidArgumentException::class, "No tool checks that $rule expects");
})->with([
    'of a folder' => [['suffix' => 'Rule', 'readonly' => true], 'Acme\Rules.readonly'],
    'of one class' => [['classes' => ['OpenRule' => ['kind' => 'class']]], 'Acme\Rules.classes.OpenRule.kind'],
]);

it('has the files that tools write', function () {
    expect(architecture(planted: ['planted'])->files())->toBe(['formatter.json' => '["docs","planted"]']);
});

it('prints a definition with every reference resolved, and paths from the root', function () {
    $Architecture = Architecture::load(project().'/architecture.php');

    expect(json_decode(json_encode($Architecture, JSON_THROW_ON_ERROR), true))->toBe([
        'version' => 1,
        'layers' => [
            'rules' => ['namespace' => 'Acme\Rules', 'path' => 'src/Rules'],
            'calls' => ['namespace' => 'Acme\Integrations\<System>\Read', 'path' => 'src/Integrations/<System>/Read'],
        ],
        'shapes' => [
            'Acme\Actions' => ['final' => true, 'suffix' => 'Action'],
            'Acme\Rules' => ['final' => true, 'suffix' => 'Rule', 'except' => ['final' => [OpenRule::class]]],
            'Acme\Integrations\<System>\Read' => ['suffix' => 'Call', 'mayUse' => ['Acme\Integrations\<System>\<System>Client', 'Acme\Rules']],
        ],
        'planted' => ['planted'],
        'exemptions' => [[
            'rules' => ['checker.final', 'checker.suffix'], 'in' => ['Acme\Integrations\<System>\Read', OpenRule::class], 'because' => 'A trial.', 'mayBeUnused' => false,
        ]],
        'plugins' => ['checker' => ['paths' => ['src'], 'skip' => ['src/Actions'], 'roots' => ['src'], 'rules' => ['checker.final' => [], 'checker.suffix' => ['strict' => true]]], 'formatter' => ['exclude' => ['planted']]],
        'exclusions' => ['checker' => ['skip'], 'formatter' => ['exclude']],
    ]);
});

it('compares what it prints', function () {
    $before = architecture()->jsonSerialize();
    $after = architecture(Checker: new Checker(['src', 'config'], skip: ['src/Rules']))->jsonSerialize();

    expect((string) new Difference($before, architecture()->jsonSerialize()))->toBeEmpty()
        ->and((string) new Difference($before, $after))
        ->toBe("Weaker, or a change that may be:\n- checker > skip > src/Rules is new\n\nStronger, or neutral:\n- checker > paths > config is new\n");
});
