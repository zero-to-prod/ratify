<?php

use Acme\Rules\OpenRule;
use Tests\Fixtures\Bundle;
use Tests\Fixtures\Checker;
use Tests\Fixtures\CheckerRule;
use Zerotoprod\Ratify\Exemption;
use Zerotoprod\Ratify\Expectation;
use Zerotoprod\Ratify\Expectations\HasSuffix;
use Zerotoprod\Ratify\Expectations\IsFinal;
use Zerotoprod\Ratify\Expectations\LacksSuffix;
use Zerotoprod\Ratify\ExternalTool;
use Zerotoprod\Ratify\Omit;
use Zerotoprod\Ratify\Replace;
use Zerotoprod\Ratify\Rule;
use Zerotoprod\Ratify\Selectors\In;
use Zerotoprod\Ratify\Selectors\Not;
use Zerotoprod\Ratify\Shape;
use Zerotoprod\Ratify\Without;

/** @return array<string, mixed> */
function schemaOf(): array
{
    /** @var array<string, mixed> */
    return json_decode((string) file_get_contents(dirname(__DIR__).'/schema/definition.json'), true, flags: JSON_THROW_ON_ERROR);
}

it('says of each class what it is asked, by which rule, why, and by which tools', function () {
    $printed = json_decode((string) json_encode(example()), true);
    assert(is_array($printed) && is_array($printed['asked']));

    expect($printed['asked']['src/Rules/OpenRule.php'])->toBe([OpenRule::class => [
        ['rule' => 'Acme\Rules.hasSuffix', 'expect' => ['hasSuffix' => 'Rule'], 'because' => 'A rule is a value.', 'message' => 'Acme\Rules.hasSuffix: A rule is a value.', 'line' => 5, 'fix' => true, 'tools' => ['checker']],
        ['rule' => 'Acme\Rules.isReadonly', 'expect' => ['isReadonly' => true], 'because' => 'A rule is a value.', 'message' => 'Acme\Rules.isReadonly: A rule is a value.', 'line' => 5, 'fix' => true, 'tools' => ['checker']],
    ]])
        ->and($printed['asked'])->not->toHaveKey('tests/Fixtures/BrokenRule.php')
        ->and($printed['problems'])->toBe([])
        ->and($printed['version'])->toBe(3);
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
    $asked = json_decode((string) json_encode(anything([new Shape('Acme', new IsFinal), new Rule('a', new Not(new In('Other')), new LacksSuffix('X'), 'So.')], $root)->printed()['asked']), true);

    expect(array_map(array_keys(...), $asked))->toBe(['src/A.php' => ['Acme\Rules\A', 'Acme\Rules\Sub\A', '@8'], 'src/B.php' => ['Acme\B', 'Acme\B@8'], 'src/helpers.php' => ['']])
        ->and($asked['src/A.php']['@8'])->toBe([['rule' => 'a', 'expect' => ['lacksSuffix' => ['X']], 'because' => 'So.', 'message' => 'a: So.', 'line' => 8, 'fix' => true, 'tools' => ['anything']]])
        ->and($asked['src/helpers.php'][''])->toBeEmpty();
});

it('prints an empty map as one, and the same for any order', function () {
    $define = [new Shape('Acme\Rules', new HasSuffix('Rule')), new Bundle([new Shape('Acme\Rules', new HasSuffix('Rule'), because: 'So.')]), new Rule('b', 'Acme', new IsFinal, 'So.'), new Rule('a', 'Acme', new IsFinal, 'So.')];

    expect((string) json_encode(anything([])->printed(withAsked: false)))->toContain('"shapes":{}', '"rules":{}', '"covers":{}', '"asked":null,"undecided":null,"off":null,"problems":null')
        ->and((string) json_encode(anything([])))->toContain('"undecided":{}', '"problems":[]')
        ->and(json_encode(anything($define)))->toBe(json_encode(anything(array_reverse($define))));
});

it('has one fingerprint for any order', function () {
    $define = [
        new Bundle([new Shape('Acme\A', new IsFinal), new Rule('a', 'Acme', [new IsFinal, new HasSuffix('A')], 'So.'), new CheckerRule('one'), new CheckerRule('two')]),
        new Omit(CheckerRule::class, 'one', 'So.'), new Omit(CheckerRule::class, 'two', 'So.'),
        new Replace(new Shape('Acme\A', without: new Without(IsFinal::class, 'So.')), 'So.'),
        new Shape('Acme', [new IsFinal, new HasSuffix('A')]),
        new Exemption(IsFinal::class, 'Acme\B', 'So.'), new Exemption(HasSuffix::class, 'Acme\B', 'So.'),
        new ExternalTool('x', [IsFinal::class, HasSuffix::class], ['src']),
    ];
    $other = [
        new ExternalTool('x', [HasSuffix::class, IsFinal::class], ['src']),
        ...array_reverse(array_slice($define, 1, -1)),
        new Bundle([new CheckerRule('two'), new CheckerRule('one'), new Rule('a', 'Acme', [new HasSuffix('A'), new IsFinal], 'So.'), new Shape('Acme\A', new IsFinal)]),
    ];

    expect(anything($define)->fingerprint())->toBe(anything($other)->fingerprint());
});

it('says where the rules of a tool are off, and has no path of this machine', function () {
    $Ratify = definition([new Checker(['src']), new CheckerRule('checker.strict', ['file' => project().'/a.php', 'root' => project()]), new Exemption('checker.strict', OpenRule::class, 'So.')]);
    $printed = json_decode((string) json_encode($Ratify), true);
    assert(is_array($printed) && is_array($printed['contributions']));

    expect($printed['off'])->toBe(['checker' => [['rule' => 'checker.strict', 'path' => 'src/Rules/OpenRule.php', 'class' => OpenRule::class, 'because' => 'So.', 'optional' => false]]])
        ->and($printed['contributions'][CheckerRule::class])->toBe(['checker.strict' => ['value' => ['options' => ['file' => 'a.php', 'root' => '.']], 'from' => ['definition']]]);
});
