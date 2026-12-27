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
        ->and($class::appliesTo())->toBe($kinds)
        ->and(json_decode($printed, true))->toHaveKey($class::name());
})->with(function () {
    $class = [Kind::Class_];
    $implementing = [Kind::Class_, Kind::Enum, Kind::Interface_];
    $using = [Kind::Class_, Kind::Enum, Kind::Trait_];
    $all = Kind::cases();

    return [
        [new Expectations\BeFinal, '{"beFinal":true}', 'beFinal', $class],
        [new Expectations\BeReadonly, '{"beReadonly":true}', 'beReadonly', $class],
        [new Expectations\BeInvokable, '{"beInvokable":true}', 'beInvokable', $all],
        [new Expectations\HaveNoConstructor, '{"haveNoConstructor":true}', 'haveNoConstructor', [Kind::Class_, Kind::Interface_, Kind::Trait_]],
        [new Expectations\ExtendNothing, '{"extendNothing":true}', 'extend', $class],
        [new Expectations\Extend('<A>Base'), '{"extend":"MailBase"}', 'extend', $class],
        [new Expectations\NotExtend('<A>'), '{"notExtend":["Mail"]}', 'notExtend', $class],
        [new Expectations\Implement('<A>'), '{"implement":["Mail"]}', 'implement', $implementing],
        [new Expectations\NotImplement('<A>'), '{"notImplement":["Mail"]}', 'notImplement', $implementing],
        [new Expectations\UseTraits('<A>'), '{"useTraits":["Mail"]}', 'useTraits', $using],
        [new Expectations\HaveAttributes(['<A>']), '{"haveAttributes":["Mail"]}', 'haveAttributes', $all],
        [new Expectations\NotHaveAttributes(['<A>']), '{"notHaveAttributes":["Mail"]}', 'notHaveAttributes', $all],
        [new Expectations\HavePrefix('<A>'), '{"havePrefix":"Mail"}', 'havePrefix', $all],
        [new Expectations\HaveFolderPrefix('<A>', below: 'Acme\<A>'), '{"haveFolderPrefix":{"value":"Mail","below":"Acme\\\\Mail"}}', 'haveFolderPrefix', $all],
        [new Expectations\HaveSuffix('<A>'), '{"haveSuffix":"Mail"}', 'haveSuffix', $all],
        [new Expectations\NotHaveSuffix('<A>'), '{"notHaveSuffix":["Mail"]}', 'notHaveSuffix', $all],
        [new Expectations\HaveMethods(['<A>']), '{"haveMethods":["Mail"]}', 'haveMethods', $all],
        [new Expectations\HaveNoPublicMethodsBesides(['<A>']), '{"haveNoPublicMethodsBesides":["Mail"]}', 'haveNoPublicMethodsBesides', $all],
        [new Expectations\HaveReturnType('<A>', on: 'send<A>'), '{"haveReturnType":{"value":"Mail","on":["sendMail"]}}', 'haveReturnType', $all],
        [new Expectations\HaveParameterAttributes(['<A>' => '<A>']), '{"haveParameterAttributes":{"Mail":"Mail"}}', 'haveParameterAttributes', $using],
        [new Expectations\OrderParametersBy(['<A>']), '{"orderParametersBy":["Mail"]}', 'orderParametersBy', $using],
        [new Expectations\UseOnly(['<A>']), '{"useOnly":["Mail"]}', 'useOnly', null],
        [new Expectations\NotUse(['<A>']), '{"notUse":["Mail"]}', 'notUse', null],
        [new Expectations\BeUsedOnlyBy(['<A>']), '{"beUsedOnlyBy":["Mail"]}', 'beUsedOnlyBy', null],
        [new Expectations\BeOfKind(Kind::Enum), '{"beOfKind":"enum"}', 'beOfKind', null],
        [new Expectations\BeOfKind(Kind::Enum, 'string'), '{"beOfKind":{"value":"enum","backedBy":"string"}}', 'beOfKind', null],
        [new Expectations\NotBeOfKind(Kind::Trait_), '{"notBeOfKind":["trait"]}', 'notBeOfKind', null],
    ];
});

it('says what it asks, as it follows must', function (Expectation $Expectation, string $words) {
    expect($Expectation->describe())->toBe($words);
})->with([
    [new Expectations\BeFinal, 'be final'],
    [new Expectations\BeReadonly, 'be readonly'],
    [new Expectations\BeInvokable, 'be invokable'],
    [new Expectations\BeOfKind(Kind::Enum), 'be of kind enum'],
    [new Expectations\BeOfKind(Kind::Enum, 'string'), 'be of kind enum, backed by string'],
    [new Expectations\NotBeOfKind(Kind::Trait_, Kind::Enum), 'not be of kind trait or enum'],
    [new Expectations\HavePrefix('Middleware'), 'have prefix Middleware'],
    [new Expectations\HaveFolderPrefix('Middleware', below: '\Acme\Http'), 'have folder prefix Middleware below Acme\Http'],
    [new Expectations\HaveSuffix('Rule'), 'have suffix Rule'],
    [new Expectations\NotHaveSuffix('A', 'B', 'C'), 'not have suffix A, B or C'],
    [new Expectations\HaveAttributes('A', 'B'), 'have attributes A and B'],
    [new Expectations\NotHaveAttributes('A'), 'not have attributes A'],
    [new Expectations\HaveMethods('run'), 'have methods run'],
    [new Expectations\HaveNoConstructor, 'have no constructor'],
    [new Expectations\HaveNoPublicMethodsBesides('run', 'stop'), 'have no public methods besides run and stop'],
    [new Expectations\HaveNoPublicMethodsBesides, 'have no public methods'],
    [new Expectations\HaveReturnType('?int', on: ['run', 'stop']), 'have return type ?int on run and stop'],
    [new Expectations\Extend('Acme\Base'), 'extend Acme\Base'],
    [new Expectations\ExtendNothing, 'extend nothing'],
    [new Expectations\NotExtend('A', 'B'), 'not extend A or B'],
    [new Expectations\Implement('A', 'B'), 'implement A and B'],
    [new Expectations\NotImplement('A'), 'not implement A'],
    [new Expectations\UseTraits('A'), 'use traits A'],
    [new Expectations\HaveParameterAttributes(['Acme\Config' => 'Config', 'Acme\User' => 'Current']), 'have attribute Config on parameters from Acme\Config and attribute Current on parameters from Acme\User'],
    [new Expectations\OrderParametersBy('A', 'B'), 'order parameters by A, then B'],
    [new Expectations\UseOnly('A', 'B'), 'use only A and B'],
    [new Expectations\UseOnly, 'use nothing but itself'],
    [new Expectations\NotUse('Acme\Database'), 'not use Acme\Database'],
    [new Expectations\BeUsedOnlyBy('A'), 'be used only by A'],
    [new Expectations\BeUsedOnlyBy, 'be used by nothing else'],
]);

it('takes a case, and one where a list is, as their values', function () {
    expect(new Expectations\UseOnly(Layer::rules))->toEqual(new Expectations\UseOnly(['Acme\Rules']))
        ->and(new Expectations\UseOnly([Layer::calls, '\Psr\Http'])->bind(['System' => 'Google'])->values)->toBe(['Acme\Integrations\Google\Read', 'Psr\Http']);
});

it('says what it cannot be met with', function (Expectation $one, Expectation $other, bool $contradicts) {
    expect($one->contradicts($other) || $other->contradicts($one))->toBe($contradicts);
})->with([
    'two prefixes' => [new Expectations\HavePrefix('Rule'), new Expectations\HavePrefix('Handler'), true],
    'one prefix in another' => [new Expectations\HavePrefix('Rule'), new Expectations\HavePrefix('RuleStrict'), false],
    'two suffixes' => [new Expectations\HaveSuffix('Rule'), new Expectations\HaveSuffix('Handler'), true],
    'one suffix in another' => [new Expectations\HaveSuffix('Rule'), new Expectations\HaveSuffix('StrictRule'), false],
    'a suffix that may not be' => [new Expectations\NotHaveSuffix('Rule'), new Expectations\HaveSuffix('StrictRule'), true],
    'a suffix that may be' => [new Expectations\NotHaveSuffix('StrictRule'), new Expectations\HaveSuffix('Rule'), false],
    'a parent and none' => [new Expectations\ExtendNothing, new Expectations\Extend('A'), true],
    'a parent that may not be' => [new Expectations\NotExtend('a'), new Expectations\Extend('A'), true],
    // One may extend the other.
    'two parents' => [new Expectations\Extend('A'), new Expectations\Extend('B'), false],
    'an interface that may not be' => [new Expectations\NotImplement('A'), new Expectations\Implement('A'), true],
    'two interfaces' => [new Expectations\Implement('B'), new Expectations\Implement('A'), false],
    'two kinds' => [new Expectations\BeOfKind(Kind::Enum), new Expectations\BeOfKind(Kind::Class_), true],
    'two backings' => [new Expectations\BeOfKind(Kind::Enum, 'int'), new Expectations\BeOfKind(Kind::Enum, 'string'), true],
    'any backing' => [new Expectations\BeOfKind(Kind::Enum), new Expectations\BeOfKind(Kind::Enum, 'string'), false],
    'a kind that may not be' => [new Expectations\NotBeOfKind(Kind::Enum), new Expectations\BeOfKind(Kind::Enum), true],
    'two types of one method' => [new Expectations\HaveReturnType('int', on: ['run', 'stop']), new Expectations\HaveReturnType('string', on: 'Run'), true],
    'two types of two methods' => [new Expectations\HaveReturnType('int', on: 'run'), new Expectations\HaveReturnType('string', on: 'stop'), false],
    'one type of one method' => [new Expectations\HaveReturnType('int', on: 'run'), new Expectations\HaveReturnType('int', on: 'run'), false],
    'what has nothing to do with it' => [new Expectations\BeFinal, new Expectations\BeReadonly, false],
]);

it('asks the folders below a namespace, and not the class', function (string $class, bool $isKept) {
    expect(new Expectations\HaveFolderPrefix('Mail', below: 'Acme\Http')->matches($class))->toBe($isKept);
})->with([
    'a class of the folder itself' => ['Acme\Http\Plain', true],
    'folders that keep it' => ['\Acme\Http\MailOne\MailTwo\Plain', true],
    'one that does not' => ['Acme\Http\MailOne\Two\MailThree', false],
    'what is not below it' => ['Acme\Https\Two\Plain', true],
]);

it('says which attributes a parameter needs', function (string $class, array $attributes) {
    $Expectation = new Expectations\HaveParameterAttributes([
        'Acme\Settings' => 'Config', 'Acme\Settings\Mail' => 'Mail', 'Acme\*\Current' => 'Current', 'Acme\Settings\<Name>' => 'Config',
    ]);

    expect($Expectation->attributesFor($class))->toBe($attributes);
})->with([
    'a namespace' => ['Acme\Settings\Queue', ['Config']],
    'a class, and its namespace' => ['Acme\Settings\Mail', ['Config', 'Mail']],
    'a *' => ['Acme\User\Current', ['Current']],
    'another case' => ['acme\settings\mail', ['Config', 'Mail']],
    'none' => ['Acme\Other', []],
]);
