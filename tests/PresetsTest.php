<?php

use Acme\Integrations\Google\GoogleClient;
use Acme\Integrations\Google\Read\ListCall;
use Tests\Fixtures\Anything;
use Tests\Fixtures\Bundle;
use Tests\Fixtures\Checker;
use Tests\Fixtures\CheckerRule;
use Tests\Fixtures\Formatter;
use Tests\Fixtures\FormatterRule;
use Tests\Fixtures\Layer;
use Tests\Fixtures\Loop;
use Tests\Fixtures\StrictClasses;
use Tests\Fixtures\ToolWithDefaults;
use Zerotoprod\Ratify\Covers;
use Zerotoprod\Ratify\Except;
use Zerotoprod\Ratify\Expectations\HasSuffix;
use Zerotoprod\Ratify\Expectations\IsFinal;
use Zerotoprod\Ratify\Expectations\IsReadonly;
use Zerotoprod\Ratify\Expectations\MayUse;
use Zerotoprod\Ratify\ForTool;
use Zerotoprod\Ratify\Omit;
use Zerotoprod\Ratify\Preset;
use Zerotoprod\Ratify\Replace;
use Zerotoprod\Ratify\Rule;
use Zerotoprod\Ratify\Shape;
use Zerotoprod\Ratify\Tool;

it('serves a project that has one of its tools, and replaces one option', function () {
    $Ratify = definition([
        new Checker(['src']),
        new StrictClasses('Acme'),
        new Replace(new CheckerRule('checker.strict', ['level' => 2]), because: 'The older code is not ready.'),
    ]);
    $printed = (array) json_decode((string) json_encode($Ratify), true);

    expect($Ratify->read(CheckerRule::class))->toEqual([new CheckerRule('checker.strict', ['level' => 2])])
        ->and($printed['skipped'])->toBe([['from' => StrictClasses::class, 'tools' => [Formatter::class]]])
        ->and($printed['rules'])->toHaveKey('exceptions.suffix')
        ->and(((array) $printed['rules'])['exceptions.suffix'])->toMatchArray(['from' => [StrictClasses::class]])
        ->and($Ratify->problems())->toBeEmpty()
        ->and(definition([new Checker(['src']), new Formatter, new StrictClasses('Acme')])->read(FormatterRule::class))->toHaveCount(1);
});

it('takes what a preset brings, however deep, once', function () {
    $Bundle = new Bundle([new CheckerRule('one'), new Bundle([new CheckerRule('two')])]);

    expect(definition([new Bundle([new Checker(['src'])]), $Bundle, new CheckerRule('one')])->read(CheckerRule::class))->toEqual([new CheckerRule('one'), new CheckerRule('two')]);
});

it('refuses two that differ, and names both', function () {
    expect(mistakesOf(fn () => anything([new CheckerRule('a', ['is' => 1]), new Bundle([new Bundle([new CheckerRule('a', ['is' => true])], 'inner')])])))
        ->toBe([CheckerRule::class.' a is given by '.Bundle::class.' > '.Bundle::class.' and by the definition. They differ, and must agree.']);
});

it('refuses a preset that brings itself, or what it may not', function () {
    expect(mistakesOf(fn () => anything([new Loop])))->toBe([Loop::class.' brings itself, by '.Loop::class.' > '.Bundle::class.'.'])
        // @phpstan-ignore argument.type (which is what is refused)
        ->and(mistakesOf(fn () => anything([new Bundle([new Covers('Acme')])])))->toBe([Bundle::class.' may not bring '.Covers::class.'.']);
});

it('refuses a ForTool that brings a tool', function (Tool|Preset $Brought) {
    expect(mistakesOf(fn () => anything([new Bundle([new ForTool([Checker::class, Anything::class], fn (): array => [$Brought])])])))
        ->toContain(Bundle::class.' brings a tool by a ForTool, which may not, as which tools there are is settled first.');
})->with([[new Formatter], [new Bundle([new Formatter])]]);

it('takes a preset by a ForTool', function () {
    $Bundle = new Bundle([new ForTool(Anything::class, fn (): array => [new Bundle([new CheckerRule('a')])])], 'outer');

    expect(anything([$Bundle])->read(CheckerRule::class))->toEqual([new CheckerRule('a')]);
});

it('replaces and omits what presets bring', function () {
    $Bundle = new Bundle([new CheckerRule('one'), new Bundle([new CheckerRule('two'), new Rule('three', 'Acme', new IsFinal, 'So.')], 'inner')]);
    $Ratify = anything([
        $Bundle,
        new Replace(new CheckerRule('two', ['is' => 2]), 'So.'),
        new Omit(CheckerRule::class, 'one', 'So.'),
        new Omit(Rule::class, 'three', 'So.'),
        new Omit(Rule::class, 'three', 'So.'),
    ]);
    $printed = $Ratify->printed(withAsked: false);

    expect($Ratify->read(CheckerRule::class))->toEqual([new CheckerRule('two', ['is' => 2])])
        ->and($Ratify->read(Rule::class))->toBeEmpty()
        // With what was left out, as a preset may come to bring something else by that name.
        ->and(json_decode((string) json_encode($printed['omitted']), true))->toBe([
            ['type' => CheckerRule::class, 'key' => 'one', 'because' => 'So.', 'from' => 'definition', 'was' => [['value' => ['options' => []], 'from' => [Bundle::class]]]],
            ['type' => Rule::class, 'key' => 'three', 'because' => 'So.', 'from' => 'definition', 'was' => [
                ['value' => ['select' => ['in' => ['Acme']], 'expect' => [['isFinal' => true]], 'because' => 'So.', 'fix' => true, 'optional' => false], 'from' => [Bundle::class.' > '.Bundle::class]],
            ]],
        ])
        ->and($printed['replaced'])->toHaveCount(1);
});

it('takes with a value what it brought', function () {
    $Bundle = new Bundle([new ToolWithDefaults(['a', 'b'])]);

    expect(definition([$Bundle, new Replace(new ToolWithDefaults(['c']), 'So.')])->read(CheckerRule::class))->toEqual([new CheckerRule('c')])
        ->and(definition([$Bundle, new Omit(ToolWithDefaults::class, 'defaults', 'So.')])->read(CheckerRule::class))->toBeEmpty();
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

    expect(anything([$Outer])->read(CheckerRule::class))->toEqual([new CheckerRule('one', ['is' => 2])])
        // The definition brings the inner one itself, and has to settle it.
        ->and(mistakesOf(fn () => anything([$Outer, $Inner])))->toHaveCount(1)
        ->and(anything([$Outer, $Inner, new Omit(CheckerRule::class, 'one', 'So.')])->read(CheckerRule::class))->toBeEmpty()
        ->and(mistakesOf(fn () => anything([$Inner, new Bundle([new Omit(CheckerRule::class, 'one', 'So.')], 'other')])))->toHaveCount(1);
});

it('refuses a shape of a preset that would replace one of the definition', function () {
    $define = [new Shape('Acme\Rules', new HasSuffix('Rule')), new Bundle([new Shape('Acme\Rules\Open', [new HasSuffix('Open'), new IsFinal])])];
    $mistake = 'Acme\Rules\Open.hasSuffix, given by '.Bundle::class.", would replace Acme\\Rules.hasSuffix, given by the definition.\nA preset may change only what it brings. Settle it with a Replace or an Omit of the shape of Acme\\Rules\\Open.";
    $Replaced = anything([...$define, new Replace(new Shape('Acme\Rules\Open', new HasSuffix('Rule')), 'They are rules too.')]);

    expect(mistakesOf(fn () => anything($define)))->toBe([$mistake])
        // Only the slot that it names is replaced.
        ->and($Replaced->printed(false)['shapes'])->toHaveKey('Acme\Rules\Open')
        ->and(array_map(fn (Shape $Shape): int => count($Shape->expect), $Replaced->read(Shape::class)))->toBe([1, 1, 1])
        ->and(anything([...$define, new Omit(Shape::class, 'Acme\Rules\Open', 'So.')])->read(Shape::class))->toHaveCount(1)
        ->and(mistakesOf(fn () => anything([...$define, new Replace(new Shape('Acme\Rules\Open', [new HasSuffix('Rule'), new IsReadonly]), 'So.')])))
        ->toBe(['The Replace of '.Shape::class.' Acme\Rules\Open, by the definition, has isReadonly, which no preset asks there. Give the folder a Shape for that.'])
        // One that takes all that the preset asks there leaves nothing of it.
        ->and(anything([$define[0], new Bundle([new Shape('Acme\Rules\Open', new HasSuffix('Open'))]), new Replace(new Shape('Acme\Rules\Open', new HasSuffix('Rule')), 'So.')])->read(Shape::class))->toHaveCount(2);
});

it('settles two that only overlap with a shape for the folder that is in both', function () {
    $define = [new Shape('Acme\<Kind>\Google', new HasSuffix('A')), new Bundle([new Shape('Acme\Integrations\<System>', new HasSuffix('B'))])];

    expect(mistakesOf(fn () => anything($define)))->toHaveCount(1)
        ->and(mistakesOf(fn () => anything($define))[0])->toEndWith('Or give Acme\Integrations\Google a shape of its own.')
        ->and(mistakesOf(fn () => anything([...$define, new Shape('Acme\Integrations\Google', new HasSuffix('A'))])))->toBeEmpty();
});

it('takes a shape of a preset that replaces nothing', function (array $shapes) {
    // @phpstan-ignore argument.type (a data set has lists)
    expect(mistakesOf(fn () => anything([new Shape('Acme\Rules', new HasSuffix('Rule')), new Bundle($shapes)])))->toBeEmpty();
})->with([
    'one above' => [[new Shape('Acme', new HasSuffix('Thing'))]],
    'one beside' => [[new Shape('Acme\Actions\<A>', new HasSuffix('Thing'))]],
    'the same below' => [[new Shape('Acme\Rules\Open', new HasSuffix('Rule'))]],
    'another expectation' => [[new Shape('Acme\Rules\Open', new IsFinal)]],
    'two of its own' => [[new Shape('Acme\Actions', new HasSuffix('A')), new Shape('Acme\Actions\Deep', new HasSuffix('B'))]],
]);

it('refuses two presets that conflict, whichever is nearer, and lets one above another decide', function () {
    $One = new Bundle([new Shape('Acme', new HasSuffix('A'))], 'one');
    $Other = new Bundle([new Shape('Acme\Rules', new HasSuffix('B'))], 'other');

    expect(mistakesOf(fn () => anything([$One, $Other])))->toHaveCount(1)
        ->and(mistakesOf(fn () => anything([$One, $Other, new Replace(new Shape('Acme\Rules', new HasSuffix('B')), 'So.')])))->toBeEmpty()
        ->and(mistakesOf(fn () => anything([new Bundle([$One, new Shape('Acme\Rules', new HasSuffix('B'))], 'outer')])))->toBeEmpty()
        // The same preset brought by two others is one.
        ->and(mistakesOf(fn () => anything([new Bundle([new Bundle([...$One->define(), ...$Other->define()], 'both')], 'x'), new Bundle([new Bundle([...$One->define(), ...$Other->define()], 'both')], 'y')])))->toBeEmpty();
});

it('joins two shapes for one folder, slot by slot', function () {
    $Shape = new Shape('Acme\Integrations\<System>\Read', new HasSuffix('Call'), except: new Except('Acme\Integrations\<System>\Read\Old', 'So.'));
    $Bundle = new Bundle([new Shape('Acme\Integrations\<Region>\Read', [new HasSuffix('Call'), new MayUse('Acme\Integrations\<Region>\<Region>Client')], because: 'It is so.')]);
    $Ratify = anything([$Shape, $Bundle]);

    expect(askedOf($Ratify, ListCall::class))->toBe([
        'Acme\Integrations\<Region>\Read.mayUse' => ['mayUse' => [GoogleClient::class]],
        'Acme\Integrations\<System>\Read.hasSuffix' => ['hasSuffix' => 'Call'],
    ])
        ->and(asked($Ratify)->bounds[1]->because)->toBe('It is so.')
        ->and(mistakesOf(fn () => anything([new Shape('Acme', new HasSuffix('A')), new Bundle([new Shape('Acme', new HasSuffix('B'))])])))
        ->toBe(['Acme.hasSuffix is given by '.Bundle::class.' and by the definition. They differ, and must agree, or the definition has to have a Replace of it.']);
});

it('names what two presets of one class were given, when they clash', function () {
    $clash = fn (BackedEnum|string $one, BackedEnum|string $other): array => mistakesOf(fn () => anything([new StrictClasses($one), new StrictClasses($other)]));
    $advice = 'They differ, and must agree. For each to have its own, the preset has to put what it is given, such as a namespace, in the name.';

    expect($clash('Acme\Rules', Layer::calls))->toBe([Rule::class.' exceptions.suffix is given by '.StrictClasses::class.'("Acme\Rules") and by '.StrictClasses::class.'('.Layer::class."::calls). $advice"])
        ->and(mistakesOf(fn () => anything([new Bundle([new CheckerRule('a', ['is' => 1])]), new Bundle([new CheckerRule('a')])]))[0])->toContain(Bundle::class.'(array, "")');
});

it('names an anonymous preset without its file', function () {
    $Preset = new class implements Preset
    {
        public function define(): array
        {
            return [new Shape('Acme\Rules', new IsFinal)];
        }
    };

    expect((string) json_encode(anything([$Preset])))->toContain('"from":["Zerotoprod\\\\Ratify\\\\Preset@anonymous"]')->not->toContain('u0000');
});
