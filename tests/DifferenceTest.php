<?php

use Acme\Rules\OpenRule;
use Tests\Fixtures\Anything;
use Tests\Fixtures\Bundle;
use Tests\Fixtures\CheckerRule;
use Tests\Fixtures\Formatter;
use Tests\Fixtures\FormatterRule;
use Tests\Fixtures\StyleChecker;
use Zerotoprod\Ratify\Change;
use Zerotoprod\Ratify\ClassesIn;
use Zerotoprod\Ratify\CodeLivesIn;
use Zerotoprod\Ratify\Difference;
use Zerotoprod\Ratify\EveryClass;
use Zerotoprod\Ratify\Except;
use Zerotoprod\Ratify\Exempt;
use Zerotoprod\Ratify\Expectation;
use Zerotoprod\Ratify\Expectations\BeFinal;
use Zerotoprod\Ratify\Expectations\BeReadonly;
use Zerotoprod\Ratify\Expectations\HaveSuffix;
use Zerotoprod\Ratify\Expectations\Implement;
use Zerotoprod\Ratify\Omit;
use Zerotoprod\Ratify\Ratify;
use Zerotoprod\Ratify\Replace;
use Zerotoprod\Ratify\Selectors\In;
use Zerotoprod\Ratify\Selectors\Named;
use Zerotoprod\Ratify\Severity;
use Zerotoprod\Ratify\WhenUsing;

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
        [new ClassesIn('Acme\A', must: new BeFinal)], [new ClassesIn('Acme\B', must: new BeFinal)],
        'weaker: classesIn > Acme\A > beFinal is gone, and was {"must":{"beFinal":true},"because":null,"mayAutoFix":true,"except":[],"mayBeMissing":false,"from":["definition"]}',
        'stronger: classesIn > Acme\B > beFinal is new: {"must":{"beFinal":true},"because":null,"mayAutoFix":true,"except":[],"mayBeMissing":false,"from":["definition"]}',
    ],
    'what a shape says' => [
        [new ClassesIn('Acme\A', must: [new BeFinal, new HaveSuffix('A')], because: 'So.')],
        [new ClassesIn('Acme\A', must: [new BeReadonly, new HaveSuffix('B')], needNot: [Implement::class => 'No.'], except: new Except('Acme\A\B', from: HaveSuffix::class, because: 'It is.'), mayAutoFix: false, mayBeMissing: true)],
        'weaker: classesIn > Acme\A > beFinal is gone, and was {"must":{"beFinal":true},"because":"So.","mayAutoFix":true,"except":[],"mayBeMissing":false,"from":["definition"]}',
        'unknown: classesIn > Acme\A > haveSuffix > must > haveSuffix was A, and is B',
        'neutral: classesIn > Acme\A > haveSuffix > because is gone, and was So.',
        'weaker: classesIn > Acme\A > haveSuffix > mayAutoFix was true, and is false',
        'weaker: classesIn > Acme\A > haveSuffix > except > Acme\A\B is new: It is.',
        'weaker: classesIn > Acme\A > haveSuffix > mayBeMissing was false, and is true',
        'stronger: classesIn > Acme\A > beReadonly is new: {"must":{"beReadonly":true},"because":null,"mayAutoFix":false,"except":[],"mayBeMissing":true,"from":["definition"]}',
        'weaker: classesIn > Acme\A > implement is new: {"must":null,"because":"No.","mayAutoFix":false,"except":[],"mayBeMissing":true,"from":["definition"]}',
    ],
    'what is excepted, and what is switched off' => [
        [new ClassesIn('Acme', must: new BeFinal), new ClassesIn('Acme\A', must: [new BeFinal, new HaveSuffix('A')], except: new Except(['Acme\A\B', 'Acme\A\C'], from: HaveSuffix::class, because: 'It is.'))],
        [new ClassesIn('Acme', must: new BeFinal), new ClassesIn('Acme\A', must: new HaveSuffix('A'), needNot: [BeFinal::class => 'No.'], except: new Except('Acme\A\B', from: HaveSuffix::class, because: 'So.'))],
        'weaker: classesIn > Acme\A > beFinal > must was {"beFinal":true}, and is nothing',
        'neutral: classesIn > Acme\A > beFinal > because is new: No.',
        'neutral: classesIn > Acme\A > haveSuffix > except > Acme\A\B was It is., and is So.',
        'stronger: classesIn > Acme\A > haveSuffix > except > Acme\A\C is gone, and was It is.',
    ],
    'what is no longer switched off' => [
        [new ClassesIn('Acme', must: new BeFinal), new ClassesIn('Acme\A', needNot: BeFinal::class, because: 'No.')], [new ClassesIn('Acme', must: new BeFinal)],
        'stronger: classesIn > Acme\A > beFinal is gone, and was {"must":null,"because":"No.","mayAutoFix":true,"except":[],"mayBeMissing":false,"from":["definition"]}',
    ],
    'a second preset adds to a folder that the first has a ClassesIn for' => [
        [new Bundle([new ClassesIn('Acme\A', must: new BeFinal)], 'one')],
        [new Bundle([new ClassesIn('Acme\A', must: new BeFinal)], 'one'), new Bundle([new ClassesIn('Acme\A', must: new BeReadonly)], 'two')],
        'stronger: classesIn > Acme\A > beReadonly is new: {"must":{"beReadonly":true},"because":null,"mayAutoFix":true,"except":[],"mayBeMissing":true,"from":["Tests\\\\Fixtures\\\\Bundle"]}',
    ],
    'another word for a <Name>' => [
        [new ClassesIn('Acme\<A>\Read', must: new HaveSuffix('<A>Call'), except: new Except('Acme\<A>\Read\Old', because: 'So.'))],
        [new ClassesIn('Acme\<B>\Read', must: new HaveSuffix('<B>Call'), except: new Except('Acme\<B>\Read\Old', because: 'So.'))],
    ],
    'a rule' => [
        [new EveryClass(new In('Acme\A'), must: new BeFinal, because: 'So.', name: 'a', mayMatchNothing: false), new EveryClass(new In('Acme\A'), must: new BeFinal, because: 'So.', name: 'b', mayAutoFix: false)],
        [new EveryClass(new Named('Acme\A'), must: new BeFinal, because: 'So.', name: 'a', mayMatchNothing: true), new EveryClass(new In('Acme\A'), must: new BeFinal, because: 'Yes.', name: 'b')],
        'unknown: everyClass > a > select was {"in":["Acme\\\\A"]}, and is {"named":["Acme\\\\A"]}',
        'weaker: everyClass > a > mayMatchNothing was false, and is true',
        'neutral: everyClass > b > because was So., and is Yes.',
        'stronger: everyClass > b > mayAutoFix was false, and is true',
    ],
    'what a rule expects' => [
        [new EveryClass(new In('Acme\A'), must: [new BeFinal, new HaveSuffix('A')], because: 'So.', name: 'a')], [new EveryClass(new In('Acme\A'), must: [new BeReadonly, new HaveSuffix('A')], because: 'So.', name: 'a')],
        'weaker: everyClass > a > must > beFinal is gone, and was true',
        'stronger: everyClass > a > must > beReadonly is new: true',
    ],
    'the first CodeLivesIn' => [[], [new CodeLivesIn('Acme')], 'stronger: codeLivesIn > Acme is new: {"eachContaining":[],"includingSubfolders":true,"mayBeMissing":false}'],
    'the last CodeLivesIn' => [[new CodeLivesIn('Acme')], [], 'weaker: codeLivesIn > Acme is gone, and was {"eachContaining":[],"includingSubfolders":true,"mayBeMissing":false}'],
    'one more, and what one says' => [
        [new CodeLivesIn('Acme', eachContaining: 'A')], [new CodeLivesIn('Acme', includingSubfolders: false, mayBeMissing: true), new CodeLivesIn('Acme\A')],
        'weaker: codeLivesIn > Acme > eachContaining is gone, and was A',
        'stronger: codeLivesIn > Acme > includingSubfolders was true, and is false',
        'weaker: codeLivesIn > Acme > mayBeMissing was false, and is true',
        'unknown: codeLivesIn > Acme\A is new: {"eachContaining":[],"includingSubfolders":true,"mayBeMissing":false}',
    ],
]);

it('compares what is exempt, planted, overridden, left out and skipped', function () {
    $ClassesIn = new ClassesIn('Acme\A', must: new BeFinal);
    $Bundle = new Bundle([new CheckerRule('one'), new CheckerRule('two'), new WhenUsing(Formatter::class, fn (): array => [new FormatterRule('a')])]);
    $before = definition([new Anything, $ClassesIn, new Exempt(['src/A', 'src/B'], from: BeFinal::class, because: 'So.')], ['src/A']);
    $after = definition([new Anything, $ClassesIn, new Exempt(['src/B', 'src/C'], from: BeFinal::class, because: 'So.', mayChangeNothing: true)], ['src/A', 'src/B']);
    $replaced = fn (int $is, string $because): Ratify => anything([$Bundle, new Replace(new CheckerRule('one', ['is' => $is]), $because), new Omit(CheckerRule::class, 'two', $because)]);

    expect(differences($before, $after))->toBe([
        'stronger: exempt > beFinal in src/A is gone, and was {"because":"So.","mayChangeNothing":false}',
        'weaker: exempt > beFinal in src/B > mayChangeNothing was false, and is true',
        'weaker: exempt > beFinal in src/C is new: {"because":"So.","mayChangeNothing":true}',
        'weaker: skipping is new: src/B',
    ])
        ->and(array_map(fn (string $line): string => explode(' is new', $line)[0], differences(anything([]), $replaced(1, 'So.'))))->toBe([
            'unknown: replaced > '.CheckerRule::class.' one by definition',
            'weaker: omitted > '.CheckerRule::class.' two by definition',
            'weaker: notUsing',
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

    expect(differences(definition([new StyleChecker(['src', 'tests']), new Formatter]), definition([new StyleChecker(['src', 'lib'], skipping: ['src/A']), new CheckerRule('b'), new Anything])))->toBe([
        'weaker: tools > checker > in is gone, and was tests',
        'stronger: tools > checker > in is new: lib',
        'weaker: tools > checker > skipping is new: src/A',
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

it('judges a change to an exclusion inside a rule by its items', function (array $before, array $after, array $expected) {
    expect(printedDifferences($before, $after))->toBe($expected);
})->with([
    'an item removed' => [
        ['version' => 3, 'contributions' => ['R' => ['r' => ['value' => ['in' => ['App'], 'except' => ['exclusion' => ['App\A', 'App\B']]], 'from' => ['definition']]]]],
        ['version' => 3, 'contributions' => ['R' => ['r' => ['value' => ['in' => ['App'], 'except' => ['exclusion' => ['App\A']]], 'from' => ['definition']]]]],
        ['stronger: contributions > R r > except is gone, and was App\B'],
    ],
    'an item added' => [
        ['version' => 3, 'contributions' => ['R' => ['r' => ['value' => ['in' => ['App'], 'except' => ['exclusion' => ['App\A']]], 'from' => ['definition']]]]],
        ['version' => 3, 'contributions' => ['R' => ['r' => ['value' => ['in' => ['App'], 'except' => ['exclusion' => ['App\A', 'App\B']]], 'from' => ['definition']]]]],
        ['weaker: contributions > R r > except is new: App\B'],
    ],
    'the same items in another order' => [
        ['version' => 3, 'contributions' => ['R' => ['r' => ['value' => ['except' => ['exclusion' => ['App\A', 'App\B']]], 'from' => ['definition']]]]],
        ['version' => 3, 'contributions' => ['R' => ['r' => ['value' => ['except' => ['exclusion' => ['App\B', 'App\A']]], 'from' => ['definition']]]]],
        [],
    ],
    'an exclusion that is new' => [
        ['version' => 3, 'contributions' => ['R' => ['r' => ['value' => ['in' => ['App']], 'from' => ['definition']]]]],
        ['version' => 3, 'contributions' => ['R' => ['r' => ['value' => ['in' => ['App'], 'except' => ['exclusion' => ['App\A']]], 'from' => ['definition']]]]],
        ['weaker: contributions > R r > except is new: App\A'],
    ],
    'an exclusion that is gone' => [
        ['version' => 3, 'contributions' => ['R' => ['r' => ['value' => ['in' => ['App'], 'except' => ['exclusion' => ['App\A']]], 'from' => ['definition']]]]],
        ['version' => 3, 'contributions' => ['R' => ['r' => ['value' => ['in' => ['App']], 'from' => ['definition']]]]],
        ['stronger: contributions > R r > except is gone, and was App\A'],
    ],
    'a plain value that becomes an exclusion is still unknown' => [
        ['version' => 3, 'contributions' => ['R' => ['r' => ['value' => ['in' => 'App'], 'from' => ['definition']]]]],
        ['version' => 3, 'contributions' => ['R' => ['r' => ['value' => ['in' => ['exclusion' => ['App']]], 'from' => ['definition']]]]],
        ['unknown: contributions > R r > in was App, and is {"exclusion":["App"]}'],
    ],
    'an exclusion that becomes a plain value is still unknown' => [
        ['version' => 3, 'contributions' => ['R' => ['r' => ['value' => ['in' => ['exclusion' => ['App']]], 'from' => ['definition']]]]],
        ['version' => 3, 'contributions' => ['R' => ['r' => ['value' => ['in' => 'App'], 'from' => ['definition']]]]],
        ['unknown: contributions > R r > in was {"exclusion":["App"]}, and is App'],
    ],
]);

it('does not say that a definition which only removes an exclusion item may be weaker', function () {
    $Difference = new Difference(
        ['version' => 3, 'contributions' => ['R' => ['r' => ['value' => ['except' => ['exclusion' => ['App\A', 'App\B']]], 'from' => ['definition']]]]],
        ['version' => 3, 'contributions' => ['R' => ['r' => ['value' => ['except' => ['exclusion' => ['App\A']]], 'from' => ['definition']]]]],
    );

    expect($Difference->mayBeWeaker())->toBeFalse()->and((string) $Difference)->toStartWith('Stronger:');
});

it('says of each class what it is no longer asked, whichever rule asked it', function () {
    $rule = fn (string $name, string $folder): EveryClass => new EveryClass(new In($folder), must: new BeFinal, because: 'So.', name: $name);
    $moved = array_filter(differences(anything([new ClassesIn('Acme\Rules', must: new BeFinal)]), anything([$rule('sealed', 'Acme\Rules')])), fn (string $line): bool => str_contains($line, ' in '));
    $Difference = new Difference(anything([new ClassesIn('Acme\Rules', must: [new BeFinal, new HaveSuffix('Rule')])])->jsonSerialize(), anything([new ClassesIn('Acme\Rules', must: new HaveSuffix('X'), except: new Except(OpenRule::class, because: 'So.'))])->jsonSerialize());
    $ofClasses = array_values(array_filter($Difference->changes, fn (Change $Change): bool => $Change->path !== null));

    expect($moved)->toBeEmpty()
        ->and($ofClasses)->toEqual([
            new Change(Severity::Weaker, 'Acme\Rules\MinimumRule > beFinal', 'src/Rules/MinimumRule.php', 'true', null),
            new Change(Severity::Unknown, 'Acme\Rules\MinimumRule > haveSuffix', 'src/Rules/MinimumRule.php', 'Rule', 'X'),
            new Change(Severity::Weaker, 'Acme\Rules\OpenRule > beFinal', 'src/Rules/OpenRule.php', 'true', null),
            new Change(Severity::Weaker, 'Acme\Rules\OpenRule > haveSuffix', 'src/Rules/OpenRule.php', 'Rule', null),
        ])
        ->and($Difference->mayBeWeaker())->toBeTrue()
        ->and((string) $Difference)->toStartWith("Weaker:\n- classesIn > Acme\\Rules > beFinal is gone, and was ")
        ->toContain("\n- classesIn > Acme\\Rules > haveSuffix > except > Acme\\Rules\\OpenRule is new: So.\n", "\nMay be weaker:\n- ", 'Acme\Rules\OpenRule > beFinal in src/Rules/OpenRule.php is gone, and was true');
});

it('says when what is asked is no longer checked, or came to be undecided', function () {
    $define = [new ClassesIn('Acme\Rules', must: new BeFinal)];
    $asked = fn (string $file, string $class, array $rows, array $undecided = []): array => ['version' => 3, 'checks' => [$file => [$class => $rows]], 'undecided' => $undecided];
    $final = ['must' => ['beFinal' => true], 'tools' => ['a']];

    expect(differences(definition([...$define, new StyleChecker(['src'])]), definition([...$define, new StyleChecker(['src'], skipping: ['src/Rules'])])))->toBe([
        'weaker: tools > checker > skipping is new: src/Rules',
        'weaker: Acme\Rules\MinimumRule > {"beFinal":true}, as checked in src/Rules/MinimumRule.php is gone, and was checker',
        'weaker: Acme\Rules\OpenRule > {"beFinal":true}, as checked in src/Rules/OpenRule.php is gone, and was checker',
    ])
        ->and(printedDifferences($asked('a.php', 'A', [$final]), $asked('a.php', 'A', [['tools' => ['a', 'b']] + $final], ['a.php' => ['A' => [['rule' => 'r']]]])))->toBe([
            'stronger: A > {"beFinal":true}, as checked in a.php is new: b',
            'unknown: A > r in a.php was decided, and is undecided',
        ])
        // One on each side is the same class, whatever it is named, and a renamed file is the same file.
        ->and(printedDifferences($asked('a.php', 'A', [$final]), $asked('b.php', 'B', []), ['a.php' => 'b.php']))->toBe(['weaker: B > beFinal in b.php is gone, and was true'])
        ->and(printedDifferences($asked('a.php', '', [$final]), $asked('a.php', '', [])))->toBe(['weaker: the file > beFinal in a.php is gone, and was true'])
        ->and(printedDifferences($asked('a.php', 'A', [$final]), $asked('b.php', 'B', [])))->toBeEmpty()
        ->and(printedDifferences(['version' => 3, 'checks' => ['a.php' => ['A' => [$final], 'B' => []]]], ['version' => 3, 'checks' => ['a.php' => ['B' => [$final], 'C' => []]]]))->toBe(['stronger: B > beFinal in a.php is new: true']);
});

it('says when one has not been asked, and lists what it does not know', function () {
    expect(printedDifferences(['version' => 3, 'checks' => null], ['version' => 3, 'checks' => []]))->toBe(['neutral: checks, which are not compared, was not printed, and is printed'])
        ->and(printedDifferences(['version' => 3, 'checks' => []], ['version' => 3, 'checks' => null]))->toBe(['neutral: checks, which are not compared, was printed, and is not printed'])
        ->and(printedDifferences(['version' => 3, 'checks' => null], ['version' => 3, 'checks' => null]))->toBeEmpty()
        ->and(printedDifferences(['version' => 3, 'later' => 1], ['version' => 3, 'later' => 2, 'more' => ['a' => 1]]))->toBe(['unknown: later was 1, and is 2', 'unknown: more is new: {"a":1}'])
        ->and(printedDifferences(['version' => 3, 'namespaces' => ['A' => 'a', 'B' => 'b']], ['version' => 3, 'namespaces' => ['A' => 'x', 'C' => 'c']]))->toBe(['unknown: namespaces > A was a, and is x', 'weaker: namespaces > B is gone, and was b', 'stronger: namespaces > C is new: c'])
        ->and(fn () => new Difference(['version' => 1], ['version' => 3]))->toThrow(InvalidArgumentException::class, 'cannot be compared');
});

it('says what a preset adds to what is left out or replaced, which nothing else shows', function () {
    $of = fn (Omit|Replace $Change, Expectation ...$expect): Ratify => anything([new Bundle([new ClassesIn('Acme\A', must: array_values($expect))]), $Change]);
    $Omit = new Omit(ClassesIn::class, 'Acme\A', 'They are mocked.');
    $Replace = new Replace(new ClassesIn('Acme\A', must: new HaveSuffix('A')), 'Ours differ.');

    expect(differences($of($Omit, new BeFinal), $of($Omit, new BeFinal, new BeReadonly)))->toHaveCount(1)
        ->and(differences($of($Omit, new BeFinal), $of($Omit, new BeFinal, new BeReadonly))[0])->toStartWith('unknown: omitted > '.ClassesIn::class.' Acme\A by definition > was was ')
        // What is asked still, and is not of the slot, is there for all to see.
        ->and(differences($of($Replace, new HaveSuffix('B')), $of($Replace, new HaveSuffix('B'), new BeReadonly))[0])->toStartWith('stronger: classesIn > Acme\A > beReadonly is new')
        ->and(differences($of($Replace, new HaveSuffix('B')), $of($Replace, new HaveSuffix('C')))[0])->toStartWith('unknown: replaced > '.ClassesIn::class.' Acme\A by definition > was was ');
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
    $Before = anything([new ClassesIn('Acme\Rules', must: new BeFinal)]);
    $Difference = new Difference($Before->printed(withChecks: false), $Before->printed());

    expect($Difference->mayBeWeaker())->toBeFalse()->and((string) $Difference)->toContain('checks, which are not compared');
});
