<?php

use Tests\Fixtures\Layer;
use Zerotoprod\Ratify\Expectation;
use Zerotoprod\Ratify\Expectations;
use Zerotoprod\Ratify\Kind;

it('fills in its names, and prints what it is', function (Expectation $Expectation, string $printed, string $slot, ?array $kinds) {
    $bound = $Expectation->bind(['A' => 'Mail']);
    $class = $Expectation::class;

    expect(json_encode($bound))->toBe($printed)
        ->and($bound->mentions())->toBeEmpty()
        ->and($Expectation->mentions())->toBe(str_contains($printed, 'Mail') ? ['A'] : [])
        ->and($class::slot())->toBe($slot)
        ->and($class::kinds())->toBe($kinds)
        ->and(json_decode($printed, true))->toHaveKey($class::name());
})->with(function () {
    $class = [Kind::Class_];
    $implementing = [Kind::Class_, Kind::Enum, Kind::Interface_];
    $using = [Kind::Class_, Kind::Enum, Kind::Trait_];
    $all = Kind::cases();

    return [
        [new Expectations\IsFinal, '{"isFinal":true}', 'isFinal', $class],
        [new Expectations\IsReadonly, '{"isReadonly":true}', 'isReadonly', $class],
        [new Expectations\IsInvokable, '{"isInvokable":true}', 'isInvokable', $all],
        [new Expectations\HasNoConstructor, '{"hasNoConstructor":true}', 'hasNoConstructor', [Kind::Class_, Kind::Interface_, Kind::Trait_]],
        [new Expectations\MustExtend(null), '{"mustExtend":null}', 'mustExtend', $class],
        [new Expectations\MustExtend('<A>Base'), '{"mustExtend":"MailBase"}', 'mustExtend', $class],
        [new Expectations\MayNotExtend('<A>'), '{"mayNotExtend":["Mail"]}', 'mayNotExtend', $class],
        [new Expectations\MustImplement('<A>'), '{"mustImplement":["Mail"]}', 'mustImplement', $implementing],
        [new Expectations\MayNotImplement('<A>'), '{"mayNotImplement":["Mail"]}', 'mayNotImplement', $implementing],
        [new Expectations\UsesTraits('<A>'), '{"usesTraits":["Mail"]}', 'usesTraits', $using],
        [new Expectations\HasAttributes(['<A>']), '{"hasAttributes":["Mail"]}', 'hasAttributes', $all],
        [new Expectations\LacksAttributes(['<A>']), '{"lacksAttributes":["Mail"]}', 'lacksAttributes', $all],
        [new Expectations\HasSuffix('<A>'), '{"hasSuffix":"Mail"}', 'hasSuffix', $all],
        [new Expectations\LacksSuffix('<A>'), '{"lacksSuffix":["Mail"]}', 'lacksSuffix', $all],
        [new Expectations\HasMethods(['<A>']), '{"hasMethods":["Mail"]}', 'hasMethods', $all],
        [new Expectations\NoPublicMethodsBesides(['<A>']), '{"noPublicMethodsBesides":["Mail"]}', 'noPublicMethodsBesides', $all],
        [new Expectations\Returns('<A>', of: 'send<A>'), '{"returns":{"value":"Mail","of":["sendMail"]}}', 'returns', $all],
        [new Expectations\ParametersInjected(['<A>' => '<A>']), '{"parametersInjected":{"Mail":"Mail"}}', 'parametersInjected', $using],
        [new Expectations\ParametersOrdered(['<A>']), '{"parametersOrdered":["Mail"]}', 'parametersOrdered', $using],
        [new Expectations\MayUse(['<A>']), '{"mayUse":["Mail"]}', 'mayUse', null],
        [new Expectations\MayNotUse(['<A>']), '{"mayNotUse":["Mail"]}', 'mayNotUse', null],
        [new Expectations\UsedOnlyBy(['<A>']), '{"usedOnlyBy":["Mail"]}', 'usedOnlyBy', null],
        [new Expectations\IsKind(Kind::Enum), '{"isKind":"enum"}', 'isKind', null],
        [new Expectations\IsKind(Kind::Enum, 'string'), '{"isKind":{"value":"enum","backing":"string"}}', 'isKind', null],
        [new Expectations\MayNotBeKind(Kind::Trait_), '{"mayNotBeKind":["trait"]}', 'mayNotBeKind', null],
    ];
});

it('takes a case, and one where a list is, as their values', function () {
    expect(new Expectations\MayUse(Layer::rules))->toEqual(new Expectations\MayUse(['Acme\Rules']))
        ->and(new Expectations\MayUse([Layer::calls, '\Psr\Http'])->bind(['System' => 'Google'])->values)->toBe(['Acme\Integrations\Google\Read', 'Psr\Http']);
});

it('says what it cannot be met with', function (Expectation $one, Expectation $other, bool $contradicts) {
    expect($one->contradicts($other) || $other->contradicts($one))->toBe($contradicts);
})->with([
    'two suffixes' => [new Expectations\HasSuffix('Rule'), new Expectations\HasSuffix('Handler'), true],
    'one suffix in another' => [new Expectations\HasSuffix('Rule'), new Expectations\HasSuffix('StrictRule'), false],
    'a suffix that may not be' => [new Expectations\LacksSuffix('Rule'), new Expectations\HasSuffix('StrictRule'), true],
    'a suffix that may be' => [new Expectations\LacksSuffix('StrictRule'), new Expectations\HasSuffix('Rule'), false],
    'a parent and none' => [new Expectations\MustExtend(null), new Expectations\MustExtend('A'), true],
    'a parent that may not be' => [new Expectations\MayNotExtend('a'), new Expectations\MustExtend('A'), true],
    // One may extend the other.
    'two parents' => [new Expectations\MustExtend('A'), new Expectations\MustExtend('B'), false],
    'an interface that may not be' => [new Expectations\MayNotImplement('A'), new Expectations\MustImplement('A'), true],
    'two interfaces' => [new Expectations\MustImplement('B'), new Expectations\MustImplement('A'), false],
    'two kinds' => [new Expectations\IsKind(Kind::Enum), new Expectations\IsKind(Kind::Class_), true],
    'two backings' => [new Expectations\IsKind(Kind::Enum, 'int'), new Expectations\IsKind(Kind::Enum, 'string'), true],
    'any backing' => [new Expectations\IsKind(Kind::Enum), new Expectations\IsKind(Kind::Enum, 'string'), false],
    'a kind that may not be' => [new Expectations\MayNotBeKind(Kind::Enum), new Expectations\IsKind(Kind::Enum), true],
    'two types of one method' => [new Expectations\Returns('int', of: ['run', 'stop']), new Expectations\Returns('string', of: 'Run'), true],
    'two types of two methods' => [new Expectations\Returns('int', of: 'run'), new Expectations\Returns('string', of: 'stop'), false],
    'one type of one method' => [new Expectations\Returns('int', of: 'run'), new Expectations\Returns('int', of: 'run'), false],
    'what has nothing to do with it' => [new Expectations\IsFinal, new Expectations\IsReadonly, false],
]);
