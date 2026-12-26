<?php

use Acme\Rules\OpenRule;
use Tests\Fixtures\Checker;
use Tests\Fixtures\CheckerRule;
use Tests\Fixtures\Formatter;
use Tests\Fixtures\Layer;
use Tests\Fixtures\Preset;
use Tests\Fixtures\ShapeChecker;
use Zerotoprod\Ratify\Architecture;
use Zerotoprod\Ratify\Coverage;
use Zerotoprod\Ratify\Difference;
use Zerotoprod\Ratify\Exemption;
use Zerotoprod\Ratify\Expectations\HasSuffix;
use Zerotoprod\Ratify\Expectations\IsFinal;
use Zerotoprod\Ratify\Expectations\IsReadonly;
use Zerotoprod\Ratify\Plugin;
use Zerotoprod\Ratify\Rule;
use Zerotoprod\Ratify\Selectors\In;
use Zerotoprod\Ratify\Selectors\Named;
use Zerotoprod\Ratify\Subject;

function sealed(string $name = 'sealed', string $in = 'Acme\Rules'): Rule
{
    return new Rule($name, new In($in), [new IsFinal, new HasSuffix('Rule')], 'So.');
}

/**
 * @param  list<Rule>  $rules
 * @param  list<Coverage>  $coverage
 * @param  list<Exemption>  $exemptions
 * @param  list<Plugin>  $plugins
 * @param  array<string, mixed>  $shapes
 * @param  list<string>  $planted
 */
function ruled(array $rules = [], array $coverage = [], array $exemptions = [], array $plugins = [new Checker(['src'])], array $shapes = [], array $planted = [], ?string $root = null): Architecture
{
    return new Architecture($root ?? __DIR__.'/Fixtures/project', Layer::class, 'Acme', 'src', $shapes, $planted, $exemptions, $plugins, $rules, $coverage);
}

/** @return array<array-key, mixed> */
function printed(Architecture $Architecture): array
{
    return (array) json_decode((string) json_encode($Architecture), true);
}

/** @return list<string> the rule, expectation and path of each pair */
function pairs(Architecture $Architecture): array
{
    return array_map(fn ($Bound): string => $Bound->Rule->name.' '.basename(str_replace('\\', '/', $Bound->Expectation::class)).' '.basename($Bound->Subject->path), $Architecture->resolution()->bound());
}

it('prints the rules, what is accounted for, and what each file is asked', function () {
    $json = printed(ruled([sealed()], [new Coverage('Acme\Rules')]));

    expect($json)->toHaveKeys(['rules', 'coverage', 'asked'])
        ->and($json['rules'])->toBe(['sealed' => json_decode((string) json_encode(sealed()), true)])
        ->and($json['coverage'])->toBe(['Acme\Rules' => ['below' => true, 'optional' => false, 'classes' => []]])
        ->and($json['asked'])->toHaveKey('src/Rules/OpenRule.php')
        ->toHaveKey('src/Actions/SendAction.php', ['SendAction' => []]);
});

it('prints only what there is', function (array $rules, array $coverage, array $keys) {
    // @phpstan-ignore argument.type, argument.type (a data set has lists)
    expect(array_values(array_intersect(array_keys(printed(ruled($rules, $coverage))), ['rules', 'coverage', 'asked'])))->toBe($keys);
})->with([
    'nothing' => [[], [], []],
    'rules' => [[sealed()], [], ['rules', 'asked']],
    'coverage' => [[], [new Coverage('Acme')], ['coverage', 'asked']],
]);

it('refuses rules that cannot be used', function (Closure $build, string $message) {
    expect($build)->toThrow(InvalidArgumentException::class, $message);
})->with([
    'no adapter checks it' => [fn () => ruled([new Rule('sealed', new In('Acme'), [new IsReadonly], 'So.')]), 'No tool checks that sealed expects Zerotoprod\Ratify\Expectations\IsReadonly.'],
    'no tool reads it' => [fn () => ruled([sealed()], plugins: [new Formatter]), 'is read by none of the tools'],
    'two of one name' => [fn () => ruled([sealed(), sealed(in: 'Acme')]), 'They differ, and must agree.'],
    'the name of a shape rule' => [fn () => ruled([sealed('Acme\Rules.final')], shapes: ['Acme\Rules' => ['final' => true]]), 'Acme\Rules.final is the name of a rule of `shapes`.'],
    'an unknown rule' => [fn () => ruled([sealed()], exemptions: [new Exemption(['rule:seald'], ['src'], 'A test.')]), 'exemptions names rule:seald, which is not a rule'],
    'an unknown expectation' => [fn () => ruled([sealed()], exemptions: [new Exemption(['rule:sealed:IsReadonly'], ['src'], 'A test.')]), 'exemptions names rule:sealed:IsReadonly'],
]);

it('takes a rule from a preset as one that is given, and counts two that are the same once', function () {
    $Preset = new Preset([sealed(), new Coverage('Acme')]);

    expect(printed(ruled(plugins: [new Checker(['src']), $Preset])))->toBe(printed(ruled([sealed()], [new Coverage('Acme')])))
        ->and(ruled([sealed()], plugins: [new Checker(['src']), $Preset])->rules)->toHaveCount(1);
});

it('has the rules of shapes and those that were given, by name', function () {
    $Architecture = ruled([sealed()], shapes: ['Acme\Rules' => ['final' => true]]);

    expect(array_map(fn (Rule $Rule): string => $Rule->name, $Architecture->allRules()))->toBe(['Acme\Rules.final', 'sealed']);
});

it('leaves out what a rule is exempt from', function (array $rules, array $in, array $left) {
    // @phpstan-ignore argument.type, argument.type (a data set has lists)
    $Architecture = ruled([sealed()], exemptions: [new Exemption($rules, $in, 'A test.')]);

    expect(pairs($Architecture))->toBe($left)
        ->and(printed($Architecture)['asked'])->toEqual($Architecture->resolution()->asked());
})->with([
    'by rule, in a class' => [['rule:sealed'], [OpenRule::class], ['sealed IsFinal MinimumRule.php', 'sealed HasSuffix MinimumRule.php']],
    'by expectation, in a folder' => [['rule:sealed:IsFinal'], [Layer::rules], ['sealed HasSuffix MinimumRule.php', 'sealed HasSuffix OpenRule.php']],
    'twice' => [['rule:sealed', 'rule:sealed:IsFinal'], ['src/Rules'], []],
]);

it('gives the exempt paths from the root, and no tool the rules', function () {
    $Architecture = ruled([sealed()], exemptions: [new Exemption(['rule:sealed', 'checker.final'], [OpenRule::class], 'A test.')], plugins: [new Checker(['src']), new CheckerRule('checker.final')]);

    expect($Architecture->exemptedRules())->toBe(['sealed' => ['src/Rules/OpenRule.php']])
        ->and(array_keys($Architecture->exempt($Architecture->plugin(Checker::class))))->toBe(['checker.final']);
});

it('reads no subject that is planted', function () {
    $paths = array_map(fn (Subject $Subject): string => $Subject->path, ruled(planted: ['src/Rules', 'planted'])->Subjects->all());

    expect($paths)->toContain('src/Actions/SendAction.php')->not->toContain('src/Rules/OpenRule.php')
        ->and(ruled()->Subjects->of(OpenRule::class)?->path)->toBe('src/Rules/OpenRule.php');
});

it('reads nothing without rules, and finds no classes without a vendor directory', function () {
    $root = sys_get_temp_dir().'/Ruled'.bin2hex(random_bytes(6));
    mkdir("$root/src/Rules", recursive: true);
    file_put_contents("$root/src/Rules/Broken.php", '<?php class {');
    $layers = 'Ruled'.bin2hex(random_bytes(6));
    file_put_contents("$root/Layers.php", "<?php enum $layers: string { case app = 'Acme'; }");
    require "$root/Layers.php";
    assert(is_subclass_of($layers, BackedEnum::class));

    $Architecture = new Architecture((string) realpath($root), $layers, 'Acme', 'src');

    expect(printed($Architecture))->not->toHaveKey('asked');
    file_put_contents("$root/src/Rules/Broken.php", '<?php namespace Acme\Rules; class Broken extends \Gone {}');
    expect($Architecture->Subjects->all()[0]->unresolved)->toBe(['Gone']);
});

it('works with a tool that checks only shapes', function () {
    $Architecture = ruled(shapes: ['Acme\Rules' => ['final' => true]], plugins: [new ShapeChecker]);

    expect($Architecture->unchecked())->toBeEmpty()->and(printed($Architecture))->not->toHaveKey('rules');
});

it('shows what a change of rules does', function (Closure $before, Closure $after, array $weaker) {
    $Difference = new Difference(printed($before()), printed($after()));

    expect(array_values(array_filter($Difference->weaker, fn (string $line): bool => ! str_starts_with($line, 'shapes'))))->toBe($weaker);
})->with([
    'a rule is gone' => [fn () => ruled([sealed(), sealed('other')]), fn () => ruled([sealed()]), ['rules > other is gone']],
    'a selector is narrowed' => [
        fn () => ruled([sealed()]),
        fn () => ruled([new Rule('sealed', new Named(OpenRule::class), sealed()->expect, 'So.')]),
        [
            'rules > sealed > select was {"in":["Acme\\\\Rules"]}, and is {"named":["Acme\\\\Rules\\\\OpenRule"]}',
            'files > {"expectation":"Zerotoprod\\\\Ratify\\\\Expectations\\\\HasSuffix","suffix":"Rule"} is no longer asked of src/Rules/MinimumRule.php',
            'files > {"expectation":"Zerotoprod\\\\Ratify\\\\Expectations\\\\IsFinal"} is no longer asked of src/Rules/MinimumRule.php',
        ],
    ],
    // Each file is asked the same, so that only the shape is listed.
    'a shape is moved into a rule' => [
        fn () => ruled([sealed('other', 'Acme\Actions')], shapes: ['Acme\Rules' => ['final' => true]]),
        fn () => ruled([sealed('other', 'Acme\Actions'), new Rule('final', new In('Acme\Rules'), [new IsFinal], 'So.')]),
        [],
    ],
]);
