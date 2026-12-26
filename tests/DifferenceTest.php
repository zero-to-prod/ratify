<?php

use Zerotoprod\Ratify\Difference;

/** @return array<string, mixed> */
function plantedExemption(string $rule, string $place, string $because): array
{
    return ['rules' => [$rule], 'in' => [$place], 'because' => $because, 'mayBeUnused' => false];
}

/** @return array<string, array<string, list<string>>> */
function plantedRules(): array
{
    return ['QueryRule' => [], 'RevealRule' => ['allowedIn' => ['Acme\Values']]];
}

/** @return array<string, array<string, mixed>> */
function plantedShapes(): array
{
    return ['Acme\Rules' => ['final' => true, 'mayUse' => ['Acme\Values'], 'optional' => true]];
}

/** @return array<string, array<string, mixed>> */
function plantedPlugins(): array
{
    return ['checker' => ['level' => 9, 'paths' => ['src', 'tests'], 'excludePaths' => ['old'], 'rules' => plantedRules()], 'formatter' => ['exclude' => ['old']]];
}

/**
 * @param  array<string, mixed>  $changed
 * @return array<string, mixed>
 */
function definition(array $changed = []): array
{
    return [
        'version' => 1,
        'layers' => ['rules' => ['namespace' => 'Acme\Rules', 'path' => 'src/Rules']],
        'shapes' => plantedShapes(),
        'planted' => ['tests/Fixtures'],
        'exemptions' => [plantedExemption('RevealRule', 'tests', 'Tests reveal.')],
        'plugins' => plantedPlugins(),
        'exclusions' => ['checker' => ['excludePaths'], 'formatter' => ['exclude']],
        ...$changed,
    ];
}

/**
 * @param  array<string, mixed>  $changed
 * @return array<string, mixed>
 */
function withChecker(array $changed): array
{
    return definition(['plugins' => [...plantedPlugins(), 'checker' => [...plantedPlugins()['checker'], ...$changed]]]);
}

/**
 * @param  array<string, mixed>  $shape
 * @return array<string, mixed>
 */
function withShape(array $shape): array
{
    return definition(['shapes' => ['Acme\Rules' => $shape]]);
}

/** @return array<string, mixed> */
function withExemption(string $rule, string $place, string $because = 'Tests reveal.', bool $mayBeUnused = false): array
{
    return definition(['exemptions' => [['rules' => ['RevealRule', $rule], 'in' => ['tests', $place], 'because' => $because, 'mayBeUnused' => $mayBeUnused]]]);
}

it('says nothing when nothing differs', function () {
    expect((string) new Difference(definition(), definition()))->toBeEmpty()
        // The order of keys and of paths means nothing.
        ->and((string) new Difference(definition(), withChecker(['paths' => ['tests', 'src']])))->toBeEmpty()
        ->and((string) new Difference(definition(), withShape(['mayUse' => ['Acme\Values'], 'optional' => true, 'final' => true])))->toBeEmpty();
});

it('says what is weaker', function (array $after, array $weaker, array $other = []) {
    $Difference = new Difference(definition(), $after);

    expect($Difference->weaker)->toBe($weaker)->and($Difference->other)->toBe($other);
})->with([
    'a shape is gone' => [fn (): array => definition(['shapes' => []]), ['shapes > Acme\Rules is gone']],
    'an option is gone' => [fn (): array => withShape(['mayUse' => ['Acme\Values'], 'optional' => true]), ['shapes > Acme\Rules > final is gone, and was true']],
    'an option differs' => [
        fn (): array => withShape(['final' => true, 'mayUse' => ['Acme\Models'], 'optional' => true]),
        ['shapes > Acme\Rules > mayUse no longer has Acme\Values, and now has Acme\Models'],
    ],
    'an option that limits the others is new' => [
        fn (): array => withShape(['final' => true, 'mayUse' => ['Acme\Values'], 'optional' => true, 'except' => ['Acme\Rules\One']]),
        ['shapes > Acme\Rules > except is new: ["Acme\\\\Rules\\\\One"]'],
    ],
    'a new shape turns an option off' => [
        fn (): array => definition(['shapes' => [...plantedShapes(), 'Acme\Rules\Old' => ['final' => false]]]),
        ['shapes > Acme\Rules\Old > final is new: false'], ['shapes > Acme\Rules\Old is new'],
    ],
    'an exemption is new' => [
        fn (): array => definition(['exemptions' => [plantedExemption('RevealRule', 'tests', 'Tests reveal.'), plantedExemption('QueryRule', 'src', 'A trial.')]]),
        ['exemptions > QueryRule in src is new: A trial.'],
    ],
    'an exemption covers more' => [fn (): array => withExemption('RevealRule', 'src'), ['exemptions > RevealRule in src is new: Tests reveal.']],
    'an exemption has another reason' => [fn (): array => withExemption('RevealRule', 'tests', 'Why not.'), ['exemptions > RevealRule in tests > because was Tests reveal., and is Why not.']],
    'an exemption may be unused' => [fn (): array => withExemption('RevealRule', 'tests', mayBeUnused: true), ['exemptions > RevealRule in tests > mayBeUnused was false, and is true']],
    'more is planted' => [fn (): array => definition(['planted' => ['tests/Fixtures', 'src']]), ['planted > src is new']],
    'a layer is elsewhere' => [
        fn (): array => definition(['layers' => ['rules' => ['namespace' => 'Acme\Old', 'path' => 'src/Rules']]]),
        ['layers > rules > namespace was Acme\Rules, and is Acme\Old'],
    ],
    'a plugin is gone' => [fn (): array => definition(['plugins' => ['formatter' => ['exclude' => ['old']]]]), ['plugins > checker is gone']],
    'a rule is gone' => [fn (): array => withChecker(['rules' => ['QueryRule' => []]]), ['checker > rules > RevealRule is gone']],
    'the settings of a rule differ' => [
        fn (): array => withChecker(['rules' => ['QueryRule' => ['method' => 'run'], 'RevealRule' => ['allowedIn' => ['Acme\Values', 'Acme\Models']]]]),
        ['checker > rules > QueryRule > method is new: run', 'checker > rules > RevealRule > allowedIn now has Acme\Models'],
    ],
    'a setting of a rule is gone' => [
        fn (): array => withChecker(['rules' => ['QueryRule' => [], 'RevealRule' => []]]),
        ['checker > rules > RevealRule > allowedIn is gone, and was ["Acme\\\\Values"]'],
    ],
    'a path is gone' => [fn (): array => withChecker(['paths' => ['src']]), ['checker > paths > tests is gone']],
    'a path is left out' => [fn (): array => withChecker(['excludePaths' => ['old', 'src']]), ['checker > excludePaths > src is new']],
    'another tool leaves out more' => [fn (): array => definition(['plugins' => [...plantedPlugins(), 'formatter' => ['exclude' => ['old', 'src']]]]), ['formatter > exclude > src is new']],
    'a setting differs' => [fn (): array => withChecker(['level' => 8]), ['checker > level was 9, and is 8']],
    'a key that is not known is new' => [fn (): array => definition(['rules' => ['one' => true]]), ['rules is new: {"one":true}']],
]);

it('says every change of a key that it does not know', function (array $before, array $after, array $weaker) {
    $Difference = new Difference(definition($before), definition($after));

    expect($Difference->weaker)->toBe($weaker)->and($Difference->other)->toBeEmpty();
})->with([
    'it is gone' => [['rules' => ['one' => true]], [], ['rules is gone, and was {"one":true}']],
    'it is gone, and was nothing' => [['rules' => null], [], ['rules is gone, and was null']],
    'a value within differs' => [['rules' => ['one' => true]], ['rules' => ['one' => false]], ['rules > one was true, and is false']],
    'a list within differs' => [['rules' => ['one', 'two']], ['rules' => ['one']], ['rules no longer has two']],
    'it is the same' => [['rules' => ['one' => true]], ['rules' => ['one' => true]], []],
]);

it('says what is stronger or neutral', function (array $after, array $other) {
    $Difference = new Difference(definition(), $after);

    expect($Difference->other)->toBe($other)->and($Difference->weaker)->toBeEmpty();
})->with([
    'a shape is new' => [fn (): array => definition(['shapes' => [...plantedShapes(), 'Acme\Values' => ['final' => true]]]), ['shapes > Acme\Values is new']],
    'an option is new' => [fn (): array => withShape(['final' => true, 'mayUse' => ['Acme\Values'], 'optional' => true, 'extends' => false]), ['shapes > Acme\Rules > extends is new: false']],
    'an option that limits the others is gone' => [fn (): array => withShape(['final' => true, 'mayUse' => ['Acme\Values']]), ['shapes > Acme\Rules > optional is gone, and was true']],
    'an exemption is gone' => [fn (): array => definition(['exemptions' => []]), ['exemptions > RevealRule in tests is gone']],
    'less is planted' => [fn (): array => definition(['planted' => []]), ['planted > tests/Fixtures is gone']],
    'a plugin is new' => [fn (): array => definition(['plugins' => [...plantedPlugins(), 'other' => []]]), ['plugins > other is new']],
    'a rule is new' => [
        fn (): array => withChecker(['rules' => [...plantedRules(), 'StoreRule' => []]]), ['checker > rules > StoreRule is new'],
    ],
    'a path is new' => [fn (): array => withChecker(['paths' => ['src', 'tests', 'config']]), ['checker > paths > config is new']],
    'less is left out' => [fn (): array => withChecker(['excludePaths' => []]), ['checker > excludePaths > old is gone']],
]);

it('takes what a tool leaves out from whichever has it', function (array $without) {
    $more = definition(['plugins' => [...plantedPlugins(), 'formatter' => ['exclude' => ['old', 'src']]]]);
    $before = array_diff_key(definition(), in_array('before', $without, true) ? ['exclusions' => true] : []);
    $after = array_diff_key($more, in_array('after', $without, true) ? ['exclusions' => true] : []);

    expect(new Difference($before, $after)->weaker)->toBe(['formatter > exclude > src is new']);
})->with([
    'a file printed before there was a list' => [['before']],
    'a definition that no longer has it' => [['after']],
]);

it('says nothing of the list itself', function () {
    expect((string) new Difference(array_diff_key(definition(), ['exclusions' => true]), definition()))->toBeEmpty();
});

it('puts what is weaker first', function () {
    expect((string) new Difference(definition(), withChecker(['paths' => ['src', 'config']])))
        ->toBe("Weaker, or a change that may be:\n- checker > paths > tests is gone\n\nStronger, or neutral:\n- checker > paths > config is new\n");
});

it('refuses what another version printed', function () {
    new Difference(definition(['version' => 0]), definition());
})->throws(InvalidArgumentException::class, 'cannot be compared');
