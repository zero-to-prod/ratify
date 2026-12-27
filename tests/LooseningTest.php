<?php

use Acme\Actions\SendAction;
use Acme\Integrations\Google\GoogleClient;
use Acme\Rules\MinimumRule;
use Acme\Rules\OpenRule;
use Tests\Fixtures\Bundle;
use Zerotoprod\Ratify\ClassesIn;
use Zerotoprod\Ratify\CodeLivesIn;
use Zerotoprod\Ratify\EveryClass;
use Zerotoprod\Ratify\Except;
use Zerotoprod\Ratify\Exempt;
use Zerotoprod\Ratify\Expectations\BeFinal;
use Zerotoprod\Ratify\Expectations\BeReadonly;
use Zerotoprod\Ratify\Expectations\HaveSuffix;
use Zerotoprod\Ratify\Expectations\NotHaveSuffix;
use Zerotoprod\Ratify\Expectations\UseOnly;
use Zerotoprod\Ratify\HoldsData;
use Zerotoprod\Ratify\Kind;
use Zerotoprod\Ratify\Omit;
use Zerotoprod\Ratify\Replace;
use Zerotoprod\Ratify\Selector;
use Zerotoprod\Ratify\Selectors\AllOf;
use Zerotoprod\Ratify\Selectors\Implementing;
use Zerotoprod\Ratify\Selectors\In;
use Zerotoprod\Ratify\Selectors\Named;
use Zerotoprod\Ratify\Selectors\Not;
use Zerotoprod\Ratify\Selectors\OfKind;
use Zerotoprod\Ratify\Subject;

it('does not let a preset replace a line of the definition by repeating it', function () {
    $line = fn (): ClassesIn => new ClassesIn('Acme', must: new UseOnly('A'));
    $Loose = new ClassesIn('Acme\Rules', must: new UseOnly('A', 'B'));

    expect(mistakesOf(fn () => anything([$line(), new Bundle([$Loose])])))->toHaveCount(1)
        ->and(mistakesOf(fn () => anything([$line(), new Bundle([new Bundle([$line()], 'inner'), $Loose])])))->toHaveCount(1)
        // Two presets that have nothing to do with one another.
        ->and(mistakesOf(fn () => anything([new Bundle([$line()], 'one'), new Bundle([new Bundle([$line()], 'inner'), $Loose], 'two')])))->toHaveCount(1)
        // What only it brings, it may change.
        ->and(mistakesOf(fn () => anything([new Bundle([new Bundle([$line()], 'inner'), $Loose])])))->toBeEmpty();
});

it('takes what is excepted from who decides, whatever the reasons are', function (?string $own, ?string $replaced) {
    $Preset = new Bundle([new ClassesIn('Acme\Rules', must: new BeFinal, because: 'mmm')]);
    $Except = new Except(OpenRule::class, because: 'It is open.');

    expect(askedOf(anything([$Preset, new ClassesIn('Acme\Rules', must: new BeFinal, because: $own, except: $Except)]), OpenRule::class))->toBeEmpty()
        ->and(askedOf(anything([$Preset, new Replace(new ClassesIn('Acme\Rules', must: new BeFinal, because: $replaced, except: $Except), 'So.')]), OpenRule::class))->toBeEmpty()
        ->and(askedOf(anything([$Preset, new ClassesIn('Acme\Rules', must: new BeFinal, because: $own)]), OpenRule::class))->toHaveCount(1);
})->with([[null, null], ['zzz', null], [null, 'zzz'], ['aaa', 'aaa']]);

it('refuses two presets that differ only in what they except, unless one is above', function () {
    $Plain = new Bundle([new ClassesIn('Acme\Rules', must: new BeFinal)], 'plain');
    $Excepting = new Bundle([new ClassesIn('Acme\Rules', must: new BeFinal, except: new Except(OpenRule::class, because: 'So.'))], 'excepting');

    foreach ([[$Plain, $Excepting], [$Excepting, $Plain]] as $define) {
        expect(mistakesOf(fn () => anything($define)))->toHaveCount(1)
            ->and(mistakesOf(fn () => anything($define))[0])->toContain('They differ in what they except')
            // The definition decides.
            ->and(askedOf(anything([...$define, new ClassesIn('Acme\Rules', must: new BeFinal)]), OpenRule::class))->toHaveCount(1);
    }

    expect(askedOf(anything([new Bundle([$Plain, new ClassesIn('Acme\Rules', must: new BeFinal, except: new Except(OpenRule::class, because: 'So.'))], 'above')]), OpenRule::class))->toBeEmpty()
        // Another word for a name is the same.
        ->and(mistakesOf(fn () => anything([
            new Bundle([new ClassesIn('Acme\<A>', must: new BeFinal, except: new Except('Acme\<A>\Old', because: 'So.'))], 'one'),
            new Bundle([new ClassesIn('Acme\<B>', must: new BeFinal, except: new Except('Acme\<B>\Old', because: 'So.'))], 'two'),
        ])))->toBeEmpty();
});

it('refuses an exception of a preset that takes away what a <Name> of the definition asks', function () {
    $Mine = new ClassesIn('Acme\<M>', must: new BeFinal);
    $Preset = new Bundle([new ClassesIn('Acme\Rules', must: new BeFinal, except: new Except(OpenRule::class, because: 'So.'))]);

    expect(mistakesOf(fn () => anything([$Mine, $Preset])))->toBe([
        'Acme\Rules.beFinal, given by '.Bundle::class.", excepts what is asked by Acme\\<M>.beFinal, given by the definition.\nA preset may change only what it brings. Settle it with a Replace or an Omit of the ClassesIn of Acme\\Rules.",
    ])
        // One above both still asks it.
        ->and(askedOf(anything([new ClassesIn('Acme', must: new BeFinal), $Preset]), OpenRule::class))->toBe(['Acme.beFinal' => ['beFinal' => true]])
        // It may be said by the definition itself.
        ->and(mistakesOf(fn () => anything([$Mine, $Preset, new ClassesIn('Acme\Rules', must: new BeFinal)])))->toBeEmpty();
});

it('switches off one slot of what a preset asks, and leaves the rest', function () {
    $Preset = new Bundle([new ClassesIn('Acme\Rules', must: [new BeFinal, new HaveSuffix('Rule')], except: [new Except(OpenRule::class, from: [BeFinal::class, HaveSuffix::class], because: 'So.')])]);
    $Ratify = anything([$Preset, new Replace(new ClassesIn('Acme\Rules', needNot: BeFinal::class, because: 'They are mocked.'), 'Ours differ.')]);

    expect(askedOf($Ratify, MinimumRule::class))->toBe(['Acme\Rules.haveSuffix' => ['haveSuffix' => 'Rule']])
        ->and(askedOf($Ratify, OpenRule::class))->toBeEmpty()
        ->and(problemsOf($Ratify))->toBeEmpty()
        // Of what a folder above asks, too.
        ->and(askedOf(anything([new Bundle([new ClassesIn('Acme', must: new BeFinal), new ClassesIn('Acme\Rules', must: new HaveSuffix('Rule'))]), new Replace(new ClassesIn('Acme\Rules', needNot: BeFinal::class, because: 'So.'), 'So.')]), MinimumRule::class))
        ->toBe(['Acme\Rules.haveSuffix' => ['haveSuffix' => 'Rule']])
        // @phpstan-ignore argument.type (which is what is refused)
        ->and(mistakesOf(fn () => anything([$Preset, new Replace(new ClassesIn('Acme\Rules', needNot: 'Gone', because: 'So.'), 'So.')])))->toBe(['The `needNot` of Acme\Rules names Gone, which is not an expectation.']);
});

it('keeps what a preset switched off when another slot is replaced, and can ask it again', function () {
    $Preset = new Bundle([new ClassesIn('Acme', must: [new BeFinal, new HaveSuffix('X')]), new ClassesIn('Acme\Rules', must: new HaveSuffix('Rule'), needNot: [BeFinal::class => 'They are mocked.'])]);

    expect(askedOf(anything([$Preset]), OpenRule::class))->toBe(['Acme\Rules.haveSuffix' => ['haveSuffix' => 'Rule']])
        ->and(askedOf(anything([$Preset, new Replace(new ClassesIn('Acme\Rules', must: new HaveSuffix('Y')), 'So.')]), OpenRule::class))->toBe(['Acme\Rules.haveSuffix' => ['haveSuffix' => 'Y']])
        ->and(askedOf(anything([$Preset, new Replace(new ClassesIn('Acme\Rules', must: new BeFinal), 'So.')]), OpenRule::class))->toBe(['Acme\Rules.beFinal' => ['beFinal' => true], 'Acme\Rules.haveSuffix' => ['haveSuffix' => 'Rule']]);
});

it('lets a preset loosen what it brings, and nothing that another gives', function () {
    $Strict = new Bundle([new ClassesIn('Acme', must: new BeFinal)], 'strict');
    $Loose = new Bundle([$Strict, new ClassesIn('Acme\Rules', needNot: BeFinal::class, because: 'They are mocked.')], 'loose');

    expect(askedOf(anything([$Loose]), OpenRule::class))->toBeEmpty()
        ->and(askedOf(anything([$Loose]), SendAction::class))->toHaveCount(1)
        // The definition, a preset beside it, or one within that, gives the same.
        ->and(mistakesOf(fn () => anything([$Loose, new ClassesIn('Acme', must: new BeFinal)])))->toHaveCount(1)
        ->and(mistakesOf(fn () => anything([$Loose, new Bundle([new ClassesIn('Acme', must: new BeFinal)], 'sibling')])))->toHaveCount(1)
        ->and(mistakesOf(fn () => anything([$Loose, new Bundle([new Bundle([new ClassesIn('Acme', must: new BeFinal)], 'cousin')], 'sibling')])))->toHaveCount(1)
        ->and(mistakesOf(fn () => anything([$Loose, new ClassesIn('Acme', must: new BeFinal)]))[0])->toStartWith('Acme\Rules.beFinal, given by ');
});

it('does not report what a preset names and the project does not have', function () {
    $Preset = new Bundle([
        new ClassesIn('Acme\Rules', must: new BeFinal, except: new Except('Acme\Rules\Gone', because: 'So.')),
        new ClassesIn('Acme\Later', needNot: BeReadonly::class, because: 'In case.'),
        new EveryClass(new Not(new In('Acme\Tests')), must: new NotHaveSuffix('X'), because: 'So.', name: 'a'),
    ]);

    expect(problemsOf(anything([$Preset])))->toBeEmpty()
        // One that takes its place is no more than that.
        ->and(problemsOf(anything([$Preset, new Replace(new ClassesIn('Acme\Later', needNot: BeReadonly::class, because: 'So.'), 'So.')])))->toBeEmpty();
});

it('takes the reason of the folder for what it need not, or one of its own', function () {
    $of = fn (ClassesIn $ClassesIn): mixed => array_map(fn ($slot): mixed => ((array) $slot)['because'], (array) ((array) anything([new ClassesIn('Acme', must: [new BeFinal, new BeReadonly]), $ClassesIn])->printed(false)['classesIn'])['Acme\Rules']);

    expect($of(new ClassesIn('Acme\Rules', needNot: [BeFinal::class, BeReadonly::class => 'They change.'], because: 'They are mocked.')))
        ->toBe(['beFinal' => 'They are mocked.', 'beReadonly' => 'They change.'])
        ->and(new ClassesIn('Acme', needNot: BeFinal::class, because: 'So.'))->toEqual(new ClassesIn('Acme', needNot: [BeFinal::class => 'So.'], because: 'So.'));
});

it('says of a folder by itself that it may be missing', function () {
    expect(problemsOf(anything([new ClassesIn('Acme\Later', must: new BeFinal)])))->toHaveCount(1)
        ->and(problemsOf(anything([new ClassesIn('Acme\Later', must: new BeFinal, mayBeMissing: true)])))->toBeEmpty()
        // A preset gives it too, which does not make it less.
        ->and(problemsOf(anything([new ClassesIn('Acme\Later', must: new BeFinal), new Bundle([new ClassesIn('Acme\Later', must: new BeFinal, because: 'So.')])])))->toHaveCount(1);
});

it('reports what does nothing', function (array $define, string ...$problems) {
    // @phpstan-ignore argument.type (a data set has lists)
    expect(problemsOf(anything($define)))->toBe($problems);
})->with([
    'an exception by its path' => [
        [new ClassesIn('Acme\Rules', must: new BeFinal, except: new Except('src/Rules/OpenRule.php', because: 'So.'))],
        'unusedExcept: The ClassesIn of Acme\Rules excepts src/Rules/OpenRule.php, which is not in it. A class is excepted by its name: Acme\Rules\OpenRule.',
    ],
    'one of another folder' => [[new ClassesIn('Acme\Rules', must: new BeFinal, except: new Except(SendAction::class, because: 'So.'))], 'unusedExcept: The ClassesIn of Acme\Rules excepts Acme\Actions\SendAction, which is not in it.'],
    'one of all of it' => [[new ClassesIn('Acme\Rules', must: new BeFinal, except: new Except('Acme', because: 'So.'))], 'unusedExcept: The ClassesIn of Acme\Rules excepts Acme, which is all of it. A ClassesIn that is to ask nothing is left out.'],
    'one that a folder above asks the same' => [
        [new ClassesIn('Acme', must: new BeFinal), new ClassesIn('Acme\Rules', must: new BeFinal, except: new Except(OpenRule::class, because: 'So.'))],
        'unusedExcept: The ClassesIn of Acme\Rules excepts Acme\Rules\OpenRule, which changes nothing: what is there is asked the same without it.',
    ],
    'one that changes something, by a <Name> and of one of two slots' => [[
        new ClassesIn('Acme', must: new BeFinal),
        new ClassesIn('Acme\Integrations\<System>', must: [new BeFinal, new HaveSuffix('Client')], except: new Except('Acme\Integrations\<System>\Read', because: 'They are calls.')),
    ]],
    'need not, what nothing asks' => [
        [new ClassesIn('Acme\Rules', must: new HaveSuffix('Rule'), needNot: [BeReadonly::class => 'So.'])],
        'unusedNeedNot: The `needNot` of Acme\Rules names beReadonly, which nothing asks there. Leave it out.',
    ],
    'need not, what a <Name> asks' => [[new ClassesIn('Acme\<A>', must: new BeFinal), new ClassesIn('Acme\Rules', needNot: BeFinal::class, because: 'So.')]],
    'need not, what only a rule asks' => [
        [new ClassesIn('Acme\Rules', needNot: BeFinal::class, because: 'So.'), new EveryClass(new In('Acme'), must: new BeFinal, because: 'So.', name: 'sealed')],
        'unusedNeedNot: The `needNot` of Acme\Rules names beFinal, and Acme\Rules\MinimumRule is still asked it, by an EveryClass. That is exempt by its name: sealed.',
    ],
    'need not, what a rule asks of one class too' => [[new ClassesIn('Acme', must: new BeFinal), new ClassesIn('Acme\Rules', needNot: BeFinal::class, because: 'So.'), new EveryClass(new Named(OpenRule::class), must: new BeFinal, because: 'So.', name: 'sealed')]],
    'a Replace without what nobody asks' => [
        [new Bundle([new ClassesIn('Acme\Rules', must: new HaveSuffix('Rule'))]), new Replace(new ClassesIn('Acme\Rules', needNot: BeFinal::class, because: 'So.'), 'So.')],
        'unusedNeedNot: The `needNot` of Acme\Rules names beFinal, which nothing asks there. Leave it out.',
    ],
    'a misspelled folder under a Not' => [
        [new EveryClass(new Not(new In('Acme\Rulez')), must: new NotHaveSuffix('X'), because: 'So.', name: 'r', mayMatchNothing: true)],
        'missingClass: There is no Acme\Rulez, which r selects by.',
    ],
    'a misspelled interface, deeper' => [
        [new EveryClass(new AllOf(new In('Acme\Rules'), new Not(new AllOf(new Implementing('Acme\Rules\Rulle'), new OfKind(Kind::Class_)))), must: new NotHaveSuffix('X'), because: 'So.', name: 'r')],
        'missingClass: There is no Acme\Rules\Rulle, which r selects by.',
    ],
    'one of two folders that a rule names' => [[new EveryClass(new In('Acme\Rules', 'Acme\Rulez'), must: new NotHaveSuffix('X'), because: 'So.', name: 'r')], 'missingClass: There is no Acme\Rulez, which r selects by.'],
    'what is not for this project to have' => [[new EveryClass(new Not(new In('Other', 'Acme\Integrations\<A>')), must: new NotHaveSuffix('X'), because: 'So.', name: 'r')]],
    'an exemption of a ClassesIn where a rule asks it' => [
        [new ClassesIn('Acme\Actions', must: new BeFinal), new EveryClass(new In('Acme\Rules'), must: new BeFinal, because: 'So.', name: 'sealed'), new Exempt(OpenRule::class, from: BeFinal::class, because: 'So.')],
        'unusedExemption: The exemption of '.BeFinal::class.' in Acme\Rules\OpenRule changes nothing. No ClassesIn asks it there. An EveryClass does, which is exempt by its name: sealed.',
    ],
]);

it('finds a class that is not where its name says', function () {
    $root = folderWith(['src/both.php' => '<?php namespace Acme; class One {} class Two {}']);

    expect(problemsOf(anything([new EveryClass(new Not(new Named('Acme\Two')), must: new NotHaveSuffix('X'), because: 'So.', name: 'r')], $root)))->toBeEmpty();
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

    expect(problemsOf(anything([new EveryClass($Selector, must: new NotHaveSuffix('X'), because: 'So.', name: 'r')])))->toBeEmpty();
});

it('asks the same as a whole definition that was written the long way', function () {
    $Company = new Bundle([new ClassesIn('Acme\Rules', must: [new BeFinal, new HaveSuffix('Rule')]), new ClassesIn('Acme\Integrations', must: new BeFinal), new ClassesIn('Acme\Integrations\Google', needNot: BeFinal::class, because: 'They are mocked.')]);
    $Short = anything([$Company, new Replace(new ClassesIn('Acme\Rules', needNot: BeFinal::class, because: 'They are mocked.'), 'Ours differ.')]);
    $Long = anything([
        new Bundle([new ClassesIn('Acme\Rules', must: [new BeFinal, new HaveSuffix('Rule')]), new ClassesIn('Acme\Integrations', must: new BeFinal)]),
        new Omit(ClassesIn::class, 'Acme\Rules', 'They are mocked.'), new ClassesIn('Acme\Rules', must: new HaveSuffix('Rule')),
        new ClassesIn('Acme\Integrations\Google', needNot: BeFinal::class, because: 'They are mocked.'), new CodeLivesIn('Acme'),
    ]);

    expect(asked($Short))->toEqual(asked($Long))->and(askedOf($Short, GoogleClient::class))->toBeEmpty();
});
