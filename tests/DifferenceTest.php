<?php

use Acme\Rules\OpenRule;
use Tests\Fixtures\Anything;
use Tests\Fixtures\Bundle;
use Tests\Fixtures\Checker;
use Tests\Fixtures\CheckerRule;
use Tests\Fixtures\Formatter;
use Tests\Fixtures\FormatterRule;
use Zerotoprod\Ratify\Change;
use Zerotoprod\Ratify\Covers;
use Zerotoprod\Ratify\Difference;
use Zerotoprod\Ratify\Except;
use Zerotoprod\Ratify\Exemption;
use Zerotoprod\Ratify\Expectation;
use Zerotoprod\Ratify\Expectations\HasSuffix;
use Zerotoprod\Ratify\Expectations\IsFinal;
use Zerotoprod\Ratify\Expectations\IsReadonly;
use Zerotoprod\Ratify\Expectations\MustImplement;
use Zerotoprod\Ratify\ForTool;
use Zerotoprod\Ratify\Omit;
use Zerotoprod\Ratify\Ratify;
use Zerotoprod\Ratify\Replace;
use Zerotoprod\Ratify\Rule;
use Zerotoprod\Ratify\Selectors\In;
use Zerotoprod\Ratify\Selectors\Named;
use Zerotoprod\Ratify\Severity;
use Zerotoprod\Ratify\Shape;
use Zerotoprod\Ratify\Without;

/** @return list<string> each change, with what it is */
function differences(Ratify $before, Ratify $after): array
{
    return array_map(fn (Change $Change): string => "{$Change->severity->value}: $Change", new Difference($before->jsonSerialize(), $after->jsonSerialize())->changes);
}

/**
 * @param  array<string, mixed>  $before
 * @param  array<string, mixed>  $after
 * @param  array<string, string>  $renames
 * @return list<string>
 */
function printedDifferences(array $before, array $after, array $renames = []): array
{
    return array_map(fn (Change $Change): string => "{$Change->severity->value}: $Change", new Difference($before, $after, $renames)->changes);
}

it('says nothing when nothing differs', function () {
    $Difference = new Difference(example()->jsonSerialize(), example()->jsonSerialize());

    expect((string) $Difference)->toBeEmpty()->and($Difference->mayBeWeaker())->toBeFalse();
});

it('compares what is written, and not what is asked by another rule', function (array $before, array $after, string ...$changes) {
    // Neither side is asked of a class that is there, so that only what is written differs.
    // @phpstan-ignore argument.type, argument.type (a data set has lists)
    expect(differences(anything($before), anything($after)))->toBe($changes);
})->with([
    'a shape is new, and gone' => [
        [new Shape('Acme\A', new IsFinal)], [new Shape('Acme\B', new IsFinal)],
        'weaker: shapes > Acme\A > isFinal is gone, and was {"expect":{"isFinal":true},"because":null,"fix":true,"except":[],"optional":false,"from":["definition"]}',
        'stronger: shapes > Acme\B > isFinal is new: {"expect":{"isFinal":true},"because":null,"fix":true,"except":[],"optional":false,"from":["definition"]}',
    ],
    'what a shape says' => [
        [new Shape('Acme\A', [new IsFinal, new HasSuffix('A')], because: 'So.')],
        [new Shape('Acme\A', [new IsReadonly, new HasSuffix('B')], without: new Without(MustImplement::class, 'No.'), except: new Except('Acme\A\B', 'It is.', of: HasSuffix::class), fix: false, optional: true)],
        'unknown: shapes > Acme\A > hasSuffix > expect > hasSuffix was A, and is B',
        'neutral: shapes > Acme\A > hasSuffix > because is gone, and was So.',
        'weaker: shapes > Acme\A > hasSuffix > fix was true, and is false',
        'weaker: shapes > Acme\A > hasSuffix > except > Acme\A\B is new: It is.',
        'weaker: shapes > Acme\A > hasSuffix > optional was false, and is true',
        'weaker: shapes > Acme\A > isFinal is gone, and was {"expect":{"isFinal":true},"because":"So.","fix":true,"except":[],"optional":false,"from":["definition"]}',
        'stronger: shapes > Acme\A > isReadonly is new: {"expect":{"isReadonly":true},"because":null,"fix":false,"except":[],"optional":true,"from":["definition"]}',
        'weaker: shapes > Acme\A > mustImplement is new: {"expect":null,"because":"No.","fix":false,"except":[],"optional":true,"from":["definition"]}',
    ],
    'what is excepted, and what is switched off' => [
        [new Shape('Acme', new IsFinal), new Shape('Acme\A', [new IsFinal, new HasSuffix('A')], except: new Except(['Acme\A\B', 'Acme\A\C'], 'It is.', of: HasSuffix::class))],
        [new Shape('Acme', new IsFinal), new Shape('Acme\A', new HasSuffix('A'), without: new Without(IsFinal::class, 'No.'), except: new Except('Acme\A\B', 'So.', of: HasSuffix::class))],
        'neutral: shapes > Acme\A > hasSuffix > except > Acme\A\B was It is., and is So.',
        'stronger: shapes > Acme\A > hasSuffix > except > Acme\A\C is gone, and was It is.',
        'weaker: shapes > Acme\A > isFinal > expect was {"isFinal":true}, and is nothing',
        'neutral: shapes > Acme\A > isFinal > because is new: No.',
    ],
    'what is no longer switched off' => [
        [new Shape('Acme', new IsFinal), new Shape('Acme\A', without: new Without(IsFinal::class, 'No.'))], [new Shape('Acme', new IsFinal)],
        'stronger: shapes > Acme\A > isFinal is gone, and was {"expect":null,"because":"No.","fix":true,"except":[],"optional":false,"from":["definition"]}',
    ],
    'a second preset adds to a folder that the first has a shape for' => [
        [new Bundle([new Shape('Acme\A', new IsFinal)], 'one')],
        [new Bundle([new Shape('Acme\A', new IsFinal)], 'one'), new Bundle([new Shape('Acme\A', new IsReadonly)], 'two')],
        'stronger: shapes > Acme\A > isReadonly is new: {"expect":{"isReadonly":true},"because":null,"fix":true,"except":[],"optional":true,"from":["Tests\\\\Fixtures\\\\Bundle"]}',
    ],
    'another word for a <Name>' => [
        [new Shape('Acme\<A>\Read', new HasSuffix('<A>Call'), except: new Except('Acme\<A>\Read\Old', 'So.'))],
        [new Shape('Acme\<B>\Read', new HasSuffix('<B>Call'), except: new Except('Acme\<B>\Read\Old', 'So.'))],
    ],
    'a rule' => [
        [new Rule('a', new In('Acme\A'), new IsFinal, 'So.', optional: false), new Rule('b', 'Acme\A', new IsFinal, 'So.', fix: false)],
        [new Rule('a', new Named('Acme\A'), new IsFinal, 'So.', optional: true), new Rule('b', 'Acme\A', new IsFinal, 'Yes.')],
        'unknown: rules > a > select was {"in":["Acme\\\\A"]}, and is {"named":["Acme\\\\A"]}',
        'weaker: rules > a > optional was false, and is true',
        'neutral: rules > b > because was So., and is Yes.',
        'stronger: rules > b > fix was false, and is true',
    ],
    'what a rule expects' => [
        [new Rule('a', 'Acme\A', [new IsFinal, new HasSuffix('A')], 'So.')], [new Rule('a', 'Acme\A', [new IsReadonly, new HasSuffix('A')], 'So.')],
        'weaker: rules > a > expect > isFinal is gone, and was true',
        'stronger: rules > a > expect > isReadonly is new: true',
    ],
    'the first Covers' => [[], [new Covers('Acme')], 'stronger: covers > Acme is new: {"below":true,"optional":false,"classes":[]}'],
    'the last Covers' => [[new Covers('Acme')], [], 'weaker: covers > Acme is gone, and was {"below":true,"optional":false,"classes":[]}'],
    'one more, and what one says' => [
        [new Covers('Acme', classes: 'A')], [new Covers('Acme', below: false, optional: true), new Covers('Acme\A')],
        'stronger: covers > Acme > below was true, and is false',
        'weaker: covers > Acme > optional was false, and is true',
        'weaker: covers > Acme > classes is gone, and was A',
        'unknown: covers > Acme\A is new: {"below":true,"optional":false,"classes":[]}',
    ],
]);

it('compares what is exempt, planted, overridden, left out and skipped', function () {
    $Shape = new Shape('Acme\A', new IsFinal);
    $Bundle = new Bundle([new CheckerRule('one'), new CheckerRule('two'), new ForTool(Formatter::class, fn (): array => [new FormatterRule('a')])]);
    $before = definition([new Anything, $Shape, new Exemption(IsFinal::class, ['src/A', 'src/B'], 'So.')], ['src/A']);
    $after = definition([new Anything, $Shape, new Exemption(IsFinal::class, ['src/B', 'src/C'], 'So.', optional: true)], ['src/A', 'src/B']);
    $replaced = fn (int $is, string $because): Ratify => anything([$Bundle, new Replace(new CheckerRule('one', ['is' => $is]), $because), new Omit(CheckerRule::class, 'two', $because)]);

    expect(differences($before, $after))->toBe([
        'stronger: exemptions > isFinal in src/A is gone, and was {"because":"So.","optional":false}',
        'weaker: exemptions > isFinal in src/B > optional was false, and is true',
        'weaker: exemptions > isFinal in src/C is new: {"because":"So.","optional":true}',
        'weaker: planted is new: src/B',
    ])
        ->and(array_map(fn (string $line): string => explode(' is new', $line)[0], differences(anything([]), $replaced(1, 'So.'))))->toBe([
            'unknown: replaced > '.CheckerRule::class.' one by definition',
            'weaker: omitted > '.CheckerRule::class.' two by definition',
            'weaker: skipped',
            'stronger: contributions > '.CheckerRule::class.' one',
        ])
        ->and(differences($replaced(1, 'So.'), $replaced(1, 'Yes.')))->toBe([
            'neutral: replaced > '.CheckerRule::class.' one by definition > because was So., and is Yes.',
            'neutral: omitted > '.CheckerRule::class.' two by definition > because was So., and is Yes.',
        ])
        ->and(differences($replaced(1, 'So.'), $replaced(2, 'So.')))->toBe([
            'unknown: replaced > '.CheckerRule::class.' one by definition > with was {"options":{"is":1}}, and is {"options":{"is":2}}',
            'unknown: contributions > '.CheckerRule::class.' one > options was {"is":1}, and is {"is":2}',
        ]);
});

it('compares the settings of tools, where more of an exclusion is weaker', function () {
    $tools = fn (array $settings): array => ['version' => 3, 'tools' => ['a' => $settings]];

    expect(differences(definition([new Checker(['src', 'tests']), new Formatter]), definition([new Checker(['src', 'lib'], skip: ['src/A']), new CheckerRule('b'), new Anything])))->toBe([
        'weaker: tools > checker > paths is gone, and was tests',
        'stronger: tools > checker > paths is new: lib',
        'weaker: tools > checker > skip is new: src/A',
        'weaker: tools > formatter is gone, and was {"exclude":{"exclusion":[]}}',
        'stronger: tools > anything is new: {"path":""}',
        'stronger: contributions > Tests\Fixtures\CheckerRule b is new: {"value":{"options":[]},"from":["definition"]}',
    ])
        ->and(printedDifferences($tools(['level' => 1, 'x' => ['a']]), $tools(['level' => 2, 'x' => ['exclusion' => ['a']], 'y' => ['exclusion' => ['b']]])))->toBe([
            'unknown: tools > a > level was 1, and is 2',
            'unknown: tools > a > x was ["a"], and is {"exclusion":["a"]}',
            'weaker: tools > a > y is new: b',
        ])
        ->and(printedDifferences($tools(['y' => ['exclusion' => ['b']]]), $tools([])))->toBe(['stronger: tools > a > y is gone, and was b']);
});

it('says of each class what it is no longer asked, whichever rule asked it', function () {
    $rule = fn (string $name, string $folder): Rule => new Rule($name, $folder, new IsFinal, 'So.');
    $moved = array_filter(differences(anything([new Shape('Acme\Rules', new IsFinal)]), anything([$rule('sealed', 'Acme\Rules')])), fn (string $line): bool => str_contains($line, ' in '));
    $Difference = new Difference(anything([new Shape('Acme\Rules', [new IsFinal, new HasSuffix('Rule')])])->jsonSerialize(), anything([new Shape('Acme\Rules', new HasSuffix('X'), except: new Except(OpenRule::class, 'So.'))])->jsonSerialize());
    $ofClasses = array_values(array_filter($Difference->changes, fn (Change $Change): bool => $Change->path !== null));

    expect($moved)->toBeEmpty()
        ->and($ofClasses)->toEqual([
            new Change(Severity::Unknown, 'Acme\Rules\MinimumRule > hasSuffix', 'src/Rules/MinimumRule.php', 'Rule', 'X'),
            new Change(Severity::Weaker, 'Acme\Rules\MinimumRule > isFinal', 'src/Rules/MinimumRule.php', 'true', null),
            new Change(Severity::Weaker, 'Acme\Rules\OpenRule > hasSuffix', 'src/Rules/OpenRule.php', 'Rule', null),
            new Change(Severity::Weaker, 'Acme\Rules\OpenRule > isFinal', 'src/Rules/OpenRule.php', 'true', null),
        ])
        ->and($Difference->mayBeWeaker())->toBeTrue()
        ->and((string) $Difference)->toStartWith("Weaker:\n- shapes > Acme\\Rules > hasSuffix > except > Acme\\Rules\\OpenRule is new: So.\n")
        ->toContain("\nMay be weaker:\n- ", 'Acme\Rules\OpenRule > isFinal in src/Rules/OpenRule.php is gone, and was true');
});

it('says when what is asked is no longer checked, or came to be undecided', function () {
    $define = [new Shape('Acme\Rules', new IsFinal)];
    $asked = fn (string $file, string $class, array $rows, array $undecided = []): array => ['version' => 3, 'asked' => [$file => [$class => $rows]], 'undecided' => $undecided];
    $final = ['expect' => ['isFinal' => true], 'tools' => ['a']];

    expect(differences(definition([...$define, new Checker(['src'])]), definition([...$define, new Checker(['src'], skip: ['src/Rules'])])))->toBe([
        'weaker: tools > checker > skip is new: src/Rules',
        'weaker: Acme\Rules\MinimumRule > {"isFinal":true}, as checked in src/Rules/MinimumRule.php is gone, and was checker',
        'weaker: Acme\Rules\OpenRule > {"isFinal":true}, as checked in src/Rules/OpenRule.php is gone, and was checker',
    ])
        ->and(printedDifferences($asked('a.php', 'A', [$final]), $asked('a.php', 'A', [['tools' => ['a', 'b']] + $final], ['a.php' => ['A' => [['rule' => 'r']]]])))->toBe([
            'stronger: A > {"isFinal":true}, as checked in a.php is new: b',
            'unknown: A > r in a.php was decided, and is undecided',
        ])
        // One on each side is the same class, whatever it is named, and a renamed file is the same file.
        ->and(printedDifferences($asked('a.php', 'A', [$final]), $asked('b.php', 'B', []), ['a.php' => 'b.php']))->toBe(['weaker: B > isFinal in b.php is gone, and was true'])
        ->and(printedDifferences($asked('a.php', '', [$final]), $asked('a.php', '', [])))->toBe(['weaker: the file > isFinal in a.php is gone, and was true'])
        ->and(printedDifferences($asked('a.php', 'A', [$final]), $asked('b.php', 'B', [])))->toBeEmpty()
        ->and(printedDifferences(['version' => 3, 'asked' => ['a.php' => ['A' => [$final], 'B' => []]]], ['version' => 3, 'asked' => ['a.php' => ['B' => [$final], 'C' => []]]]))->toBe(['stronger: B > isFinal in a.php is new: true']);
});

it('says when one has not been asked, and lists what it does not know', function () {
    expect(printedDifferences(['version' => 3, 'asked' => null], ['version' => 3, 'asked' => []]))->toBe(['neutral: asked, which is not compared, was not printed, and is printed'])
        ->and(printedDifferences(['version' => 3, 'asked' => []], ['version' => 3, 'asked' => null]))->toBe(['neutral: asked, which is not compared, was printed, and is not printed'])
        ->and(printedDifferences(['version' => 3, 'asked' => null], ['version' => 3, 'asked' => null]))->toBeEmpty()
        ->and(printedDifferences(['version' => 3, 'later' => 1], ['version' => 3, 'later' => 2, 'more' => ['a' => 1]]))->toBe(['unknown: later was 1, and is 2', 'unknown: more is new: {"a":1}'])
        ->and(printedDifferences(['version' => 3, 'source' => ['A' => 'a', 'B' => 'b']], ['version' => 3, 'source' => ['A' => 'x', 'C' => 'c']]))->toBe(['unknown: source > A was a, and is x', 'weaker: source > B is gone, and was b', 'stronger: source > C is new: c'])
        ->and(fn () => new Difference(['version' => 1], ['version' => 3]))->toThrow(InvalidArgumentException::class, 'cannot be compared');
});

it('says what a preset adds to what is left out or replaced, which nothing else shows', function () {
    $of = fn (Omit|Replace $Change, Expectation ...$expect): Ratify => anything([new Bundle([new Shape('Acme\A', array_values($expect))]), $Change]);
    $Omit = new Omit(Shape::class, 'Acme\A', 'They are mocked.');
    $Replace = new Replace(new Shape('Acme\A', new HasSuffix('A')), 'Ours differ.');

    expect(differences($of($Omit, new IsFinal), $of($Omit, new IsFinal, new IsReadonly)))->toHaveCount(1)
        ->and(differences($of($Omit, new IsFinal), $of($Omit, new IsFinal, new IsReadonly))[0])->toStartWith('unknown: omitted > '.Shape::class.' Acme\A by definition > was was ')
        // What is asked still, and is not of the slot, is there for all to see.
        ->and(differences($of($Replace, new HasSuffix('B')), $of($Replace, new HasSuffix('B'), new IsReadonly))[0])->toStartWith('stronger: shapes > Acme\A > isReadonly is new')
        ->and(differences($of($Replace, new HasSuffix('B')), $of($Replace, new HasSuffix('C')))[0])->toStartWith('unknown: replaced > '.Shape::class.' Acme\A by definition > was was ');
});

it('compares what the tools read, although no setting says it', function () {
    $rule = fn (int $level): CheckerRule => new CheckerRule('strict', ['level' => $level]);

    expect(differences(anything([$rule(1)]), anything([$rule(9)])))->toBe(['unknown: contributions > '.CheckerRule::class.' strict > options was {"level":1}, and is {"level":9}'])
        ->and(anything([$rule(1)])->fingerprint())->not->toBe(anything([$rule(9)])->fingerprint())
        ->and(printedDifferences(['version' => 3, 'contributions' => ['A' => ['a' => ['value' => 1, 'from' => ['x']]]]], ['version' => 3, 'contributions' => ['A' => ['a' => ['value' => 1, 'from' => ['y']]], 'B' => ['b' => ['value' => ['exclusion' => ['c']], 'from' => ['x']]]]]))->toBe([
            'neutral: contributions > A a > from was ["x"], and is ["y"]',
            'weaker: contributions > B b is new: {"value":{"exclusion":["c"]},"from":["x"]}',
        ]);
});

it('compares what is written when what is asked was left out', function () {
    $Before = anything([new Shape('Acme\Rules', new IsFinal)]);
    $Difference = new Difference($Before->printed(withAsked: false), $Before->printed());

    expect($Difference->mayBeWeaker())->toBeFalse()->and((string) $Difference)->toContain('asked, which is not compared');
});
