<?php

use Acme\Rules\OpenRule;
use Tests\Fixtures\Anything;
use Tests\Fixtures\Checker;
use Tests\Fixtures\Layer;
use Tests\Interop\Fixes;
use Zerotoprod\Ratify\Bound;
use Zerotoprod\Ratify\Exemption;
use Zerotoprod\Ratify\Expectations\HasSuffix;
use Zerotoprod\Ratify\Expectations\IsFinal;
use Zerotoprod\Ratify\Expectations\UsedOnlyBy;
use Zerotoprod\Ratify\ExternalTool;
use Zerotoprod\Ratify\Kind;
use Zerotoprod\Ratify\Ratify;
use Zerotoprod\Ratify\Rule;
use Zerotoprod\Ratify\Selectors\Implementing;
use Zerotoprod\Ratify\Shape;
use Zerotoprod\Ratify\Subject;

it('refuses what only a tool that fixes takes, as it says nothing of what it leaves', function () {
    $define = [new Fixes('fixer', [IsFinal::class]), new Shape('Acme\Rules', new IsFinal)];

    expect(mistakesOf(fn () => definition($define)))->toHaveCount(1)
        // Another tool may look elsewhere, and then nobody checks it here.
        ->and(problemsOf(definition([...$define, new Checker(['lib'])])))->toHaveCount(1)
        ->and(problemsOf(definition([...$define, new Checker(['src'])])))->toBeEmpty();
});

it('gives a tool what it may fix, and nothing else', function (Shape|Rule $Asks, ?Exemption $Exemption, array $rules) {
    $Ratify = anything([new Fixes('fixer', [IsFinal::class]), $Asks, ...$Exemption === null ? [] : [$Exemption]]);
    $Subject = new Subject(project().'/src/Rules/OpenRule.php', OpenRule::class, Kind::Class_, interfaces: ['Gone'], unresolved: ['Gone']);

    expect(array_map(fn (Bound $Bound): string => $Bound->rule, $Ratify->fixesFor($Ratify->tool(Fixes::class), $Subject)))->toBe($rules);
})->with([
    'what it fixes' => [new Shape('Acme\Rules', [new IsFinal, new HasSuffix('Rule')]), null, ['Acme\Rules.isFinal']],
    'without permission' => [new Shape('Acme\Rules', new IsFinal, fix: false), null, []],
    'exempt' => [new Shape('Acme\Rules', new IsFinal), new Exemption(IsFinal::class, Layer::rules, 'So.'), []],
    'undecided' => [new Rule('handlers', new Implementing('Acme\Handler'), new IsFinal, 'So.'), null, []],
]);

it('gives nothing to fix where the tool does not look', function () {
    $Ratify = anything([new Fixes('fixer', [IsFinal::class], ['src/Actions']), new Shape('Acme\Rules', new IsFinal)]);

    expect($Ratify->fixesFor($Ratify->tool(Fixes::class), new Subject('src/Rules/OpenRule.php', OpenRule::class, Kind::Class_)))->toBeEmpty();
});

it('has another fingerprint for another definition, and the same for the same one elsewhere', function () {
    $one = fn (string $root, bool $fix = true): string => anything([new Shape('Acme\Rules', new IsFinal, fix: $fix)], $root)->fingerprint();
    $elsewhere = folderWith(['src/Rules/Other.php' => '<?php']);

    expect($one(project()))->toBe($one($elsewhere))
        ->not->toBe($one(project(), false));
});

it('takes a value for the same names in every tool', function (string $value, string $symbol, bool $isNamed) {
    expect(Ratify::names($value, $symbol))->toBe($isNamed);
})->with([
    ['Acme\Rules', OpenRule::class, true],
    ['Acme\Rules', '\Acme\Rules', true],
    [OpenRule::class, OpenRule::class, true],
    ['Acme\Rules', 'Acme\RulesOfOld\OpenRule', false],
    ['Acme\*\Open*', OpenRule::class, true],
    ['strlen', 'strlen', true],
]);

it('reports what can be broken in a file that no tool looks at', function (bool $hasAnother, bool $isPlanted, array $problems) {
    $Part = new ExternalTool('part', [UsedOnlyBy::class], ['src'], ['src/Actions']);
    $Ratify = definition([$Part, ...$hasAnother ? [new Anything] : [], new Shape('Acme\Rules', new UsedOnlyBy('Acme\Actions'))], $isPlanted ? ['src/Actions'] : []);

    expect(problemsOf($Ratify))->toBe($problems);
})->with([
    'one sees all' => [true, false, []],
    // It reaches the class that is protected, and not what may use it.
    'none sees all' => [false, false, [
        'unreached: Acme\Rules.usedOnlyBy can be broken in any file, and no tool that checks it looks at all of them. One that is missed is src/Actions/SendAction.php.',
    ]],
    'what is planted does not count' => [false, true, []],
]);
