<?php

use Random\Engine\Mt19937;
use Random\Randomizer;
use Tests\Fixtures\Checker;
use Tests\Fixtures\CheckerRule;
use Tests\Fixtures\Joined;
use Tests\Fixtures\Layer;
use Tests\Fixtures\Loop;
use Tests\Fixtures\Named;
use Tests\Fixtures\Preset;
use Tests\Fixtures\Reader;
use Zerotoprod\Ratify\Contribution;
use Zerotoprod\Ratify\PluginSet;
use Zerotoprod\Ratify\Tool;

/** @return list<string> what is in it, in an order of its own */
function sortedKeys(PluginSet $PluginSet): array
{
    $keys = array_map(fn (Contribution $Contribution): string => $Contribution::class." {$Contribution->key()}", $PluginSet->read(Contribution::class));
    sort($keys);

    return $keys;
}

it('has what a preset brings, however deep', function () {
    $PluginSet = new PluginSet([new Reader, new Preset([new CheckerRule('one'), new Preset([new CheckerRule('two')])])]);

    expect($PluginSet->read(CheckerRule::class))->toEqual([new CheckerRule('one'), new CheckerRule('two')]);
});

it('takes a tool from a preset', function () {
    expect(new PluginSet([new CheckerRule('one'), new Preset([new Reader])])->read(Tool::class))->toEqual([new Reader]);
});

it('counts one that is given twice once', function () {
    $PluginSet = new PluginSet([
        new Reader, new Reader,
        new CheckerRule('one', ['in' => Layer::rules, 'strict' => true]),
        // The order of named keys says nothing.
        new Preset([new CheckerRule('one', ['strict' => true, 'in' => Layer::rules])]),
    ]);

    expect($PluginSet->read(CheckerRule::class))->toHaveCount(1)->and($PluginSet->read(Tool::class))->toHaveCount(1);
});

it('refuses two that differ, and names who brought each', function (mixed $first, mixed $second) {
    $plugins = [new Reader, new CheckerRule('one', ['is' => $first]), new Preset([new Preset([new CheckerRule('one', ['is' => $second])])])];
    $message = CheckerRule::class.' one is given by the definition and by '.Preset::class.' > '.Preset::class.'. They differ, and must agree.';

    expect(fn () => new PluginSet($plugins))->toThrow(InvalidArgumentException::class, $message);
})->with([
    'what == calls equal' => [true, 'no'],
    'a number and its string' => [1, '1'],
    'another order of a list' => [['a', 'b'], ['b', 'a']],
    'more in a list' => [['a'], ['a', 'b']],
    'other keys' => [['a' => 1], ['b' => 1]],
    'a list and what only looks like it' => [['a', 'b'], [1 => 'b', 0 => 'a']],
    'null and nothing' => [['a' => null], ['b' => null]],
    'two cases' => [Layer::rules, Layer::calls],
    'two objects' => [new CheckerRule('a'), new CheckerRule('b')],
    'objects of two classes' => [new Preset, new Loop],
    'two closures' => [fn () => fn (): int => 1, fn () => fn (): int => 1],
]);

it('refuses one tool with two settings', function () {
    new PluginSet([new Checker(['src']), new Preset([new Checker(['app'])])]);
})->throws(InvalidArgumentException::class, 'Checker checker is given by the definition and by');

it('refuses two tools with one name', function () {
    new PluginSet([new Checker(['src']), new Reader('checker')]);
})->throws(InvalidArgumentException::class, Reader::class.' and '.Checker::class.' are both named checker.');

it('lets a type say how several combine', function () {
    expect(new PluginSet([new Reader, new Joined(['b']), new Joined(['a', 'b'])])->read(Joined::class))->toEqual([new Joined(['a', 'b'])]);
});

it('is the same for any order', function () {
    $plugins = [
        new Reader, new Checker(['src']), new CheckerRule('one'), new CheckerRule('two', ['strict' => true]), new Joined(['b']),
        new Preset([new Joined(['a']), new CheckerRule('two', ['strict' => true]), new CheckerRule('three')]),
    ];
    $PluginSet = new PluginSet($plugins);

    foreach (range(1, 20) as $seed) {
        $shuffled = new Randomizer(new Mt19937($seed))->shuffleArray($plugins);
        $Shuffled = new PluginSet($shuffled);

        expect(sortedKeys($Shuffled))->toBe(sortedKeys($PluginSet))
            ->and($Shuffled->read(Joined::class))->toEqual([new Joined(['a', 'b'])]);
    }
});

it('refuses a contribution that no tool reads', function () {
    expect(fn () => new PluginSet([new CheckerRule('one')]))
        ->toThrow(InvalidArgumentException::class, CheckerRule::class.' one, given by the definition, is read by none of the tools: .')
        ->and(fn () => new PluginSet([new Checker(['src']), new Preset([new Joined(['a'])])]))
        ->toThrow(InvalidArgumentException::class, Joined::class.' joined, given by '.Preset::class.', is read by none of the tools: checker.');
});

it('does not ask that a preset is read, or that it brings anything', function () {
    expect(new PluginSet([new Preset])->read(Contribution::class))->toBeEmpty();
});

it('refuses a plugin that brings itself', function () {
    new PluginSet([new Loop]);
})->throws(InvalidArgumentException::class, Loop::class.' brings itself, by '.Loop::class.' > '.Preset::class.'.');

it('takes a preset within another of its class', function () {
    $PluginSet = new PluginSet([new Reader, new Preset([new Preset([new CheckerRule('one')]), new Preset([new CheckerRule('one')])])]);

    expect($PluginSet->read(CheckerRule::class))->toEqual([new CheckerRule('one')]);
});

it('finds what implements an interface', function () {
    $PluginSet = new PluginSet([new Reader, new CheckerRule('one'), new Joined(['a'])]);

    expect($PluginSet->read(Named::class))->toEqual([new CheckerRule('one'), new Joined(['a'])]);
});
