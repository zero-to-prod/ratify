<?php

use Acme\Actions\SendAction;
use Acme\Integrations\Google\GoogleClient;
use Acme\Rules\MinimumRule;
use Acme\Rules\OpenRule;
use Tests\Fixtures\Bundle;
use Zerotoprod\Ratify\Covers;
use Zerotoprod\Ratify\Except;
use Zerotoprod\Ratify\Exemption;
use Zerotoprod\Ratify\Expectations\HasSuffix;
use Zerotoprod\Ratify\Expectations\IsFinal;
use Zerotoprod\Ratify\Expectations\IsReadonly;
use Zerotoprod\Ratify\Expectations\LacksSuffix;
use Zerotoprod\Ratify\Expectations\MayUse;
use Zerotoprod\Ratify\HoldsData;
use Zerotoprod\Ratify\Kind;
use Zerotoprod\Ratify\Omit;
use Zerotoprod\Ratify\Replace;
use Zerotoprod\Ratify\Rule;
use Zerotoprod\Ratify\Selector;
use Zerotoprod\Ratify\Selectors\AllOf;
use Zerotoprod\Ratify\Selectors\Implementing;
use Zerotoprod\Ratify\Selectors\In;
use Zerotoprod\Ratify\Selectors\Named;
use Zerotoprod\Ratify\Selectors\Not;
use Zerotoprod\Ratify\Selectors\OfKind;
use Zerotoprod\Ratify\Shape;
use Zerotoprod\Ratify\Subject;
use Zerotoprod\Ratify\Without;

it('does not let a preset replace a line of the definition by repeating it', function () {
    $line = fn (): Shape => new Shape('Acme', new MayUse('A'));
    $Loose = new Shape('Acme\Rules', new MayUse('A', 'B'));

    expect(mistakesOf(fn () => anything([$line(), new Bundle([$Loose])])))->toHaveCount(1)
        ->and(mistakesOf(fn () => anything([$line(), new Bundle([new Bundle([$line()], 'inner'), $Loose])])))->toHaveCount(1)
        // Two presets that have nothing to do with one another.
        ->and(mistakesOf(fn () => anything([new Bundle([$line()], 'one'), new Bundle([new Bundle([$line()], 'inner'), $Loose], 'two')])))->toHaveCount(1)
        // What only it brings, it may change.
        ->and(mistakesOf(fn () => anything([new Bundle([new Bundle([$line()], 'inner'), $Loose])])))->toBeEmpty();
});

it('takes what is excepted from who decides, whatever the reasons are', function (?string $own, ?string $replaced) {
    $Preset = new Bundle([new Shape('Acme\Rules', new IsFinal, because: 'mmm')]);
    $Except = new Except(OpenRule::class, 'It is open.');

    expect(askedOf(anything([$Preset, new Shape('Acme\Rules', new IsFinal, because: $own, except: $Except)]), OpenRule::class))->toBeEmpty()
        ->and(askedOf(anything([$Preset, new Replace(new Shape('Acme\Rules', new IsFinal, because: $replaced, except: $Except), 'So.')]), OpenRule::class))->toBeEmpty()
        ->and(askedOf(anything([$Preset, new Shape('Acme\Rules', new IsFinal, because: $own)]), OpenRule::class))->toHaveCount(1);
})->with([[null, null], ['zzz', null], [null, 'zzz'], ['aaa', 'aaa']]);

it('refuses two presets that differ only in what they except, unless one is above', function () {
    $Plain = new Bundle([new Shape('Acme\Rules', new IsFinal)], 'plain');
    $Excepting = new Bundle([new Shape('Acme\Rules', new IsFinal, except: new Except(OpenRule::class, 'So.'))], 'excepting');

    foreach ([[$Plain, $Excepting], [$Excepting, $Plain]] as $define) {
        expect(mistakesOf(fn () => anything($define)))->toHaveCount(1)
            ->and(mistakesOf(fn () => anything($define))[0])->toContain('They differ in what they except')
            // The definition decides.
            ->and(askedOf(anything([...$define, new Shape('Acme\Rules', new IsFinal)]), OpenRule::class))->toHaveCount(1);
    }

    expect(askedOf(anything([new Bundle([$Plain, new Shape('Acme\Rules', new IsFinal, except: new Except(OpenRule::class, 'So.'))], 'above')]), OpenRule::class))->toBeEmpty()
        // Another word for a name is the same.
        ->and(mistakesOf(fn () => anything([
            new Bundle([new Shape('Acme\<A>', new IsFinal, except: new Except('Acme\<A>\Old', 'So.'))], 'one'),
            new Bundle([new Shape('Acme\<B>', new IsFinal, except: new Except('Acme\<B>\Old', 'So.'))], 'two'),
        ])))->toBeEmpty();
});

it('refuses an exception of a preset that takes away what a <Name> of the definition asks', function () {
    $Mine = new Shape('Acme\<M>', new IsFinal);
    $Preset = new Bundle([new Shape('Acme\Rules', new IsFinal, except: new Except(OpenRule::class, 'So.'))]);

    expect(mistakesOf(fn () => anything([$Mine, $Preset])))->toBe([
        'Acme\Rules.isFinal, given by '.Bundle::class.", excepts what is asked by Acme\\<M>.isFinal, given by the definition.\nA preset may change only what it brings. Settle it with a Replace or an Omit of the shape of Acme\\Rules.",
    ])
        // One above both still asks it.
        ->and(askedOf(anything([new Shape('Acme', new IsFinal), $Preset]), OpenRule::class))->toBe(['Acme.isFinal' => ['isFinal' => true]])
        // It may be said by the definition itself.
        ->and(mistakesOf(fn () => anything([$Mine, $Preset, new Shape('Acme\Rules', new IsFinal)])))->toBeEmpty();
});

it('switches off one slot of what a preset asks, and leaves the rest', function () {
    $Preset = new Bundle([new Shape('Acme\Rules', [new IsFinal, new HasSuffix('Rule')], except: [new Except(OpenRule::class, 'So.', of: [IsFinal::class, HasSuffix::class])])]);
    $Ratify = anything([$Preset, new Replace(new Shape('Acme\Rules', without: new Without(IsFinal::class, 'They are mocked.')), 'Ours differ.')]);

    expect(askedOf($Ratify, MinimumRule::class))->toBe(['Acme\Rules.hasSuffix' => ['hasSuffix' => 'Rule']])
        ->and(askedOf($Ratify, OpenRule::class))->toBeEmpty()
        ->and(problemsOf($Ratify))->toBeEmpty()
        // Of what a folder above asks, too.
        ->and(askedOf(anything([new Bundle([new Shape('Acme', new IsFinal), new Shape('Acme\Rules', new HasSuffix('Rule'))]), new Replace(new Shape('Acme\Rules', without: new Without(IsFinal::class, 'So.')), 'So.')]), MinimumRule::class))
        ->toBe(['Acme\Rules.hasSuffix' => ['hasSuffix' => 'Rule']])
        // @phpstan-ignore argument.type (which is what is refused)
        ->and(mistakesOf(fn () => anything([$Preset, new Replace(new Shape('Acme\Rules', without: new Without('Gone', 'So.')), 'So.')])))->toBe(['The `without` of Acme\Rules names Gone, which is not an expectation.']);
});

it('keeps what a preset switched off when another slot is replaced, and can ask it again', function () {
    $Preset = new Bundle([new Shape('Acme', [new IsFinal, new HasSuffix('X')]), new Shape('Acme\Rules', new HasSuffix('Rule'), without: new Without(IsFinal::class, 'They are mocked.'))]);

    expect(askedOf(anything([$Preset]), OpenRule::class))->toBe(['Acme\Rules.hasSuffix' => ['hasSuffix' => 'Rule']])
        ->and(askedOf(anything([$Preset, new Replace(new Shape('Acme\Rules', new HasSuffix('Y')), 'So.')]), OpenRule::class))->toBe(['Acme\Rules.hasSuffix' => ['hasSuffix' => 'Y']])
        ->and(askedOf(anything([$Preset, new Replace(new Shape('Acme\Rules', new IsFinal), 'So.')]), OpenRule::class))->toBe(['Acme\Rules.hasSuffix' => ['hasSuffix' => 'Rule'], 'Acme\Rules.isFinal' => ['isFinal' => true]]);
});

it('lets a preset loosen what it brings, and nothing that another gives', function () {
    $Strict = new Bundle([new Shape('Acme', new IsFinal)], 'strict');
    $Loose = new Bundle([$Strict, new Shape('Acme\Rules', without: new Without(IsFinal::class, 'They are mocked.'))], 'loose');

    expect(askedOf(anything([$Loose]), OpenRule::class))->toBeEmpty()
        ->and(askedOf(anything([$Loose]), SendAction::class))->toHaveCount(1)
        // The definition, a preset beside it, or one within that, gives the same.
        ->and(mistakesOf(fn () => anything([$Loose, new Shape('Acme', new IsFinal)])))->toHaveCount(1)
        ->and(mistakesOf(fn () => anything([$Loose, new Bundle([new Shape('Acme', new IsFinal)], 'sibling')])))->toHaveCount(1)
        ->and(mistakesOf(fn () => anything([$Loose, new Bundle([new Bundle([new Shape('Acme', new IsFinal)], 'cousin')], 'sibling')])))->toHaveCount(1)
        ->and(mistakesOf(fn () => anything([$Loose, new Shape('Acme', new IsFinal)]))[0])->toStartWith('Acme\Rules.isFinal, given by ');
});

it('does not report what a preset names and the project does not have', function () {
    $Preset = new Bundle([
        new Shape('Acme\Rules', new IsFinal, except: new Except('Acme\Rules\Gone', 'So.')),
        new Shape('Acme\Later', without: new Without(IsReadonly::class, 'In case.')),
        new Rule('a', new Not(new In('Acme\Tests')), new LacksSuffix('X'), 'So.'),
    ]);

    expect(problemsOf(anything([$Preset])))->toBeEmpty()
        // One that takes its place is no more than that.
        ->and(problemsOf(anything([$Preset, new Replace(new Shape('Acme\Later', without: new Without(IsReadonly::class, 'So.', optional: true)), 'So.')])))->toBeEmpty();
});

it('says of a folder by itself that it may be missing', function () {
    expect(problemsOf(anything([new Shape('Acme\Later', new IsFinal)])))->toHaveCount(1)
        ->and(problemsOf(anything([new Shape('Acme\Later', new IsFinal, optional: true)])))->toBeEmpty()
        // A preset gives it too, which does not make it less.
        ->and(problemsOf(anything([new Shape('Acme\Later', new IsFinal), new Bundle([new Shape('Acme\Later', new IsFinal, because: 'So.')])])))->toHaveCount(1);
});

it('reports what does nothing', function (array $define, string ...$problems) {
    // @phpstan-ignore argument.type (a data set has lists)
    expect(problemsOf(anything($define)))->toBe($problems);
})->with([
    'an exception by its path' => [
        [new Shape('Acme\Rules', new IsFinal, except: new Except('src/Rules/OpenRule.php', 'So.'))],
        'unusedExcept: The shape of Acme\Rules excepts src/Rules/OpenRule.php, which is not in it. A class is excepted by its name: Acme\Rules\OpenRule.',
    ],
    'one of another folder' => [[new Shape('Acme\Rules', new IsFinal, except: new Except(SendAction::class, 'So.'))], 'unusedExcept: The shape of Acme\Rules excepts Acme\Actions\SendAction, which is not in it.'],
    'one of all of it' => [[new Shape('Acme\Rules', new IsFinal, except: new Except('Acme', 'So.'))], 'unusedExcept: The shape of Acme\Rules excepts Acme, which is all of it. A shape that is to ask nothing is left out.'],
    'one that a folder above asks the same' => [
        [new Shape('Acme', new IsFinal), new Shape('Acme\Rules', new IsFinal, except: new Except(OpenRule::class, 'So.'))],
        'unusedExcept: The shape of Acme\Rules excepts Acme\Rules\OpenRule, which changes nothing: what is there is asked the same without it.',
    ],
    'one that changes something, by a <Name> and of one of two slots' => [[
        new Shape('Acme', new IsFinal),
        new Shape('Acme\Integrations\<System>', [new IsFinal, new HasSuffix('Client')], except: new Except('Acme\Integrations\<System>\Read', 'They are calls.')),
    ]],
    'without what nothing asks' => [
        [new Shape('Acme\Rules', new HasSuffix('Rule'), without: new Without(IsReadonly::class, 'So.'))],
        'unusedWithout: The shape of Acme\Rules is without isReadonly, which nothing asks there. If that is meant, it takes `optional: true`.',
    ],
    'without what nothing asks, and says so' => [[new Shape('Acme\Rules', new HasSuffix('Rule'), without: new Without(IsReadonly::class, 'So.', optional: true))]],
    'without what a <Name> asks' => [[new Shape('Acme\<A>', new IsFinal), new Shape('Acme\Rules', without: new Without(IsFinal::class, 'So.'))]],
    'without what only a rule asks' => [
        [new Shape('Acme\Rules', without: new Without(IsFinal::class, 'So.')), new Rule('sealed', 'Acme', new IsFinal, 'So.')],
        'unusedWithout: The shape of Acme\Rules is without isFinal, and Acme\Rules\MinimumRule is still asked it, by a Rule. That is exempt by its name: sealed.',
    ],
    'without what a rule asks of one class too' => [[new Shape('Acme', new IsFinal), new Shape('Acme\Rules', without: new Without(IsFinal::class, 'So.')), new Rule('sealed', new Named(OpenRule::class), new IsFinal, 'So.')]],
    'a Replace without what nobody asks' => [
        [new Bundle([new Shape('Acme\Rules', new HasSuffix('Rule'))]), new Replace(new Shape('Acme\Rules', without: new Without(IsFinal::class, 'So.')), 'So.')],
        'unusedWithout: The shape of Acme\Rules is without isFinal, which nothing asks there. If that is meant, it takes `optional: true`.',
    ],
    'a misspelled folder under a Not' => [
        [new Rule('r', new Not(new In('Acme\Rulez')), new LacksSuffix('X'), 'So.', optional: true)],
        'missingClass: There is no Acme\Rulez, which r selects by.',
    ],
    'a misspelled interface, deeper' => [
        [new Rule('r', new AllOf(new In('Acme\Rules'), new Not(new AllOf(new Implementing('Acme\Rules\Rulle'), new OfKind(Kind::Class_)))), new LacksSuffix('X'), 'So.')],
        'missingClass: There is no Acme\Rules\Rulle, which r selects by.',
    ],
    'one of two folders that a rule names' => [[new Rule('r', new In('Acme\Rules', 'Acme\Rulez'), new LacksSuffix('X'), 'So.')], 'missingClass: There is no Acme\Rulez, which r selects by.'],
    'what is not for this project to have' => [[new Rule('r', new Not(new In('Other', 'Acme\Integrations\<A>')), new LacksSuffix('X'), 'So.')]],
    'an exemption of a shape where a rule asks it' => [
        [new Shape('Acme\Actions', new IsFinal), new Rule('sealed', 'Acme\Rules', new IsFinal, 'So.'), new Exemption(IsFinal::class, OpenRule::class, 'So.')],
        'unusedExemption: The exemption of '.IsFinal::class.' in Acme\Rules\OpenRule changes nothing. No shape asks it there. A Rule does, which is exempt by its name: sealed.',
    ],
]);

it('finds a class that is not where its name says', function () {
    $root = folderWith(['src/both.php' => '<?php namespace Acme; class One {} class Two {}']);

    expect(problemsOf(anything([new Rule('r', new Not(new Named('Acme\Two')), new LacksSuffix('X'), 'So.')], $root)))->toBeEmpty();
});

it('does not take a selector of ones own for a name', function () {
    $Selector = new readonly class implements Selector
    {
        use HoldsData;

        public static function name(): string
        {
            return 'acme.any';
        }

        public function captures(): array
        {
            return [];
        }

        public function match(Subject $Subject): array
        {
            return [];
        }
    };

    expect(problemsOf(anything([new Rule('r', $Selector, new LacksSuffix('X'), 'So.')])))->toBeEmpty();
});

it('asks the same as a whole definition that was written the long way', function () {
    $Company = new Bundle([new Shape('Acme\Rules', [new IsFinal, new HasSuffix('Rule')]), new Shape('Acme\Integrations', new IsFinal), new Shape('Acme\Integrations\Google', without: new Without(IsFinal::class, 'They are mocked.'))]);
    $Short = anything([$Company, new Replace(new Shape('Acme\Rules', without: new Without(IsFinal::class, 'They are mocked.')), 'Ours differ.')]);
    $Long = anything([
        new Bundle([new Shape('Acme\Rules', [new IsFinal, new HasSuffix('Rule')]), new Shape('Acme\Integrations', new IsFinal)]),
        new Omit(Shape::class, 'Acme\Rules', 'They are mocked.'), new Shape('Acme\Rules', new HasSuffix('Rule')),
        new Shape('Acme\Integrations\Google', without: new Without(IsFinal::class, 'They are mocked.')), new Covers('Acme'),
    ]);

    expect(asked($Short))->toEqual(asked($Long))->and(askedOf($Short, GoogleClient::class))->toBeEmpty();
});
