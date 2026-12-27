<?php

use Acme\Rules\OpenRule;
use Tests\Fixtures\Anything;
use Tests\Fixtures\Layer;
use Tests\Fixtures\StyleChecker;
use Tests\Interop\Fixes;
use Zerotoprod\Ratify\ClassesIn;
use Zerotoprod\Ratify\EveryClass;
use Zerotoprod\Ratify\Exempt;
use Zerotoprod\Ratify\Expectations\BeFinal;
use Zerotoprod\Ratify\Expectations\BeUsedOnlyBy;
use Zerotoprod\Ratify\Expectations\HaveSuffix;
use Zerotoprod\Ratify\ExternalTool;
use Zerotoprod\Ratify\Kind;
use Zerotoprod\Ratify\Ratify;
use Zerotoprod\Ratify\Requirement;
use Zerotoprod\Ratify\Selectors\Implementing;
use Zerotoprod\Ratify\Subject;

it('refuses what only a tool that fixes takes, as it says nothing of what it leaves', function () {
    $define = [new Fixes('fixer', [BeFinal::class]), new ClassesIn('Acme\Rules', must: new BeFinal)];

    expect(mistakesOf(fn () => definition($define)))->toHaveCount(1)
        // Another tool may look elsewhere, and then nobody checks it here.
        ->and(problemsOf(definition([...$define, new StyleChecker(['lib'])])))->toHaveCount(1)
        ->and(problemsOf(definition([...$define, new StyleChecker(['src'])])))->toBeEmpty();
});

it('gives a tool what it may fix, and nothing else', function (ClassesIn|EveryClass $Asks, ?Exempt $Exempt, array $rules) {
    $Ratify = anything([new Fixes('fixer', [BeFinal::class]), $Asks, ...$Exempt === null ? [] : [$Exempt]]);
    $Subject = new Subject(project().'/src/Rules/OpenRule.php', OpenRule::class, Kind::Class_, interfaces: ['Gone'], unresolved: ['Gone']);

    expect(array_map(fn (Requirement $Requirement): string => $Requirement->rule, $Ratify->fixesFor($Ratify->tool(Fixes::class), on: $Subject)))->toBe($rules);
})->with([
    'what it fixes' => [new ClassesIn('Acme\Rules', must: [new BeFinal, new HaveSuffix('Rule')]), null, ['Acme\Rules.beFinal']],
    'without permission' => [new ClassesIn('Acme\Rules', must: new BeFinal, mayAutoFix: false), null, []],
    'exempt' => [new ClassesIn('Acme\Rules', must: new BeFinal), new Exempt(Layer::rules, from: BeFinal::class, because: 'So.'), []],
    'undecided' => [new EveryClass(new Implementing('Acme\Handler'), must: new BeFinal, because: 'So.', name: 'handlers'), null, []],
]);

it('gives nothing to fix where the tool does not look', function () {
    $Ratify = anything([new Fixes('fixer', [BeFinal::class], ['src/Actions']), new ClassesIn('Acme\Rules', must: new BeFinal)]);

    expect($Ratify->fixesFor($Ratify->tool(Fixes::class), on: new Subject('src/Rules/OpenRule.php', OpenRule::class, Kind::Class_)))->toBeEmpty();
});

it('has another fingerprint for another definition, and the same for the same one elsewhere', function () {
    $one = fn (string $root, bool $fix = true): string => anything([new ClassesIn('Acme\Rules', must: new BeFinal, mayAutoFix: $fix)], $root)->fingerprint();
    $elsewhere = folderWith(['src/Rules/Other.php' => '<?php']);

    expect($one(project()))->toBe($one($elsewhere))
        ->not->toBe($one(project(), false));
});

it('takes a value for the same names in every tool', function (string $value, string $symbol, bool $isNamed) {
    expect(Ratify::nameMatches($value, $symbol))->toBe($isNamed);
})->with([
    ['Acme\Rules', OpenRule::class, true],
    ['Acme\Rules', '\Acme\Rules', true],
    [OpenRule::class, OpenRule::class, true],
    ['Acme\Rules', 'Acme\RulesOfOld\OpenRule', false],
    ['Acme\*\Open*', OpenRule::class, true],
    ['strlen', 'strlen', true],
]);

it('reports what can be broken in a file that no tool looks at', function (bool $hasAnother, bool $isPlanted, array $problems) {
    $Part = new ExternalTool('part', [BeUsedOnlyBy::class], ['src'], ['src/Actions']);
    $Ratify = definition([$Part, ...$hasAnother ? [new Anything] : [], new ClassesIn('Acme\Rules', must: new BeUsedOnlyBy('Acme\Actions'))], $isPlanted ? ['src/Actions'] : []);

    expect(problemsOf($Ratify))->toBe($problems);
})->with([
    'one sees all' => [true, false, []],
    // It reaches the class that is protected, and not what may use it.
    'none sees all' => [false, false, [
        'unchecked: Acme\Rules.beUsedOnlyBy can be broken in any file, and no tool that checks it looks at all of them. One that is missed is src/Actions/SendAction.php.',
    ]],
    'what is planted does not count' => [false, true, []],
]);
