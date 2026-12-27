<?php

use Acme\Integrations\Google\Read\ListCall;
use Acme\Rules\OpenRule;
use Tests\Fixtures\Anything;
use Tests\Fixtures\Bundle;
use Tests\Fixtures\Checker;
use Tests\Fixtures\CheckerRule;
use Tests\Fixtures\DependencyChecker;
use Tests\Fixtures\Formatter;
use Tests\Fixtures\FormatterRule;
use Tests\Fixtures\Layer;
use Zerotoprod\Ratify\Covers;
use Zerotoprod\Ratify\Except;
use Zerotoprod\Ratify\Exemption;
use Zerotoprod\Ratify\Expectation;
use Zerotoprod\Ratify\Expectations\HasMethods;
use Zerotoprod\Ratify\Expectations\HasSuffix;
use Zerotoprod\Ratify\Expectations\HoldsValue;
use Zerotoprod\Ratify\Expectations\IsFinal;
use Zerotoprod\Ratify\Expectations\IsKind;
use Zerotoprod\Ratify\Expectations\IsReadonly;
use Zerotoprod\Ratify\Expectations\MayUse;
use Zerotoprod\Ratify\Expectations\Returns;
use Zerotoprod\Ratify\ExternalTool;
use Zerotoprod\Ratify\ForTool;
use Zerotoprod\Ratify\InvalidDefinition;
use Zerotoprod\Ratify\Kind;
use Zerotoprod\Ratify\Omit;
use Zerotoprod\Ratify\Ratify;
use Zerotoprod\Ratify\Rule;
use Zerotoprod\Ratify\Selectors\AllOf;
use Zerotoprod\Ratify\Selectors\In;
use Zerotoprod\Ratify\Selectors\Not;
use Zerotoprod\Ratify\Selectors\OfKind;
use Zerotoprod\Ratify\Shape;
use Zerotoprod\Ratify\Source;
use Zerotoprod\Ratify\UnreadableFile;
use Zerotoprod\Ratify\Without;

it('refuses what a definition shows by itself', function (array $define, string ...$mistakes) {
    // @phpstan-ignore argument.type (a data set has lists)
    expect(mistakesOf(fn () => anything($define)))->toBe($mistakes);
})->with([
    'a folder outside source' => [[new Shape('Acmee\Rules', new IsFinal)], 'Acmee\Rules is in none of the namespaces of source: Acme.'],
    'a star' => [[new Shape('Acme\*', new IsFinal)], 'A Shape is for Acme\*, which has a * or $. Write <Name> for one segment.'],
    'a name twice' => [[new Shape('Acme\<A>\<A>', new IsFinal)], 'A Shape is for Acme\<A>\<A>, which has a <Name> twice.'],
    'a shape that says nothing' => [[new Shape('Acme')], 'The shape of Acme asks nothing and switches nothing off.'],
    'an empty reason of a shape' => [[new Shape('Acme', new IsFinal, because: '')], 'The shape of Acme has an empty reason. Leave it out when there is none.'],
    'two of one slot' => [[new Shape('Acme', [new HasSuffix('A'), new HasSuffix('B')])], 'The shape of Acme has two of hasSuffix.'],
    'a name that the folder does not have' => [[new Shape('Acme\<A>', new HasSuffix('<B>'))], 'The shape of Acme\<A> expects <B>, which its folder does not have.'],
    'an empty value' => [[new Shape('Acme', [new HasSuffix(''), new HasMethods([])])], 'Acme.hasSuffix expects hasSuffix of nothing. Its value is empty.', 'Acme.hasMethods expects hasMethods of nothing. Its value is empty.'],
    'without a reason' => [[new Shape('Acme', without: new Without(IsFinal::class, ''))], 'The `without` of Acme does not say why.'],
    'without anything' => [[new Shape('Acme', new IsFinal, without: new Without([], 'So.'))], 'The `without` of Acme names nothing.'],
    'without what it asks' => [[new Shape('Acme', new IsFinal, without: new Without(IsFinal::class, 'So.'))], 'The shape of Acme both asks isFinal and is without it.'],
    // @phpstan-ignore argument.type (which is what is refused)
    'without what is no expectation' => [[new Shape('Acme', new IsFinal, without: new Without(OpenRule::class, 'So.'))], 'The `without` of Acme names Acme\Rules\OpenRule, which is not an expectation.'],
    'a type of no method' => [[new Shape('Acme', new Returns('int', of: []))], 'Acme.returns expects returns of nothing. Its value is empty.'],
    'except without a reason, of nothing' => [[new Shape('Acme', new IsFinal, except: new Except([], ''))], 'The `except` of Acme does not say why.', 'The `except` of Acme names no class.'],
    'except with an unknown name' => [[new Shape('Acme', new IsFinal, except: new Except('Acme\<A>', 'So.'))], 'The `except` of Acme names <A>, which its folder does not have.'],
    'except from what it does not have' => [[new Shape('Acme', new IsFinal, except: new Except(OpenRule::class, 'So.', of: HasSuffix::class))], 'The `except` of Acme is of hasSuffix, which the shape does not have.'],
    'two shapes for the same folders' => [[new Shape('Acme\<A>', new IsFinal), new Shape('Acme\<B>', new IsReadonly)], 'Two shapes stand for the same folders: Acme\<A> and Acme\<B>. Write them as one.'],
    'a rule without a name, a reason or an expectation' => [[new Rule('', 'Acme', [], '')], 'A Rule has no name.', 'A Rule does not say why.', 'A Rule expects nothing.'],
    'a rule by nothing' => [[new Rule('a', new Not(new AllOf(new In('Acme'), new In)), new IsFinal, 'So.')], 'a selects by something that is empty: {"not":{"allOf":[{"in":["Acme"]},{"in":[]}]}}.'],
    'a rule by no kind, or no selector' => [[new Rule('a', new OfKind, new IsFinal, 'So.'), new Rule('b', new AllOf, new IsFinal, 'So.')], 'a selects by something that is empty: {"kind":[]}.', 'b selects by something that is empty: {"allOf":[]}.'],
    'a rule with a name that is not captured' => [[new Rule('a', 'Acme\<A>', new HasSuffix('<A><B>'), 'So.')], 'a expects <B>, which what it selects does not capture.'],
    'a rule with the name of a shape' => [[new Shape('Acme', new IsFinal), new Rule('Acme.isFinal', 'Acme', new IsFinal, 'So.')], 'Acme.isFinal is the name of what a shape asks. Give the Rule another.'],
    'two rules of one name' => [[new Rule('a', 'Acme', new IsFinal, 'So.'), new Rule('a', 'Acme\Rules', new IsFinal, 'So.')], 'Zerotoprod\Ratify\Rule a is given by the definition. They differ, and must agree.'],
    'a Covers of nothing' => [[new Covers([])], 'A Covers names no folder.'],
    'a Covers outside, and twice' => [[new Covers(['Other', 'Acme\<A>']), new Covers('Acme\<B>', classes: '<C>')], 'Other is in none of the namespaces of source: Acme.', 'Acme\<B> is covered twice.', 'The Covers of Acme\<B> names <C>, which the folder does not have.'],
    'an exemption that says nothing' => [[new Exemption([], [], '')], 'An Exemption names no rule.', 'The exemption of nothing does not say where.', 'The exemption of nothing does not say why.'],
    'an exemption of what no shape asks' => [[new Rule('a', 'Acme', new IsFinal, 'So.'), new Exemption(IsFinal::class, 'src', 'So.')], 'exemptions names '.IsFinal::class.', which no shape asks. What a Rule asks is exempt by its name: a.'],
    'an exemption by the name of a shape' => [[new Shape('Acme', new IsFinal), new Exemption('Acme.isFinal', 'src', 'So.')], 'exemptions names Acme.isFinal, which a shape asks. Name '.IsFinal::class.', as another folder may come to ask it.'],
    'an exemption of an unknown rule' => [[new Exemption('checker.strcit', 'src', 'So.')], 'exemptions names checker.strcit, which is not a Rule, and is a rule of none of the tools: anything.'],
    'what no tool reads' => [[new FormatterRule('a')], FormatterRule::class.' a, given by the definition, is read by none of the tools: anything.'],
    'two tools of one name' => [[new Formatter(name: 'anything')], Anything::class.' and '.Formatter::class.' are both named anything.'],
    'one tool twice' => [[new Anything(path: 'src')], Anything::class.' anything is given by the definition. They differ, and must agree.'],
    // @phpstan-ignore argument.type (which is what is refused)
    'the class of an expectation' => [[new Shape('Acme', [IsFinal::class, 5]), new Rule('a', 'Acme', IsFinal::class, 'So.')], 'The shape of Acme expects '.IsFinal::class.', which is not an expectation. Write `new` before it.', 'The shape of Acme expects int, which is not an expectation.', 'a expects '.IsFinal::class.', which is not an expectation. Write `new` before it.'],
    'a kind that has no backing' => [[new Shape('Acme', new IsKind(Kind::Class_, 'string'))], 'Acme.isKind expects class backed by string, which nothing can be. Only an enum is backed, by string or int.'],
    'a backing that there is not' => [[new Shape('Acme', new IsKind(Kind::Enum, 'bool'))], 'Acme.isKind expects enum backed by bool, which nothing can be. Only an enum is backed, by string or int.'],
    // @phpstan-ignore argument.type (which is what is refused)
    'a tool of what is no expectation, or by an absolute path' => [[new ExternalTool('b', ['MayUze'], ['/project/src'], ['C:\\old'])], 'The tool b supports MayUze, which is not an expectation.', 'The tool b looks in /project/src. Give it from the root.', 'The tool b looks in C:\\old. Give it from the root.'],
    'an exemption of what nothing asks' => [[new Exemption(IsFinal::class, 'src', 'So.')], 'exemptions names '.IsFinal::class.', which no shape asks. No Rule asks it either.'],
    // @phpstan-ignore argument.type (which is what is refused)
    'a ForTool that returns no list' => [[new Bundle([new ForTool(Anything::class, fn (): string => 'a')])], Bundle::class.' has a ForTool that returns string, and not a list.'],
    // @phpstan-ignore argument.type (which is what is refused)
    'a preset that is left out' => [[new Bundle([new Bundle]), new Omit(Bundle::class, 'a', 'So.')], 'The Omit of '.Bundle::class.' a, by the definition, is of a preset, which cannot be left out as a whole. Name what it brings.'],
    'a ForTool that no preset has' => [[new ForTool(Formatter::class, fn (): array => [])], 'the definition may not bring '.ForTool::class.'.'],
]);

it('says all the mistakes at once, and refuses', function () {
    $make = fn () => new Ratify(project(), [
        new Shape('Acmee\Rules', new IsFinal),
        new Rule('handlers', 'Acme', new HasSuffix('Handler'), because: ''),
        new Exemption('checker.strcit', 'src', 'So.'),
        new Checker(['src']),
    ], ['Acme' => 'src']);

    expect(mistakesOf($make))->toHaveCount(3)
        ->and($make)->toThrow(InvalidDefinition::class, "Acmee\\Rules is in none of the namespaces of source: Acme.\nhandlers does not say why.\nexemptions names checker.strcit");
});

it('refuses what no tool checks', function () {
    expect(mistakesOf(fn () => definition([new Checker(['src']), new Shape('Acme', new MayUse('Acme')), new Rule('a', 'Acme', new MayUse('Acme'), 'So.')])))->toBe([
        'No tool checks that Acme.mayUse expects '.MayUse::class.'.',
        'No tool checks that a expects '.MayUse::class.'.',
    ])
        ->and(mistakesOf(fn () => definition([new DependencyChecker(['src']), new Shape('Acme', new MayUse([]))])))->toBeEmpty()
        ->and(mistakesOf(fn () => definition([new ExternalTool('depcheck', [MayUse::class], ['src']), new Shape('Acme', new MayUse('Acme'))])))->toBeEmpty();
});

it('refuses a rule with the name of a rule of a tool', function () {
    expect(mistakesOf(fn () => definition([new Checker(['src']), new CheckerRule('sealed'), new Rule('sealed', 'Acme', new IsFinal, 'So.')])))
        ->toBe(['sealed is the name of a rule of checker too, so that an exemption could mean either.']);
});

it('refuses two of one name in the JSON', function () {
    $Expectation = new readonly class implements Expectation
    {
        use HoldsValue;

        public static function name(): string
        {
            return 'isFinal';
        }

        public static function kinds(): null
        {
            return null;
        }
    };

    expect(mistakesOf(fn () => anything([new Shape('Acme', $Expectation)]))[0])->toStartWith(IsFinal::class.' and ')->toContain('have one name()')
        ->and(mistakesOf(fn () => anything([new Rule('a', 'Acme', $Expectation, 'So.')]))[0])->toContain('have one name()')
        ->and($Expectation->contradicts($Expectation))->toBeFalse();
});

it('refuses a source or a place that is none', function (?array $source, array $planted, string $mistake) {
    // @phpstan-ignore argument.type (a data set has lists)
    expect(mistakesOf(fn () => new Ratify(project(), [], $source, $planted)))->toBe([$mistake]);
})->with([
    'none' => [[], [], "source is empty. Say where the classes are, as in ['Acme' => 'src']."],
    'none in composer.json' => [null, [], "source is empty. Say where the classes are, as in ['Acme' => 'src']."],
    'no namespace' => [['Acme-One' => 'src'], [], 'source has "Acme-One", which is not a namespace.'],
    'outside the root' => [['Acme' => '../src'], [], 'source has ../src, which is not in the root.'],
    'an empty place' => [['Acme' => 'src'], [''], 'planted has an empty path.'],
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

it('reads no file when it is made', function () {
    $Ratify = anything([new Shape('Acme\Rulez', new IsFinal), new Rule('a', 'Acme', new IsFinal, 'So.')], folderWith(['src/Broken.php' => '<?php class {']));

    expect($Ratify->printed(withAsked: false)['asked'])->toBeNull()
        ->and(fn () => $Ratify->problems())->toThrow(UnreadableFile::class);
});

it('gives the one tool of a class, and what was given of a type', function () {
    $Ratify = anything([new Formatter, new Formatter(name: 'other'), new CheckerRule('b'), new CheckerRule('a'), new CheckerRule('a')]);

    expect($Ratify->tool(Anything::class))->toEqual(new Anything)
        ->and($Ratify->read(CheckerRule::class))->toEqual([new CheckerRule('a'), new CheckerRule('b')])
        ->and(fn () => $Ratify->tool(Checker::class))->toThrow(InvalidArgumentException::class, 'is not one of the tools')
        ->and(fn () => $Ratify->tool(Formatter::class))->toThrow(InvalidArgumentException::class, 'There are several of '.Formatter::class.': formatter, other.');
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

it('takes a case wherever a folder is', function () {
    $Ratify = anything([
        new Shape(Layer::calls, new MayUse([Layer::calls, Layer::rules])),
        new Covers([Layer::rules, Layer::calls, 'Acme']),
        new Exemption(MayUse::class, Layer::rules, 'So.', optional: true),
    ]);

    expect(askedOf($Ratify, ListCall::class))->toBe(['Acme\Integrations\<System>\Read.mayUse' => ['mayUse' => ['Acme\Integrations\Google\Read', 'Acme\Rules']]])
        ->and(problemsOf($Ratify))->toBeEmpty()
        ->and(new Bundle)->define()->toBe([]);
});
