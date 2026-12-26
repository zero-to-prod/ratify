<?php

use Zerotoprod\Ratify\Expectation;
use Zerotoprod\Ratify\Expectations;
use Zerotoprod\Ratify\Finding;
use Zerotoprod\Ratify\Kind;
use Zerotoprod\Ratify\Resolution;
use Zerotoprod\Ratify\Rule;
use Zerotoprod\Ratify\Selectors\In;
use Zerotoprod\Ratify\Subject;

/** @param  list<Expectation>  $expect */
function rule(string $name = 'final', string $in = 'Acme', array $expect = [new Expectations\IsFinal], string $because = 'It is so.', bool $optional = false): Rule
{
    // @phpstan-ignore argument.type (one that is refused is empty)
    return new Rule($name, new In($in), $expect, $because, optional: $optional);
}

it('refuses a rule that cannot be used', function (Closure $make, string $message) {
    expect($make)->toThrow(InvalidArgumentException::class, $message);
})->with([
    'no name' => [fn () => rule(name: ''), 'is not the name of a rule'],
    'a colon' => [fn () => rule(name: 'a:b'), 'is not the name of a rule'],
    'no reason' => [fn () => rule(because: ''), 'final does not say why'],
    'nothing expected' => [fn () => rule(expect: []), 'final expects nothing'],
    'a name that is not captured' => [fn () => rule(in: 'Acme\<A>', expect: [new Expectations\HasSuffix('<A><B>')]), 'final expects <B>'],
]);

it('is one rule when two are the same', function () {
    expect(Rule::combine([rule(), rule()]))->toEqual(rule())
        ->and(fn () => Rule::combine([rule(), rule(in: 'Other')]))->toThrow(InvalidArgumentException::class)
        ->and(rule())->key()->toBe('final')->plugins()->toBe([])
        ->and(json_encode(rule()))->toBe('{"select":{"in":["Acme"]},"expect":[{"expectation":"Zerotoprod\\\\Ratify\\\\Expectations\\\\IsFinal"}],"because":"It is so.","fix":true,"optional":false,"tip":null}');
});

it('tells a finding by what it is, not by what it says', function () {
    $Finding = new Finding('final', 'IsFinal', 'src/One.php', 'One', 'Make it final.', 3);

    expect($Finding->identity())->toBe(new Finding('final', 'IsFinal', 'src/One.php', 'One')->identity())
        ->not->toBe(new Finding('final', 'IsFinal', 'src/One.php')->identity())
        ->and($Finding->jsonSerialize())->toBe(['rule' => 'final', 'expectation' => 'IsFinal', 'path' => 'src/One.php', 'symbol' => 'One', 'message' => 'Make it final.', 'line' => 3]);
});

it('fills in the names of each expectation', function (Expectation $Expectation, array $properties) {
    $bound = $Expectation->bind(['A' => 'Mail']);

    expect($Expectation->mentions())->toBe($properties === [] ? [] : ['A'])
        ->and($bound->jsonSerialize())->toBe(['expectation' => $Expectation::class, ...$properties])
        ->and($bound->mentions())->toBeEmpty();
})->with([
    [new Expectations\IsFinal, []], [new Expectations\IsReadonly, []], [new Expectations\IsInvokable, []], [new Expectations\HasNoConstructor, []],
    [new Expectations\ExtendsNothing, []],
    [new Expectations\IsKind('<A>'), ['kind' => 'Mail']],
    [new Expectations\Extending('<A>Base'), ['class' => 'MailBase']],
    [new Expectations\Implementing('<A>'), ['class' => 'Mail']],
    [new Expectations\UsesTraits(['<A>']), ['classes' => ['Mail']]],
    [new Expectations\HasAttributes(['<A>']), ['classes' => ['Mail']]],
    [new Expectations\LacksAttributes(['<A>']), ['classes' => ['Mail']]],
    [new Expectations\HasSuffix('<A>'), ['suffix' => 'Mail']],
    [new Expectations\LacksSuffix('<A>'), ['suffix' => 'Mail']],
    [new Expectations\HasMethods(['<A>']), ['methods' => ['Mail']]],
    [new Expectations\NoPublicMethodsBesides(['<A>']), ['methods' => ['Mail']]],
    [new Expectations\Returns('<A>'), ['type' => 'Mail']],
    [new Expectations\ParametersInjected(['Acme\<A>' => '<A>']), ['inject' => ['Acme\Mail' => 'Mail']]],
    [new Expectations\ParametersOrdered(['<A>']), ['attributes' => ['Mail']]],
    [new Expectations\MayUse(['<A>']), ['names' => ['Mail']]],
    [new Expectations\MayNotUse(['<A>']), ['names' => ['Mail']]],
    [new Expectations\UsedOnlyBy(['<A>']), ['names' => ['Mail']]],
    [new Expectations\MayNotBeKind('<A>'), ['value' => 'Mail']],
    [new Expectations\MayNotHaveSuffix('<A>'), ['value' => 'Mail']],
    [new Expectations\MayNotExtend('<A>'), ['value' => 'Mail']],
    [new Expectations\MayNotImplement('<A>'), ['value' => 'Mail']],
]);

it('gives each subject its captures, without what is exempt', function () {
    $subjects = [new Subject('b.php', 'Acme\Mail\Two', Kind::Class_), new Subject('a.php', 'Acme\Google\One', Kind::Class_), new Subject('c.php')];
    $rules = [
        rule('suffix', 'Acme\<A>', [new Expectations\HasSuffix('<A>'), new Expectations\IsFinal]),
        rule('final'),
        rule('gone', 'Other'),
        rule('may', 'Other', optional: true),
    ];
    $Resolution = new Resolution($rules, $subjects, ['final' => ['a.php'], 'suffix:IsFinal' => ['b.php']]);
    $bound = array_map(fn ($Bound): array => [$Bound->Rule->name, $Bound->Subject->path, ((array) $Bound->Expectation->jsonSerialize())['suffix'] ?? null, $Bound->captures], $Resolution->bound());

    expect($bound)->toBe([
        ['final', 'b.php', null, []],
        ['suffix', 'a.php', 'Google', ['A' => 'Google']],
        ['suffix', 'a.php', null, ['A' => 'Google']],
        ['suffix', 'b.php', 'Mail', ['A' => 'Mail']],
    ])
        ->and($Resolution->dead())->toBe(['gone'])
        ->and(array_keys($Resolution->asked()))->toBe(['a.php', 'b.php', 'c.php'])
        ->and($Resolution->asked()['c.php'])->toBe(['' => []])
        ->and($Resolution->asked()['b.php']['Two'] ?? [])->toHaveCount(2)
        ->and(new Resolution(array_reverse($rules), array_reverse($subjects), ['final' => ['a.php'], 'suffix:IsFinal' => ['b.php']])->asked())->toBe($Resolution->asked());
});
