<?php

use Acme\Integrations\Google\Read\ListCall;
use Acme\Rules\OpenRule;
use Tests\Fixtures\Anything;
use Tests\Fixtures\Bundle;
use Tests\Fixtures\CheckerRule;
use Tests\Fixtures\DependencyChecker;
use Tests\Fixtures\Formatter;
use Tests\Fixtures\FormatterRule;
use Tests\Fixtures\Layer;
use Tests\Fixtures\Placing;
use Tests\Fixtures\Selecting;
use Tests\Fixtures\SettingReader;
use Tests\Fixtures\StyleChecker;
use Zerotoprod\Ratify\ClassesIn;
use Zerotoprod\Ratify\CodeLivesIn;
use Zerotoprod\Ratify\EveryClass;
use Zerotoprod\Ratify\Except;
use Zerotoprod\Ratify\Exempt;
use Zerotoprod\Ratify\Expectation;
use Zerotoprod\Ratify\Expectations\BeFinal;
use Zerotoprod\Ratify\Expectations\BeOfKind;
use Zerotoprod\Ratify\Expectations\BeReadonly;
use Zerotoprod\Ratify\Expectations\HaveMethods;
use Zerotoprod\Ratify\Expectations\HaveParameterAttributes;
use Zerotoprod\Ratify\Expectations\HaveReturnType;
use Zerotoprod\Ratify\Expectations\HaveSuffix;
use Zerotoprod\Ratify\Expectations\HoldsValue;
use Zerotoprod\Ratify\Expectations\NotUse;
use Zerotoprod\Ratify\Expectations\UseOnly;
use Zerotoprod\Ratify\ExternalTool;
use Zerotoprod\Ratify\HoldsData;
use Zerotoprod\Ratify\InvalidDefinition;
use Zerotoprod\Ratify\Kind;
use Zerotoprod\Ratify\Omit;
use Zerotoprod\Ratify\Ratify;
use Zerotoprod\Ratify\Selector;
use Zerotoprod\Ratify\Selectors\AllOf;
use Zerotoprod\Ratify\Selectors\AnyOf;
use Zerotoprod\Ratify\Selectors\In;
use Zerotoprod\Ratify\Selectors\Not;
use Zerotoprod\Ratify\Selectors\OfKind;
use Zerotoprod\Ratify\Source;
use Zerotoprod\Ratify\Subject;
use Zerotoprod\Ratify\UnreadableFile;
use Zerotoprod\Ratify\WhenUsing;

it('refuses what a definition shows by itself', function (array $define, string ...$mistakes) {
    // @phpstan-ignore argument.type (a data set has lists)
    expect(mistakesOf(fn () => anything($define)))->toBe($mistakes);
})->with([
    'a folder outside source' => [[new ClassesIn('Acmee\Rules', must: new BeFinal)], 'Acmee\Rules is in none of `namespaces`: Acme.'],
    'a star' => [[new ClassesIn('Acme\*', must: new BeFinal)], 'A ClassesIn is for Acme\*, which has a * or $. Write <Name> for one segment.'],
    'a name twice' => [[new ClassesIn('Acme\<A>\<A>', must: new BeFinal)], 'A ClassesIn is for Acme\<A>\<A>, which has a <Name> twice.'],
    'no folder' => [[new ClassesIn([], must: new BeFinal)], 'A ClassesIn names no folder.'],
    'a ClassesIn that says nothing' => [[new ClassesIn('Acme')], 'The ClassesIn of Acme asks nothing and switches nothing off.'],
    'an empty reason of a ClassesIn' => [[new ClassesIn('Acme', must: new BeFinal, because: '')], 'The ClassesIn of Acme has an empty reason. Leave it out when there is none.'],
    'two of one slot' => [[new ClassesIn('Acme', must: [new HaveSuffix('A'), new HaveSuffix('B')])], 'The ClassesIn of Acme has two of haveSuffix.'],
    'a name that the folder does not have' => [[new ClassesIn('Acme\<A>', must: new HaveSuffix('<B>'))], 'The ClassesIn of Acme\<A> expects <B>, which its folder does not have.'],
    'a name that one of several folders does not have' => [[new ClassesIn(['Acme\<A>', 'Acme\Rules'], must: new HaveSuffix('<A>'))], 'The ClassesIn of Acme\Rules expects <A>, which its folder does not have.'],
    'an empty value' => [[new ClassesIn('Acme', must: [new HaveSuffix(''), new HaveMethods([])])], 'Acme.haveSuffix expects haveSuffix of nothing. Its value is empty.', 'Acme.haveMethods expects haveMethods of nothing. Its value is empty.'],
    'need not, without a reason' => [[new ClassesIn('Acme', needNot: BeFinal::class)], 'The `needNot` of Acme does not say why.'],
    'need not, with an empty reason' => [[new ClassesIn('Acme', must: new BeReadonly, needNot: [BeFinal::class => ''])], 'The `needNot` of Acme does not say why.'],
    'need not, with an empty reason of all of it' => [[new ClassesIn('Acme', needNot: BeFinal::class, because: '')], 'The ClassesIn of Acme has an empty reason. Leave it out when there is none.'],
    'an Except where an Exempt is meant' => [[new Except(OpenRule::class, from: BeFinal::class, because: 'So.')], 'the definition may not bring '.Except::class.'. It goes in the `except` of a ClassesIn. For who is let off everywhere there is Exempt.'],
    'an Exempt in the order of an Exemption' => [[new ClassesIn('Acme', must: new BeFinal), new Exempt(BeFinal::class, 'src', 'So.')], 'An Exempt is from src, which is not an EveryClass, and is a rule of none of the tools: anything. Who is exempt comes first, and then from what.'],
    'need not, what it asks' => [[new ClassesIn('Acme', must: new BeFinal, needNot: [BeFinal::class => 'So.'])], 'The ClassesIn of Acme has beFinal in both `must` and `needNot`.'],
    // @phpstan-ignore argument.type (which is what is refused)
    'need not, what is no expectation' => [[new ClassesIn('Acme', must: new BeFinal, needNot: [OpenRule::class => 'So.'])], 'The `needNot` of Acme names Acme\Rules\OpenRule, which is not an expectation.'],
    'a type of no method' => [[new ClassesIn('Acme', must: new HaveReturnType('int', on: []))], 'Acme.haveReturnType expects haveReturnType of nothing. Its value is empty.'],
    'except without a reason, of nothing' => [[new ClassesIn('Acme', must: new BeFinal, except: new Except([], because: ''))], 'The `except` of Acme does not say why.', 'The `except` of Acme names no class.'],
    'except with an unknown name' => [[new ClassesIn('Acme', must: new BeFinal, except: new Except('Acme\<A>', because: 'So.'))], 'The `except` of Acme names <A>, which its folder does not have.'],
    'except from what it does not have' => [[new ClassesIn('Acme', must: new BeFinal, except: new Except(OpenRule::class, from: HaveSuffix::class, because: 'So.'))], 'The `except` of Acme is from haveSuffix, which the ClassesIn does not have.'],
    'two shapes for the same folders' => [[new ClassesIn('Acme\<A>', must: new BeFinal), new ClassesIn('Acme\<B>', must: new BeReadonly)], 'Two ClassesIn stand for the same folders: Acme\<A> and Acme\<B>. Write them as one.'],
    'two shapes for the same folders in one list' => [[new ClassesIn(['Acme\<A>', 'Acme\<B>'], must: new BeFinal)], 'Two ClassesIn stand for the same folders: Acme\<A> and Acme\<B>. Write them as one.'],
    'a rule without a name, a reason or an expectation' => [[new EveryClass(new In('Acme'), must: [], because: '', name: '')], 'An EveryClass has no name.', 'An EveryClass does not say why.', 'An EveryClass expects nothing.'],
    'a rule by nothing' => [[new EveryClass(new Not(new AllOf(new In('Acme'), new In)), must: new BeFinal, because: 'So.', name: 'a')], 'a selects by something that is empty: {"not":{"allOf":[{"in":["Acme"]},{"in":[]}]}}.'],
    'a rule by no kind, or no selector' => [[new EveryClass(new OfKind, must: new BeFinal, because: 'So.', name: 'a'), new EveryClass(new AllOf, must: new BeFinal, because: 'So.', name: 'b')], 'a selects by something that is empty: {"kind":[]}.', 'b selects by something that is empty: {"allOf":[]}.'],
    'a rule with a name that is not captured' => [[new EveryClass(new In('Acme\<A>'), must: new HaveSuffix('<A><B>'), because: 'So.', name: 'a')], 'a expects <B>, which what it selects does not capture.'],
    'a rule with the name of a ClassesIn' => [[new ClassesIn('Acme', must: new BeFinal), new EveryClass(new In('Acme'), must: new BeFinal, because: 'So.', name: 'Acme.beFinal')], 'Acme.beFinal is the name of what a ClassesIn asks. Give the EveryClass another.'],
    'two rules of one name' => [[new EveryClass(new In('Acme'), must: new BeFinal, because: 'So.', name: 'a'), new EveryClass(new In('Acme\Rules'), must: new BeFinal, because: 'So.', name: 'a')], 'Zerotoprod\Ratify\EveryClass a is given by the definition. They differ, and must agree.'],
    'a CodeLivesIn of nothing' => [[new CodeLivesIn([])], 'A CodeLivesIn names no folder.'],
    'a CodeLivesIn outside, and twice' => [[new CodeLivesIn(['Other', 'Acme\<A>']), new CodeLivesIn('Acme\<B>', eachContaining: '<C>')], 'Other is in none of `namespaces`: Acme.', 'Acme\<B> is covered twice.', 'The CodeLivesIn of Acme\<B> names <C>, which the folder does not have.'],
    'an exemption that says nothing' => [[new Exempt([], from: [], because: '')], 'An Exempt is from nothing.', 'The exemption of nothing does not say who.', 'The exemption of nothing does not say why.'],
    'an exemption of what no ClassesIn asks' => [[new EveryClass(new In('Acme'), must: new BeFinal, because: 'So.', name: 'a'), new Exempt('src', from: BeFinal::class, because: 'So.')], 'An Exempt is from '.BeFinal::class.', which no ClassesIn asks. What an EveryClass asks is exempt by its name: a.'],
    'an exemption by the name of a ClassesIn' => [[new ClassesIn('Acme', must: new BeFinal), new Exempt('src', from: 'Acme.beFinal', because: 'So.')], 'An Exempt is from Acme.beFinal, which a ClassesIn asks. Name '.BeFinal::class.', as another folder may come to ask it.'],
    'an exemption of an unknown rule' => [[new Exempt('src', from: 'checker.strcit', because: 'So.')], 'An Exempt is from checker.strcit, which is not an EveryClass, and is a rule of none of the tools: anything.'],
    'what no tool reads' => [[new FormatterRule('a')], FormatterRule::class.' a, given by the definition, is read by none of the tools: anything.'],
    'two tools of one name' => [[new Formatter(name: 'anything')], Anything::class.' and '.Formatter::class.' are both named anything.'],
    'one tool twice' => [[new Anything(path: 'src')], Anything::class.' anything is given by the definition. They differ, and must agree.'],
    // @phpstan-ignore argument.type (which is what is refused)
    'the class of an expectation' => [[new ClassesIn('Acme', must: [BeFinal::class, 5]), new EveryClass(new In('Acme'), must: BeFinal::class, because: 'So.', name: 'a')], 'The ClassesIn of Acme expects '.BeFinal::class.', which is not an expectation. Write `new` before it.', 'The ClassesIn of Acme expects int, which is not an expectation.', 'a expects '.BeFinal::class.', which is not an expectation. Write `new` before it.'],
    'a kind that has no backing' => [[new ClassesIn('Acme', must: new BeOfKind(Kind::Class_, 'string'))], 'Acme.beOfKind expects class backed by string, which nothing can be. Only an enum is backed, by string or int.'],
    'a backing that there is not' => [[new ClassesIn('Acme', must: new BeOfKind(Kind::Enum, 'bool'))], 'Acme.beOfKind expects enum backed by bool, which nothing can be. Only an enum is backed, by string or int.'],
    // @phpstan-ignore argument.type (which is what is refused)
    'a tool of what is no expectation, or by an absolute path' => [[new ExternalTool('b', ['MayUze'], ['/project/src'], ['C:\\old'])], 'The tool b checks MayUze, which is not an expectation.', 'The tool b looks in /project/src. Give it from the root.', 'The tool b looks in C:\\old. Give it from the root.'],
    'an exemption of what nothing asks' => [[new Exempt('src', from: BeFinal::class, because: 'So.')], 'An Exempt is from '.BeFinal::class.', which no ClassesIn asks. No EveryClass asks it either.'],
    // @phpstan-ignore argument.type (which is what is refused)
    'a WhenUsing that returns no list' => [[new Bundle([new WhenUsing(Anything::class, fn (): string => 'a')])], Bundle::class.' has a WhenUsing that returns string, and not a list.'],
    // @phpstan-ignore argument.type (which is what is refused)
    'a preset that is left out' => [[new Bundle([new Bundle]), new Omit(Bundle::class, 'a', 'So.')], 'The Omit of '.Bundle::class.' a, by the definition, is of a preset, which cannot be left out as a whole. Name what it brings.'],
    'a WhenUsing that no preset has' => [[new WhenUsing(Formatter::class, fn (): array => [])], 'the definition may not bring '.WhenUsing::class.'.'],
]);

it('says what to write in place of what a ClassesIn does not take', function () {
    $mistake = 'The `needNot` of Acme has a value of '.BeFinal::class.'. Name the class: '.BeFinal::class.'::class.';
    $of = fn (string $folder): string => 'The `needNot` of '.$folder.' has a value of '.BeFinal::class.'. Name the class: '.BeFinal::class.'::class.';
    $exceptOf = fn (string $folder): string => 'The `except` of '.$folder.' has '.Exempt::class.', and takes an Except.';

    expect(mistakesOf(fn () => anything([new ClassesIn('Acme', needNot: new BeFinal, because: 'So.')])))->toBe([$mistake])
        // @phpstan-ignore argument.type (which is what is refused)
        ->and(mistakesOf(fn () => anything([new ClassesIn('Acme', needNot: [new BeFinal], because: 'So.')])))->toBe([$mistake])
        ->and(mistakesOf(fn () => anything([new ClassesIn(['Acme', 'Acme\Rules'], needNot: new BeFinal, because: 'So.')])))->toBe([$of('Acme')])
        // It has all that an Except has, and would be taken for one.
        // @phpstan-ignore argument.type (which is what is refused)
        ->and(mistakesOf(fn () => anything([new ClassesIn('Acme', must: new BeFinal, except: [new Exempt(OpenRule::class, from: BeFinal::class, because: 'So.')])])))->toBe(['The `except` of Acme has '.Exempt::class.', and takes an Except.'])
        // @phpstan-ignore argument.type (which is what is refused)
        ->and(mistakesOf(fn () => anything([new ClassesIn(['Acme', 'Acme\Rules'], must: new BeFinal, except: [new Exempt(OpenRule::class, from: BeFinal::class, because: 'So.')])])))->toBe([$exceptOf('Acme')])
        // @phpstan-ignore argument.type (which is what is refused)
        ->and(mistakesOf(fn () => anything([new ClassesIn('Acme', must: new BeFinal, except: new Except(OpenRule::class, from: 'Gone', because: 'So.'))])))->toBe(['The `except` of Acme names Gone, which is not an expectation.']);
});

it('says all the mistakes at once, and refuses', function () {
    $make = fn () => new Ratify(project(), [
        new ClassesIn('Acmee\Rules', must: new BeFinal),
        new EveryClass(new In('Acme'), must: new HaveSuffix('Handler'), because: '', name: 'handlers'),
        new Exempt('src', from: 'checker.strcit', because: 'So.'),
        new StyleChecker(['src']),
    ], ['Acme' => 'src']);

    expect(mistakesOf($make))->toHaveCount(3)
        ->and($make)->toThrow(InvalidDefinition::class, "Acmee\\Rules is in none of `namespaces`: Acme.\nhandlers does not say why.\nAn Exempt is from checker.strcit");
});

it('refuses what no tool checks', function () {
    expect(mistakesOf(fn () => definition([new StyleChecker(['src']), new ClassesIn('Acme', must: new UseOnly('Acme')), new EveryClass(new In('Acme'), must: new UseOnly('Acme'), because: 'So.', name: 'a')])))->toBe([
        'No tool checks that Acme.useOnly expects '.UseOnly::class.'.',
        'No tool checks that a expects '.UseOnly::class.'.',
    ])
        ->and(mistakesOf(fn () => definition([new DependencyChecker(['src']), new ClassesIn('Acme', must: new UseOnly([]))])))->toBeEmpty()
        ->and(mistakesOf(fn () => definition([new ExternalTool('depcheck', [UseOnly::class], ['src']), new ClassesIn('Acme', must: new UseOnly('Acme'))])))->toBeEmpty();
});

it('refuses a rule with the name of a rule of a tool', function () {
    expect(mistakesOf(fn () => definition([new StyleChecker(['src']), new CheckerRule('sealed'), new EveryClass(new In('Acme'), must: new BeFinal, because: 'So.', name: 'sealed')])))
        ->toBe(['sealed is the name of a rule of checker too, so that an exemption could mean either.']);
});

it('refuses two of one name in the JSON', function () {
    $Expectation = new readonly class implements Expectation
    {
        use HoldsValue;

        public static function name(): string
        {
            return 'beFinal';
        }

        public static function appliesTo(): null
        {
            return null;
        }
    };

    expect(mistakesOf(fn () => anything([new ClassesIn('Acme', must: $Expectation)]))[0])->toStartWith(BeFinal::class.' and ')->toContain('have one name()')
        ->and(mistakesOf(fn () => anything([new EveryClass(new In('Acme'), must: $Expectation, because: 'So.', name: 'a')]))[0])->toContain('have one name()')
        ->and($Expectation->contradicts($Expectation))->toBeFalse();
});

it('refuses a source or a place that is none', function (?array $source, array $planted, string $mistake) {
    // @phpstan-ignore argument.type (a data set has lists)
    expect(mistakesOf(fn () => new Ratify(project(), [], $source, $planted)))->toBe([$mistake]);
})->with([
    'none' => [[], [], "`namespaces` is empty. Say where the classes are, as in ['Acme' => 'src']."],
    'none in composer.json' => [null, [], "`namespaces` is empty. Say where the classes are, as in ['Acme' => 'src']."],
    'no namespace' => [['Acme-One' => 'src'], [], '`namespaces` has "Acme-One", which is not a namespace.'],
    'outside the root' => [['Acme' => '../src'], [], '`namespaces` has ../src, which is not in the root.'],
    'an empty place' => [['Acme' => 'src'], [''], '`skipping` has an empty path.'],
]);

it('takes source from composer.json, without what is for development', function () {
    $root = folderWith(['composer.json' => '{"autoload": {"psr-4": {"Acme\\\\": "src/", "": "lib", "Two\\\\": ["a", "b"]}}, "autoload-dev": {"psr-4": {"Tests\\\\": "tests/"}}}']);

    expect(new Ratify($root, [])->Source->roots)->toBe(['Acme' => 'src']);
});

it('finds a class by the longest namespace, and a file by the longest folder', function () {
    $Source = new Source(project(), ['Acme\\' => './src/', 'Acme\Tests' => 'tests', 'Acme\Old' => 'src/Legacy', 'Root' => '']);

    expect($Source->pathOf(OpenRule::class))->toBe('src/Rules/OpenRule')
        ->and($Source->pathOf('Acme\Tests\One'))->toBe('tests/One')
        ->and($Source->pathOf('Acme'))->toBe('src')
        ->and($Source->pathOf('Acmes\One'))->toBeNull()
        ->and($Source->classOf('src/Rules/OpenRule.php'))->toBe(OpenRule::class)
        ->and($Source->classOf('src/Legacy/One.php'))->toBe('Acme\Old\One')
        ->and($Source->classOf('src'))->toBe('Acme')
        ->and($Source->classOf('run.php'))->toBe('Root\run')
        ->and(new Source(project(), ['Acme' => 'src'])->classOf('srcs/One.php'))->toBeNull()
        ->and(new Source(project(), ['Acme' => 'src', 'Gone' => 'gone', 'Rules' => 'src/Rules'])->files())->toHaveCount(6);
});

it('finds the paths of a folder pattern, and says when all roots have to be read', function () {
    $root = folderWith([
        'src/Rules/One.php' => '<?php',
        'src/Rules/Deep/Two.php' => '<?php',
        'tests/Unit/Three.php' => '<?php',
        'fileRoot.php' => '<?php',
    ]);
    $Source = new Source($root, ['Acme' => 'src', 'Acme\Tests' => 'tests', 'Acme\File' => 'fileRoot.php', 'Missing' => 'missing']);

    expect($Source->pathsForFolder('Acme\Rules'))->toBe(['src/Rules'])
        ->and($Source->pathsForFolder('Missing\Rules'))->toBe([])
        ->and($Source->pathsForFolder('Acme\Rules\<Name>'))->toBe(['src/Rules'])
        ->and($Source->pathsForFolder('Acme\Rules\Rul<Name>'))->toBe(['src/Rules'])
        ->and($Source->pathsForFolder('Acme\Rules\Deep'))->toBe(['src/Rules/Deep'])
        ->and($Source->pathsForFolder('Acme\Rules\Deep\<Name>'))->toBe(['src/Rules/Deep'])
        ->and($Source->pathsForFolder('Acme\misspelled'))->toBe([])
        ->and($Source->pathsForFolder('Acme\Tests'))->toBe(['tests'])
        ->and($Source->pathsForFolder('Acme\File'))->toBe([])
        ->and($Source->pathsForFolder('Acme'))->toBe(['src', 'tests'])
        ->and($Source->pathsForFolder('Other\Rules'))->toBeNull()
        ->and($Source->pathsForFolder('<Name>'))->toBeNull();
});

it('reads no file when it is made', function () {
    $Ratify = anything([new ClassesIn('Acme\Rulez', must: new BeFinal), new EveryClass(new In('Acme'), must: new BeFinal, because: 'So.', name: 'a')], folderWith(['src/Broken.php' => '<?php class {']));

    expect($Ratify->printed(withChecks: false)['checks'])->toBeNull()
        ->and(fn () => $Ratify->problems())->toThrow(UnreadableFile::class);
});

it('gives the one tool of a class, and what was given of a type', function () {
    $Ratify = anything([new Formatter, new Formatter(name: 'other'), new CheckerRule('b'), new CheckerRule('a'), new CheckerRule('a')]);

    expect($Ratify->tool(Anything::class))->toEqual(new Anything)
        ->and($Ratify->all(CheckerRule::class))->toEqual([new CheckerRule('a'), new CheckerRule('b')])
        ->and(fn () => $Ratify->tool(StyleChecker::class))->toThrow(InvalidArgumentException::class, 'is not one of the tools')
        ->and(fn () => $Ratify->tool(Formatter::class))->toThrow(InvalidArgumentException::class, 'There are several of '.Formatter::class.': formatter, other. Say which is meant with `named`.')
        ->and($Ratify->tool(Formatter::class, named: 'other')->key())->toBe('other')
        ->and(fn () => $Ratify->tool(Formatter::class, named: 'gone'))->toThrow(InvalidArgumentException::class, Formatter::class.' gone is not one of the tools.');
});

it('refuses two tools that write one file and differ', function () {
    expect(anything([new Formatter(['a']), new Formatter(['a'], 'other')])->files())->toBe(['formatter.json' => '["a"]'])
        ->and(fn () => anything([new Formatter(['a']), new Formatter(['b'], 'other')])->files())->toThrow(InvalidDefinition::class, 'formatter and other both write formatter.json, and differ.');
});

it('refuses a file that is not in the root', function (string $path) {
    expect(fn () => anything([new Formatter(path: $path)])->files())->toThrow(InvalidDefinition::class, "formatter writes \"$path\", which is not in the root.");
})->with(['../up.json', '/tmp/up.json', 'a/../../up.json', 'a\\..\\up.json', '']);

it('refuses a file that returns no definition', function () {
    expect(fn () => Ratify::load(folderWith(['a.php' => '<?php return 1;']).'/a.php'))->toThrow(InvalidArgumentException::class, 'does not return a Ratify');
});

it('merges files that are each a whole definition', function () {
    $root = folderWith([
        'a.php' => "<?php return new \\Zerotoprod\\Ratify\\Ratify(__DIR__, [new \\Tests\\Fixtures\\Anything, new \\Tests\\Fixtures\\Formatter(['a'])], ['Acme' => 'src'], ['lib']);",
        'b.php' => "<?php return new \\Zerotoprod\\Ratify\\Ratify(__DIR__, [new \\Tests\\Fixtures\\Anything], ['Tests' => 'tests'], ['gen']);",
    ]);
    $Ratify = Ratify::load(["$root/a.php", "$root/b.php"]);

    expect($Ratify->Source->roots)->toBe(['Acme' => 'src', 'Tests' => 'tests'])
        ->and($Ratify->skipping)->toBe(['lib', 'gen'])
        ->and($Ratify->all(Anything::class))->toHaveCount(1)
        ->and($Ratify->all(Formatter::class))->toHaveCount(1);
});

it('refuses files that say one thing two ways', function () {
    $root = folderWith([
        'a.php' => "<?php return new \\Zerotoprod\\Ratify\\Ratify(__DIR__, [new \\Tests\\Fixtures\\Anything, new \\Tests\\Fixtures\\Formatter([], 'formatter', 'one.json')], ['Acme' => 'src']);",
        'b.php' => "<?php return new \\Zerotoprod\\Ratify\\Ratify(__DIR__, [new \\Tests\\Fixtures\\Anything, new \\Tests\\Fixtures\\Formatter([], 'formatter', 'two.json')], ['Acme' => 'src']);",
        'c.php' => "<?php return new \\Zerotoprod\\Ratify\\Ratify(__DIR__, [new \\Tests\\Fixtures\\Anything], ['Acme' => 'lib']);",
    ]);

    expect(fn () => Ratify::load(["$root/a.php", "$root/b.php"]))->toThrow(InvalidDefinition::class, 'They differ, and must agree')
        ->and(fn () => Ratify::load(["$root/a.php", "$root/c.php"]))->toThrow(InvalidArgumentException::class, 'The files put Acme in src and in lib.');
});

it('takes one file in a list as that file, and refuses two roots or none', function () {
    $root = folderWith([
        'a/ratify.php' => "<?php return new \\Zerotoprod\\Ratify\\Ratify(__DIR__, [new \\Tests\\Fixtures\\Anything], ['Acme' => 'src']);",
        'b/ratify.php' => "<?php return new \\Zerotoprod\\Ratify\\Ratify(__DIR__, [new \\Tests\\Fixtures\\Anything], ['Acme' => 'src']);",
    ]);

    expect(fn () => Ratify::load(["$root/a/ratify.php", "$root/b/ratify.php"]))->toThrow(InvalidArgumentException::class, 'The files are for two roots')
        ->and(Ratify::load(["$root/a/ratify.php"])->fingerprint())->toBe(Ratify::load("$root/a/ratify.php")->fingerprint())
        ->and(fn () => Ratify::load([]))->toThrow(InvalidArgumentException::class, 'No file is given to load.');
});

it('takes a case wherever a folder is', function () {
    $Ratify = anything([
        new ClassesIn(Layer::calls, must: new UseOnly([Layer::calls, Layer::rules])),
        new CodeLivesIn([Layer::rules, Layer::calls, 'Acme']),
        new Exempt(Layer::rules, from: UseOnly::class, because: 'So.', mayChangeNothing: true),
    ]);

    expect(askedOf($Ratify, ListCall::class))->toBe(['Acme\Integrations\<System>\Read.useOnly' => ['useOnly' => ['Acme\Integrations\Google\Read', 'Acme\Rules']]])
        ->and(problemsOf($Ratify))->toBeEmpty()
        ->and(new Bundle)->define()->toBe([]);
});

it('refuses a selector of a setting that is empty, and two with one name()', function () {
    expect(mistakesOf(fn () => definition([new SettingReader, new Selecting(new AnyOf)])))
        ->toBe(['pure selects by something that is empty: {"anyOf":[]}.']);

    $In = new class implements Selector
    {
        use HoldsData;

        public static function name(): string
        {
            return 'in';
        }

        public function captures(): array
        {
            return [];
        }

        public function match(Subject $Subject): ?array
        {
            return null;
        }
    };

    expect(mistakesOf(fn () => definition([new SettingReader, new Selecting($In)])))->toHaveCount(1);
});

it('says where a name is', function () {
    $root = folderWith([
        'src/Orders.php' => '<?php namespace Acme; final class Orders {}',
        'src/Orders/Place.php' => '<?php namespace Acme\Orders; final class Place {}',
        'routes/web.php' => '<?php',
        '.hidden/One.php' => '<?php',
    ]);
    $Ratify = new Ratify($root, [], ['Acme' => 'src'], ['src/Orders/*.php']);

    expect($Ratify->pathsOf('\Acme\Orders'))->toBe(['src/Orders', 'src/Orders.php'])
        ->and($Ratify->pathsOf(Layer::rules))->toBeEmpty()
        ->and($Ratify->pathsOf('Acme\<Module>\Place'))->toBe(['src/Orders/Place.php'])
        ->and($Ratify->pathsOf('Acme'))->toBe(['src'])
        ->and($Ratify->pathsOf('./routes/'))->toBe(['routes'])
        ->and($Ratify->pathsOf('*/web.php'))->toBe(['routes/web.php'])
        ->and($Ratify->pathsOf('*/One.php'))->toBeEmpty()
        ->and($Ratify->pathsOf('.hidden'))->toBe(['.hidden'])
        ->and($Ratify->pathsOf('gone'))->toBeEmpty()
        ->and($Ratify->skippedPaths())->toBe(['src/Orders/Place.php'])
        ->and($Ratify->Source->classOf('src/Orders'))->toBe('Acme\Orders');
});

it('refuses `**`, which means no more than *', function (array $define, array $skipping, string ...$mistakes) {
    // @phpstan-ignore argument.type (a data set has lists)
    $of = mistakesOf(fn () => definition([new SettingReader, new Anything, ...$define], planted: array_values(array_filter($skipping, is_string(...)))));

    expect($of)->toBe(array_map(fn (string $mistake): string => "$mistake ** means no more than *. Write a * for each part of the name.", array_values($mistakes)));
})->with([
    'skipping' => [[], ['src/**'], '`skipping` has src/**.'],
    'an exemption' => [[new EveryClass(new In('Acme'), must: new BeFinal, because: 'So.', name: 'a'), new Exempt('Acme\**\Read', from: 'a', because: 'So.')], [], 'The exemption of a has Acme\**\Read.'],
    'an except, and two expectations of a ClassesIn' => [
        [new ClassesIn('Acme', must: [new NotUse('Acme\**\Read'), new HaveParameterAttributes(['Acme\**\Write' => 'Config'])], except: new Except('Acme\**\Rules', because: 'So.'))],
        [],
        'The ClassesIn of Acme has Acme\**\Read.',
        'The ClassesIn of Acme has Acme\**\Write.',
        'The `except` of Acme has Acme\**\Rules.',
    ],
    'a selector inside a Not, and an expectation of an EveryClass' => [
        [new EveryClass(new Not(new In('Acme\**')), must: new UseOnly('Acme\**'), because: 'So.', name: 'a')],
        [],
        'a has Acme\**.',
    ],
    'the places of a setting' => [[new Placing(['routes/**'])], [], 'placing has routes/**.'],
    'the selectors of a setting' => [[new Selecting(new AnyOf(new In('Acme\**')))], [], 'pure has Acme\**.'],
]);

it('leaves `**` to an expectation of a project of its own', function () {
    $Expectation = new class('Acme\**') implements Expectation
    {
        use HoldsValue;

        public function __construct(public string $value) {}

        public static function name(): string
        {
            return 'acme.matches';
        }

        public static function appliesTo(): array
        {
            return [Kind::Class_];
        }
    };

    expect(mistakesOf(fn () => anything([new ClassesIn('Acme', must: $Expectation)])))->toBeEmpty();
});
