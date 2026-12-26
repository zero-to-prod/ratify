<?php

use Zerotoprod\Ratify\Difference;
use Zerotoprod\Ratify\Expectations\IsFinal;
use Zerotoprod\Ratify\Expectations\IsReadonly;
use Zerotoprod\Ratify\Kind;
use Zerotoprod\Ratify\Resolution;
use Zerotoprod\Ratify\Rule;
use Zerotoprod\Ratify\Selectors\AllOf;
use Zerotoprod\Ratify\Selectors\HasAttribute;
use Zerotoprod\Ratify\Selectors\In;
use Zerotoprod\Ratify\Selectors\Not;
use Zerotoprod\Ratify\Subject;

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
    'a key that is not known is new' => [fn (): array => definition(['later' => ['one' => true]]), ['later is new: {"one":true}']],
]);

it('says every change of a key that it does not know', function (array $before, array $after, array $weaker) {
    $Difference = new Difference(definition($before), definition($after));

    expect($Difference->weaker)->toBe($weaker)->and($Difference->other)->toBeEmpty();
})->with([
    'it is gone' => [['later' => ['one' => true]], [], ['later is gone, and was {"one":true}']],
    'it is gone, and was nothing' => [['later' => null], [], ['later is gone, and was null']],
    'a value within differs' => [['later' => ['one' => true]], ['later' => ['one' => false]], ['later > one was true, and is false']],
    'a list within differs' => [['later' => ['one', 'two']], ['later' => ['one']], ['later no longer has two']],
    'it is the same' => [['later' => ['one' => true]], ['later' => ['one' => true]], []],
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

/**
 * @param  array<string, mixed>  $changed
 * @return array<string, mixed>
 */
function writtenRule(array $changed = []): array
{
    return ['select' => ['in' => ['Acme']], 'expect' => [['expectation' => 'IsFinal']], 'because' => 'It is so.', 'fix' => true, 'optional' => false, 'tip' => null, ...$changed];
}

it('compares rules as they are written', function (array $before, array $after, array $weaker, array $other = []) {
    $Difference = new Difference(definition(['rules' => $before]), definition(['rules' => $after]));

    expect($Difference->weaker)->toBe($weaker)->and($Difference->other)->toBe($other);
})->with([
    'the same' => [['a' => writtenRule()], ['a' => writtenRule()], []],
    'gone' => [['a' => writtenRule()], [], ['rules > a is gone']],
    'new' => [[], ['a' => writtenRule()], [], ['rules > a is new']],
    'another selector' => [['a' => writtenRule()], ['a' => writtenRule(['select' => ['in' => ['Acme\One']]])], ['rules > a > select was {"in":["Acme"]}, and is {"in":["Acme\\\\One"]}']],
    'another expectation' => [
        ['a' => writtenRule()], ['a' => writtenRule(['expect' => [['expectation' => 'IsReadonly']]])],
        ['rules > a > expect no longer has {"expectation":"IsFinal"}'], ['rules > a > expect now has {"expectation":"IsReadonly"}'],
    ],
    'no fixing' => [['a' => writtenRule()], ['a' => writtenRule(['fix' => false])], ['rules > a > fix was true, and is false']],
    'fixing' => [['a' => writtenRule(['fix' => false])], ['a' => writtenRule()], [], ['rules > a > fix was false, and is true']],
    'optional' => [['a' => writtenRule()], ['a' => writtenRule(['optional' => true])], ['rules > a > optional was false, and is true']],
    'required' => [['a' => writtenRule(['optional' => true])], ['a' => writtenRule()], [], ['rules > a > optional was true, and is false']],
    'another reason and tip' => [
        ['a' => writtenRule()], ['a' => writtenRule(['because' => 'So.', 'tip' => 'Do.'])],
        [], ['rules > a > because was It is so., and is So.', 'rules > a > tip was null, and is Do.'],
    ],
    'a key that is not known' => [['a' => writtenRule()], ['a' => writtenRule(['only' => 1])], ['rules > a > only was null, and is 1']],
]);

it('compares what is accounted for', function (array $before, array $after, array $weaker, array $other = []) {
    $of = fn (array $folders): array => definition(['coverage' => array_map(fn (array $changed): array => ['below' => true, 'optional' => false, 'classes' => [], ...$changed], $folders)]);
    $Difference = new Difference($of($before), $of($after));

    expect($Difference->weaker)->toBe($weaker)->and($Difference->other)->toBe($other);
})->with([
    'a folder gone' => [['Acme' => []], [], ['coverage > Acme is gone']],
    'a folder new' => [[], ['Acme' => []], [], ['coverage > Acme is new']],
    'a class gone and one new' => [['Acme' => ['classes' => ['One']]], ['Acme' => ['classes' => ['Two']]], ['coverage > Acme > classes no longer has One'], ['coverage > Acme > classes now has Two']],
    'below off' => [['Acme' => []], ['Acme' => ['below' => false]], ['coverage > Acme > below was true, and is false']],
    'below on' => [['Acme' => ['below' => false]], ['Acme' => []], [], ['coverage > Acme > below was false, and is true']],
    'optional on' => [['Acme' => []], ['Acme' => ['optional' => true]], ['coverage > Acme > optional was false, and is true']],
    'optional off' => [['Acme' => ['optional' => true]], ['Acme' => []], [], ['coverage > Acme > optional was true, and is false']],
]);

it('compares what each file is asked', function (array $before, array $after, array $weaker, array $other = [], array $renames = []) {
    $Difference = new Difference(definition(['asked' => $before]), definition(['asked' => $after]), $renames);

    expect($Difference->weaker)->toBe($weaker)->and($Difference->other)->toBe($other);
})->with([
    'less of two files, and more' => [
        ['b.php' => ['B' => ['final']], 'a.php' => ['A' => ['final']]], ['a.php' => ['A' => ['readonly']], 'b.php' => ['B' => ['readonly']]],
        ['files > final is no longer asked of a.php, b.php'], ['files > readonly is now asked of a.php, b.php'],
    ],
    'one on each side, under another name' => [['a.php' => ['A' => ['final']]], ['a.php' => ['B' => []]], ['files > final is no longer asked of a.php']],
    'several, by name' => [['a.php' => ['A' => ['final'], 'B' => ['final']]], ['a.php' => ['A' => [], 'C' => []]], ['files > final is no longer asked of a.php']],
    'moved' => [['a.php' => ['A' => ['final']]], ['b.php' => ['A' => []]], ['files > final is no longer asked of b.php'], [], ['a.php' => 'b.php']],
    'moved, and nothing says so' => [['a.php' => ['A' => ['final']]], ['b.php' => ['A' => []]], []],
]);

it('says when files were not compared', function (array $before, array $after) {
    expect(new Difference(definition($before), definition($after))->other)->toBe(['files were not compared, as only one of the two says what each is asked']);
})->with([
    'before' => [['asked' => []], []],
    'after' => [[], ['asked' => []]],
]);

/**
 * @param  list<Rule>  $rules
 * @param  list<Subject>  $subjects
 * @return array<string, mixed>
 */
function resolved(array $rules, array $subjects): array
{
    $definition = definition([
        'rules' => array_combine(array_map(fn (Rule $Rule): string => $Rule->name, $rules), $rules),
        'asked' => new Resolution($rules, $subjects)->asked(),
    ]);

    /** @var array<string, mixed> */
    return json_decode((string) json_encode($definition), true);
}

it('says what a change of rules does to the files', function (Closure $change, array $weaker, array $renames = []) {
    $rules = [
        new Rule('final', new AllOf(new In('Acme'), new Not(new In('Acme\Old'))), [new IsFinal], 'So.'),
        new Rule('signed', new HasAttribute('Signed'), [new IsReadonly], 'So.'),
    ];
    $subjects = [
        'one' => new Subject('One.php', 'Acme\One', Kind::Class_, attributes: ['Signed']),
        'two' => new Subject('Two.php', 'Acme\Two', Kind::Class_),
        'old' => new Subject('Old/Three.php', 'Acme\Old\Three', Kind::Class_),
    ];
    [$after, $now] = $change($rules, $subjects);
    $Difference = new Difference(resolved($rules, array_values($subjects)), resolved($after, array_values($now)), $renames);

    expect(array_values(array_filter($Difference->weaker, fn (string $line): bool => str_starts_with($line, 'files'))))->toBe($weaker);
})->with([
    'a file is added' => [fn (array $rules, array $subjects): array => [$rules, [...$subjects, new Subject('Four.php', 'Acme\Four', Kind::Class_)]], []],
    'a file is deleted' => [fn (array $rules, array $subjects): array => [$rules, array_diff_key($subjects, ['two' => true])], []],
    'a file is moved' => [
        fn (array $rules, array $subjects): array => [$rules, [...$subjects, 'two' => new Subject('Old/Two.php', 'Acme\Old\Two', Kind::Class_)]],
        ['files > {"expectation":"Zerotoprod\\\\Ratify\\\\Expectations\\\\IsFinal"} is no longer asked of Old/Two.php'], ['Two.php' => 'Old/Two.php'],
    ],
    'a file is moved, and nothing says so' => [fn (array $rules, array $subjects): array => [$rules, [...$subjects, 'two' => new Subject('Old/Two.php', 'Acme\Old\Two', Kind::Class_)]], []],
    'an attribute is removed' => [
        fn (array $rules, array $subjects): array => [$rules, [...$subjects, 'one' => new Subject('One.php', 'Acme\One', Kind::Class_)]],
        ['files > {"expectation":"Zerotoprod\\\\Ratify\\\\Expectations\\\\IsReadonly"} is no longer asked of One.php'],
    ],
    'what is left out is widened' => [
        fn (array $rules, array $subjects): array => [[new Rule('final', new AllOf(new In('Acme'), new Not(new In('Acme\Old', 'Acme'))), [new IsFinal], 'So.'), $rules[1]], $subjects],
        ['files > {"expectation":"Zerotoprod\\\\Ratify\\\\Expectations\\\\IsFinal"} is no longer asked of One.php, Two.php'],
    ],
    'a selector is narrowed' => [
        fn (array $rules, array $subjects): array => [[$rules[0], new Rule('signed', new AllOf(new HasAttribute('Signed'), new In('Other')), [new IsReadonly], 'So.')], $subjects],
        ['files > {"expectation":"Zerotoprod\\\\Ratify\\\\Expectations\\\\IsReadonly"} is no longer asked of One.php'],
    ],
    'a rule is renamed' => [fn (array $rules, array $subjects): array => [[new Rule('sealed', $rules[0]->select, $rules[0]->expect, 'So.'), $rules[1]], $subjects], []],
]);
