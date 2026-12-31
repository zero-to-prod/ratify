<?php

use Acme\Actions\SendAction;
use Acme\Integrations\Google\GoogleClient;
use Acme\Integrations\Google\Read\ListCall;
use Acme\Rules\OpenRule;
use Tests\Fixtures\Anything;
use Tests\Fixtures\Bundle;
use Tests\Fixtures\CheckerRule;
use Tests\Fixtures\Formatter;
use Tests\Fixtures\FormatterRule;
use Tests\Fixtures\Layer;
use Tests\Fixtures\Loop;
use Tests\Fixtures\StrictClasses;
use Tests\Fixtures\StyleChecker;
use Tests\Fixtures\ToolWithDefaults;
use Zerotoprod\Ratify\ClassesIn;
use Zerotoprod\Ratify\CodeLivesIn;
use Zerotoprod\Ratify\EveryClass;
use Zerotoprod\Ratify\Except;
use Zerotoprod\Ratify\Expectations\BeFinal;
use Zerotoprod\Ratify\Expectations\BeReadonly;
use Zerotoprod\Ratify\Expectations\HaveSuffix;
use Zerotoprod\Ratify\Expectations\UseOnly;
use Zerotoprod\Ratify\Omit;
use Zerotoprod\Ratify\Preset;
use Zerotoprod\Ratify\Replace;
use Zerotoprod\Ratify\Selectors\In;
use Zerotoprod\Ratify\Tool;
use Zerotoprod\Ratify\WhenUsing;

it('serves a project that has one of its tools, and replaces one option', function () {
    $Ratify = definition([
        new StyleChecker(['src']),
        new StrictClasses('Acme'),
        new Replace(new CheckerRule('checker.strict', ['level' => 2]), because: 'The older code is not ready.'),
    ]);
    $printed = (array) json_decode((string) json_encode($Ratify), true);

    expect($Ratify->all(CheckerRule::class))->toEqual([new CheckerRule('checker.strict', ['level' => 2])])
        ->and($printed['notUsing'])->toBe([['from' => StrictClasses::class, 'tools' => [Formatter::class]]])
        ->and($printed['everyClass'])->toHaveKey('exceptions.suffix')
        ->and(((array) $printed['everyClass'])['exceptions.suffix'])->toMatchArray(['from' => [StrictClasses::class]])
        ->and($Ratify->problems())->toBeEmpty()
        ->and(definition([new StyleChecker(['src']), new Formatter, new StrictClasses('Acme')])->all(FormatterRule::class))->toHaveCount(1);
});

it('takes what a preset brings, however deep, once', function () {
    $Bundle = new Bundle([new CheckerRule('one'), new Bundle([new CheckerRule('two')])]);

    expect(definition([new Bundle([new StyleChecker(['src'])]), $Bundle, new CheckerRule('one')])->all(CheckerRule::class))->toEqual([new CheckerRule('one'), new CheckerRule('two')]);
});

it('refuses two that differ, and names both', function () {
    expect(mistakesOf(fn () => anything([new CheckerRule('a', ['is' => 1]), new Bundle([new Bundle([new CheckerRule('a', ['is' => true])], 'inner')])])))
        ->toBe([CheckerRule::class.' a is given by '.Bundle::class.' > '.Bundle::class.' and by the definition. They differ, and must agree.']);
});

it('refuses a preset that brings itself, or what it may not', function () {
    expect(mistakesOf(fn () => anything([new Loop])))->toBe([Loop::class.' brings itself, by '.Loop::class.' > '.Bundle::class.'.'])
        // @phpstan-ignore argument.type (which is what is refused)
        ->and(mistakesOf(fn () => anything([new Bundle([new CodeLivesIn('Acme')])])))->toBe([Bundle::class.' may not bring '.CodeLivesIn::class.'.']);
});

it('refuses a WhenUsing that brings a tool', function (Tool|Preset $Brought) {
    expect(mistakesOf(fn () => anything([new Bundle([new WhenUsing([StyleChecker::class, Anything::class], fn (): array => [$Brought])])])))
        ->toContain(Bundle::class.' brings a tool by a WhenUsing, which may not, as which tools there are is settled first.');
})->with([[new Formatter], [new Bundle([new Formatter])]]);

it('takes a preset by a WhenUsing', function () {
    $Bundle = new Bundle([new WhenUsing(Anything::class, fn (): array => [new Bundle([new CheckerRule('a')])])], 'outer');

    expect(anything([$Bundle])->all(CheckerRule::class))->toEqual([new CheckerRule('a')]);
});

it('replaces and omits what presets bring', function () {
    $Bundle = new Bundle([new CheckerRule('one'), new Bundle([new CheckerRule('two'), new EveryClass(new In('Acme'), must: new BeFinal, because: 'So.', name: 'three')], 'inner')]);
    $Ratify = anything([
        $Bundle,
        new Replace(new CheckerRule('two', ['is' => 2]), 'So.'),
        new Omit(CheckerRule::class, 'one', 'So.'),
        new Omit(EveryClass::class, 'three', 'So.'),
        new Omit(EveryClass::class, 'three', 'So.'),
    ]);
    $printed = $Ratify->printed(withChecks: false);

    expect($Ratify->all(CheckerRule::class))->toEqual([new CheckerRule('two', ['is' => 2])])
        ->and($Ratify->all(EveryClass::class))->toBeEmpty()
        // With what was left out, as a preset may come to bring something else by that name.
        ->and(json_decode((string) json_encode($printed['omitted']), true))->toBe([
            ['type' => CheckerRule::class, 'key' => 'one', 'because' => 'So.', 'from' => 'definition', 'was' => [['value' => ['options' => []], 'from' => [Bundle::class]]]],
            ['type' => EveryClass::class, 'key' => 'three', 'because' => 'So.', 'from' => 'definition', 'was' => [
                ['value' => ['select' => ['in' => ['Acme']], 'must' => [['beFinal' => true]], 'because' => 'So.', 'mayAutoFix' => true, 'mayMatchNothing' => false], 'from' => [Bundle::class.' > '.Bundle::class]],
            ]],
        ])
        ->and($printed['replaced'])->toHaveCount(1);
});

it('replaces a ClassesIn for several folders', function () {
    $Bundle = new Bundle([
        new ClassesIn('Acme\Actions', must: new BeFinal),
        new ClassesIn('Acme\Rules', must: new BeFinal),
    ]);
    $Ratify = anything([
        $Bundle,
        new Replace(new ClassesIn(['Acme\Actions', 'Acme\Rules'], must: new BeFinal, because: 'Ours.'), 'So.'),
    ]);

    expect(askedOf($Ratify, SendAction::class))->toBe(['Acme\Actions.beFinal' => ['beFinal' => true]])
        ->and(askedOf($Ratify, OpenRule::class))->toBe(['Acme\Rules.beFinal' => ['beFinal' => true]])
        ->and(array_map(fn (ClassesIn $ClassesIn): ?string => $ClassesIn->because, $Ratify->all(ClassesIn::class)))->toBe(['Ours.', 'Ours.'])
        ->and($Ratify->printed(false)['replaced'])->toHaveCount(2);
});

it('takes with a value what it brought', function () {
    $Bundle = new Bundle([new ToolWithDefaults(['a', 'b'])]);

    expect(definition([$Bundle, new Replace(new ToolWithDefaults(['c']), 'So.')])->all(CheckerRule::class))->toEqual([new CheckerRule('c')])
        ->and(definition([$Bundle, new Omit(ToolWithDefaults::class, 'defaults', 'So.')])->all(CheckerRule::class))->toBeEmpty();
});

it('refuses a change of nothing, of its own, or without a reason', function () {
    $Bundle = new Bundle([new CheckerRule('one')]);
    $replace = fn (string $name): string => 'The Replace of '.CheckerRule::class." $name, by the definition,";

    expect(mistakesOf(fn () => anything([$Bundle, new Replace(new CheckerRule('two'), 'So.')])))->toBe([$replace('two').' is of nothing that a preset brings.'])
        ->and(mistakesOf(fn () => anything([new CheckerRule('two'), new Replace(new CheckerRule('two'), 'So.')])))->toBe([$replace('two').' is of what is given there itself. Change it where it is written.'])
        ->and(mistakesOf(fn () => anything([$Bundle, new Omit(CheckerRule::class, 'one', '')])))->toBe(['The Omit of '.CheckerRule::class.' one, by the definition, does not say why.'])
        ->and(mistakesOf(fn () => anything([$Bundle, new Omit(CheckerRule::class, 'one', 'So.'), new Replace(new CheckerRule('one', ['a' => 1]), 'So.')])))->toBe([$replace('one').' is not the only change of it there. Write them as one.']);
});

it('lets a preset change only what it brings itself', function () {
    $Inner = new Bundle([new CheckerRule('one')], 'inner');
    $Outer = new Bundle([$Inner, new Replace(new CheckerRule('one', ['is' => 2]), 'So.')], 'outer');

    expect(anything([$Outer])->all(CheckerRule::class))->toEqual([new CheckerRule('one', ['is' => 2])])
        // The definition brings the inner one itself, and has to settle it.
        ->and(mistakesOf(fn () => anything([$Outer, $Inner])))->toHaveCount(1)
        ->and(anything([$Outer, $Inner, new Omit(CheckerRule::class, 'one', 'So.')])->all(CheckerRule::class))->toBeEmpty()
        ->and(mistakesOf(fn () => anything([$Inner, new Bundle([new Omit(CheckerRule::class, 'one', 'So.')], 'other')])))->toHaveCount(1);
});

it('refuses a ClassesIn of a preset that would replace one of the definition', function () {
    $define = [new ClassesIn('Acme\Rules', must: new HaveSuffix('Rule')), new Bundle([new ClassesIn('Acme\Rules\Open', must: [new HaveSuffix('Open'), new BeFinal])])];
    $mistake = 'Acme\Rules\Open.haveSuffix, given by '.Bundle::class.", would replace Acme\\Rules.haveSuffix, given by the definition.\nA preset may change only what it brings. Settle it with a Replace or an Omit of the ClassesIn of Acme\\Rules\\Open.";
    $Replaced = anything([...$define, new Replace(new ClassesIn('Acme\Rules\Open', must: new HaveSuffix('Rule')), 'They are rules too.')]);

    expect(mistakesOf(fn () => anything($define)))->toBe([$mistake])
        // Only the slot that it names is replaced.
        ->and($Replaced->printed(false)['classesIn'])->toHaveKey('Acme\Rules\Open')
        ->and(array_map(fn (ClassesIn $ClassesIn): int => count($ClassesIn->must), $Replaced->all(ClassesIn::class)))->toBe([1, 1, 1])
        ->and(anything([...$define, new Omit(ClassesIn::class, 'Acme\Rules\Open', 'So.')])->all(ClassesIn::class))->toHaveCount(1)
        ->and(mistakesOf(fn () => anything([...$define, new Replace(new ClassesIn('Acme\Rules\Open', must: [new HaveSuffix('Rule'), new BeReadonly]), 'So.')])))
        ->toBe(['The Replace of '.ClassesIn::class.' Acme\Rules\Open, by the definition, has beReadonly, which no preset asks there. Give the folder a ClassesIn for that.'])
        // One that takes all that the preset asks there leaves nothing of it.
        ->and(anything([$define[0], new Bundle([new ClassesIn('Acme\Rules\Open', must: new HaveSuffix('Open'))]), new Replace(new ClassesIn('Acme\Rules\Open', must: new HaveSuffix('Rule')), 'So.')])->all(ClassesIn::class))->toHaveCount(2);
});

it('settles two that only overlap with a ClassesIn for the folder that is in both', function () {
    $define = [new ClassesIn('Acme\<Kind>\Google', must: new HaveSuffix('A')), new Bundle([new ClassesIn('Acme\Integrations\<System>', must: new HaveSuffix('B'))])];

    expect(mistakesOf(fn () => anything($define)))->toHaveCount(1)
        ->and(mistakesOf(fn () => anything($define))[0])->toEndWith('Or give Acme\Integrations\Google a ClassesIn of its own.')
        ->and(mistakesOf(fn () => anything([...$define, new ClassesIn('Acme\Integrations\Google', must: new HaveSuffix('A'))])))->toBeEmpty();
});

it('takes a ClassesIn of a preset that replaces nothing', function (array $shapes) {
    // @phpstan-ignore argument.type (a data set has lists)
    expect(mistakesOf(fn () => anything([new ClassesIn('Acme\Rules', must: new HaveSuffix('Rule')), new Bundle($shapes)])))->toBeEmpty();
})->with([
    'one above' => [[new ClassesIn('Acme', must: new HaveSuffix('Thing'))]],
    'one beside' => [[new ClassesIn('Acme\Actions\<A>', must: new HaveSuffix('Thing'))]],
    'the same below' => [[new ClassesIn('Acme\Rules\Open', must: new HaveSuffix('Rule'))]],
    'another expectation' => [[new ClassesIn('Acme\Rules\Open', must: new BeFinal)]],
    'two of its own' => [[new ClassesIn('Acme\Actions', must: new HaveSuffix('A')), new ClassesIn('Acme\Actions\Deep', must: new HaveSuffix('B'))]],
]);

it('refuses two presets that conflict, whichever is nearer, and lets one above another decide', function () {
    $One = new Bundle([new ClassesIn('Acme', must: new HaveSuffix('A'))], 'one');
    $Other = new Bundle([new ClassesIn('Acme\Rules', must: new HaveSuffix('B'))], 'other');

    expect(mistakesOf(fn () => anything([$One, $Other])))->toHaveCount(1)
        ->and(mistakesOf(fn () => anything([$One, $Other, new Replace(new ClassesIn('Acme\Rules', must: new HaveSuffix('B')), 'So.')])))->toBeEmpty()
        ->and(mistakesOf(fn () => anything([new Bundle([$One, new ClassesIn('Acme\Rules', must: new HaveSuffix('B'))], 'outer')])))->toBeEmpty()
        // The same preset brought by two others is one.
        ->and(mistakesOf(fn () => anything([new Bundle([new Bundle([...$One->define(), ...$Other->define()], 'both')], 'x'), new Bundle([new Bundle([...$One->define(), ...$Other->define()], 'both')], 'y')])))->toBeEmpty();
});

it('joins two shapes for one folder, slot by slot', function () {
    $ClassesIn = new ClassesIn('Acme\Integrations\<System>\Read', must: new HaveSuffix('Call'), except: new Except('Acme\Integrations\<System>\Read\Old', because: 'So.'));
    $Bundle = new Bundle([new ClassesIn('Acme\Integrations\<Region>\Read', must: [new HaveSuffix('Call'), new UseOnly('Acme\Integrations\<Region>\<Region>Client')], because: 'It is so.')]);
    $Ratify = anything([$ClassesIn, $Bundle]);

    expect(askedOf($Ratify, ListCall::class))->toBe([
        'Acme\Integrations\<Region>\Read.useOnly' => ['useOnly' => [GoogleClient::class]],
        'Acme\Integrations\<System>\Read.haveSuffix' => ['haveSuffix' => 'Call'],
    ])
        ->and(asked($Ratify)->requirements[1]->because)->toBe('It is so.')
        ->and(mistakesOf(fn () => anything([new ClassesIn('Acme', must: new HaveSuffix('A')), new Bundle([new ClassesIn('Acme', must: new HaveSuffix('B'))])])))
        ->toBe(['Acme.haveSuffix is given by '.Bundle::class.' and by the definition. They differ, and must agree, or the definition has to have a Replace of it.']);
});

it('names what two presets of one class were given, when they clash', function () {
    $clash = fn (BackedEnum|string $one, BackedEnum|string $other): array => mistakesOf(fn () => anything([new StrictClasses($one), new StrictClasses($other)]));
    $advice = 'They differ, and must agree. For each to have its own, the preset has to put what it is given, such as a namespace, in the name.';

    expect($clash('Acme\Rules', Layer::calls))->toBe([EveryClass::class.' exceptions.suffix is given by '.StrictClasses::class.'("Acme\Rules") and by '.StrictClasses::class.'('.Layer::class."::calls). $advice"])
        ->and(mistakesOf(fn () => anything([new Bundle([new CheckerRule('a', ['is' => 1])]), new Bundle([new CheckerRule('a')])]))[0])->toContain(Bundle::class.'(array, "")');
});

it('names an anonymous preset without its file', function () {
    $Preset = new class implements Preset
    {
        public function define(): array
        {
            return [new ClassesIn('Acme\Rules', must: new BeFinal)];
        }
    };

    expect((string) json_encode(anything([$Preset])))->toContain('"from":["Zerotoprod\\\\Ratify\\\\Preset@anonymous"]')->not->toContain('u0000');
});
