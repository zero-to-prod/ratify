<?php

use Acme\Rules\OpenRule;
use Tests\Fixtures\Bundle;
use Tests\Fixtures\CheckerRule;
use Tests\Fixtures\StyleChecker;
use Zerotoprod\Ratify\ClassesIn;
use Zerotoprod\Ratify\EveryClass;
use Zerotoprod\Ratify\Exempt;
use Zerotoprod\Ratify\Expectation;
use Zerotoprod\Ratify\Expectations\BeFinal;
use Zerotoprod\Ratify\Expectations\HaveSuffix;
use Zerotoprod\Ratify\Expectations\NotHaveSuffix;
use Zerotoprod\Ratify\ExternalTool;
use Zerotoprod\Ratify\Omit;
use Zerotoprod\Ratify\Replace;
use Zerotoprod\Ratify\Selectors\In;
use Zerotoprod\Ratify\Selectors\Not;

/** @return array<string, mixed> */
function schemaOf(): array
{
    /** @var array<string, mixed> */
    return json_decode((string) file_get_contents(dirname(__DIR__).'/schema/definition.json'), true, flags: JSON_THROW_ON_ERROR);
}

it('says of each class what it is asked, by which rule, why, and by which tools', function () {
    $printed = json_decode((string) json_encode(example()), true);
    assert(is_array($printed) && is_array($printed['checks']));

    expect($printed['checks']['src/Rules/OpenRule.php'])->toBe([OpenRule::class => [
        ['rule' => 'Acme\Rules.beReadonly', 'must' => ['beReadonly' => true], 'because' => 'A rule is a value.', 'message' => 'Acme\Rules\OpenRule must be readonly, because: A rule is a value. [Acme\Rules.beReadonly]', 'line' => 5, 'mayAutoFix' => true, 'tools' => ['checker']],
        ['rule' => 'Acme\Rules.haveSuffix', 'must' => ['haveSuffix' => 'Rule'], 'because' => 'A rule is a value.', 'message' => 'Acme\Rules\OpenRule must have suffix Rule, because: A rule is a value. [Acme\Rules.haveSuffix]', 'line' => 5, 'mayAutoFix' => true, 'tools' => ['checker']],
    ]])
        ->and($printed['checks'])->not->toHaveKey('tests/Fixtures/BrokenRule.php')
        ->and($printed['problems'])->toBe([])
        ->and($printed['version'])->toBe(4);
});

it('has what its schema says, and no more', function () {
    /** @var array{required: list<string>, properties: array<string, mixed>} $schema */
    $schema = schemaOf();

    expect(array_keys(example()->printed()))->toBe($schema['required'])->toBe(array_keys($schema['properties']));
});

it('has every expectation of the package in its schema', function () {
    /** @var array{'$defs': array{expectation: array{properties: array<string, mixed>}}} $schema */
    $schema = schemaOf();
    $names = [];

    foreach (glob(dirname(__DIR__).'/src/Expectations/*.php') ?: [] as $file) {
        $class = 'Zerotoprod\Ratify\Expectations\\'.basename($file, '.php');
        is_subclass_of($class, Expectation::class) && $names[] = $class::name();
    }

    $known = array_keys($schema['$defs']['expectation']['properties']);
    sort($names);
    sort($known);

    expect($known)->toBe($names);
});

it('tells the classes of a file apart', function () {
    $root = folderWith([
        'src/A.php' => "<?php\n\nnamespace Acme\\Rules { class A {} }\n\nnamespace Acme\\Rules\\Sub { class A {} }\n\nnamespace {\n    return new class {};\n}\n",
        'src/B.php' => "<?php\n\nnamespace Acme;\n\nif (true) {\n    class B {}\n} else {\n    class B {}\n}\n",
        'src/helpers.php' => "<?php\n",
    ]);
    /** @var array<string, array<string, list<mixed>>> $asked */
    $asked = json_decode((string) json_encode(anything([new ClassesIn('Acme', must: new BeFinal), new EveryClass(new Not(new In('Other')), must: new NotHaveSuffix('X'), because: 'So.', name: 'a')], $root)->printed()['checks']), true);

    expect(array_map(array_keys(...), $asked))->toBe(['src/A.php' => ['Acme\Rules\A', 'Acme\Rules\Sub\A', '@8'], 'src/B.php' => ['Acme\B', 'Acme\B@8'], 'src/helpers.php' => ['']])
        ->and($asked['src/A.php']['@8'])->toBe([['rule' => 'a', 'must' => ['notHaveSuffix' => ['X']], 'because' => 'So.', 'message' => 'An anonymous class in src/A.php must not have suffix X, because: So. [a]', 'line' => 8, 'mayAutoFix' => true, 'tools' => ['anything']]])
        ->and($asked['src/helpers.php'][''])->toBeEmpty();
});

it('prints an empty map as one, and the same for any order', function () {
    $define = [new ClassesIn('Acme\Rules', must: new HaveSuffix('Rule')), new Bundle([new ClassesIn('Acme\Rules', must: new HaveSuffix('Rule'), because: 'So.')]), new EveryClass(new In('Acme'), must: new BeFinal, because: 'So.', name: 'b'), new EveryClass(new In('Acme'), must: new BeFinal, because: 'So.', name: 'a')];

    expect((string) json_encode(anything([])->printed(withChecks: false)))->toContain('"classesIn":{}', '"everyClass":{}', '"codeLivesIn":{}', '"checks":null,"undecided":null,"disabledRules":null,"problems":null')
        ->and((string) json_encode(anything([])))->toContain('"undecided":{}', '"problems":[]')
        ->and(json_encode(anything($define)))->toBe(json_encode(anything(array_reverse($define))));
});

it('prints a ClassesIn for several folders as one for each', function () {
    $multi = anything([new ClassesIn(['Acme\Actions', 'Acme\Rules'], must: new BeFinal)]);
    $separate = anything([new ClassesIn('Acme\Actions', must: new BeFinal), new ClassesIn('Acme\Rules', must: new BeFinal)]);

    expect(json_encode($multi))->toBe(json_encode($separate))
        ->and($multi->fingerprint())->toBe($separate->fingerprint());
});

it('has one fingerprint for any order', function () {
    $define = [
        new Bundle([new ClassesIn('Acme\A', must: new BeFinal), new EveryClass(new In('Acme'), must: [new BeFinal, new HaveSuffix('A')], because: 'So.', name: 'a'), new CheckerRule('one'), new CheckerRule('two')]),
        new Omit(CheckerRule::class, 'one', 'So.'), new Omit(CheckerRule::class, 'two', 'So.'),
        new Replace(new ClassesIn('Acme\A', needNot: BeFinal::class, because: 'So.'), 'So.'),
        new ClassesIn('Acme', must: [new BeFinal, new HaveSuffix('A')]),
        new Exempt('Acme\B', from: BeFinal::class, because: 'So.'), new Exempt('Acme\B', from: HaveSuffix::class, because: 'So.'),
        new ExternalTool('x', [BeFinal::class, HaveSuffix::class], ['src']),
    ];
    $other = [
        new ExternalTool('x', [HaveSuffix::class, BeFinal::class], ['src']),
        ...array_reverse(array_slice($define, 1, -1)),
        new Bundle([new CheckerRule('two'), new CheckerRule('one'), new EveryClass(new In('Acme'), must: [new HaveSuffix('A'), new BeFinal], because: 'So.', name: 'a'), new ClassesIn('Acme\A', must: new BeFinal)]),
    ];

    expect(anything($define)->fingerprint())->toBe(anything($other)->fingerprint());
});

it('says where the rules of a tool are off, and has no path of this machine', function () {
    $Ratify = definition([new StyleChecker(['src']), new CheckerRule('checker.strict', ['file' => project().'/a.php', 'root' => project()]), new Exempt(OpenRule::class, from: 'checker.strict', because: 'So.')]);
    $printed = json_decode((string) json_encode($Ratify), true);
    assert(is_array($printed) && is_array($printed['contributions']));

    expect($printed['disabledRules'])->toBe(['checker' => [['rule' => 'checker.strict', 'path' => 'src/Rules/OpenRule.php', 'class' => OpenRule::class, 'because' => 'So.', 'mayChangeNothing' => false]]])
        ->and($printed['contributions'][CheckerRule::class])->toBe(['checker.strict' => ['value' => ['options' => ['file' => 'a.php', 'root' => '.']], 'from' => ['definition']]]);
});
