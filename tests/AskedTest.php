<?php

use Acme\Actions\SendAction;
use Acme\Integrations\Google\GoogleClient;
use Acme\Integrations\Google\Read\BatchCall;
use Acme\Integrations\Google\Read\ListCall;
use Acme\Rules\MinimumRule;
use Acme\Rules\OpenRule;
use Tests\Fixtures\Anything;
use Tests\Fixtures\Checker;
use Tests\Fixtures\CheckerRule;
use Tests\Fixtures\DependencyChecker;
use Tests\Fixtures\DocblockCheck;
use Tests\Fixtures\HasDocblock;
use Tests\Fixtures\Layer;
use Zerotoprod\Ratify\Adapter;
use Zerotoprod\Ratify\Bound;
use Zerotoprod\Ratify\Exemption;
use Zerotoprod\Ratify\Expectation;
use Zerotoprod\Ratify\Expectations\HasSuffix;
use Zerotoprod\Ratify\Expectations\IsFinal;
use Zerotoprod\Ratify\Expectations\MayNotUse;
use Zerotoprod\Ratify\Expectations\MayUse;
use Zerotoprod\Ratify\Expectations\UsedOnlyBy;
use Zerotoprod\Ratify\ExternalTool;
use Zerotoprod\Ratify\Kind;
use Zerotoprod\Ratify\Off;
use Zerotoprod\Ratify\Paths;
use Zerotoprod\Ratify\Ratify;
use Zerotoprod\Ratify\Rule;
use Zerotoprod\Ratify\Selectors\Implementing;
use Zerotoprod\Ratify\Selectors\In;
use Zerotoprod\Ratify\Selectors\Not;
use Zerotoprod\Ratify\Shape;
use Zerotoprod\Ratify\Subject;
use Zerotoprod\Ratify\UnreadableFile;
use Zerotoprod\Ratify\UnsaidSubject;

it('gives the same for a class as for the project', function (string $tool) {
    $Ratify = example();
    // @phpstan-ignore argument.type, argument.templateType (a data set has strings)
    $Adapter = $Ratify->tool($tool);
    assert($Adapter instanceof Adapter);
    $bounds = [];

    foreach ($Ratify->Subjects->all() as $Subject) {
        array_push($bounds, ...$Ratify->checksFor($Adapter, $Subject)->bounds);
    }

    expect($bounds)->toEqual($Ratify->checks($Adapter)->bounds)->not->toBeEmpty();
})->with([Checker::class, DependencyChecker::class]);

it('takes the path and the class as a tool has them', function (string $path) {
    $Ratify = example();
    $bounds = $Ratify->checksFor($Ratify->tool(Checker::class), new Subject($path, OpenRule::class, Kind::Class_, parents: [], interfaces: [], unresolved: []))->bounds;

    expect(array_map(fn ($Bound): string => $Bound->rule, $bounds))->toBe(['Acme\Rules.hasSuffix', 'Acme\Rules.isReadonly']);
})->with(['src/Rules/OpenRule.php', './src/Rules/OpenRule.php', __DIR__.'/Fixtures/example/src/Rules/OpenRule.php']);

it('asks nothing of what is planted, or in no source', function (string $path) {
    $Ratify = example();

    expect($Ratify->checksFor($Ratify->tool(Checker::class), new Subject($path, 'Acme\Rules\One', Kind::Class_))->bounds)->toBeEmpty();
})->with(['tests/Fixtures/BrokenRule.php', 'lib/One.php']);

it('refuses a subject that does not say what a rule depends on', function () {
    $Ratify = anything([new Rule('handlers', new Implementing('Acme\Handler'), new HasSuffix('Handler'), 'So.', optional: true)]);
    $Anything = $Ratify->tool(Anything::class);

    expect(fn () => $Ratify->checksFor($Anything, new Subject('src/One.php', 'Acme\One', Kind::Class_)))->toThrow(UnsaidSubject::class, 'without its interfaces')
        ->and(fn () => $Ratify->checksFor($Anything, new Subject('src/One.php', 'Acme\One')))->toThrow(UnsaidSubject::class, 'without its kind')
        ->and($Ratify->checksFor($Anything, new Subject('src/One.php', 'Acme\One', Kind::Class_, interfaces: [], unresolved: []))->bounds)->toBeEmpty();
});

it('leaves out what is exempt', function (Exemption $Exemption, array $left) {
    $Ratify = anything([new Shape('Acme\Rules', [new IsFinal, new HasSuffix('Rule')]), new Rule('sealed', 'Acme\Rules', new IsFinal, 'So.'), $Exemption]);

    expect(array_keys(askedOf($Ratify, OpenRule::class)))->toBe($left);
})->with([
    'an expectation, by a class' => [new Exemption(IsFinal::class, OpenRule::class, 'So.'), ['Acme\Rules.hasSuffix', 'sealed']],
    'a rule, by a folder' => [new Exemption('sealed', Layer::rules, 'So.'), ['Acme\Rules.hasSuffix', 'Acme\Rules.isFinal']],
    'both, by a path' => [new Exemption([IsFinal::class, 'sealed'], './src/Rules/', 'So.'), ['Acme\Rules.hasSuffix']],
    'by a path with a star' => [new Exemption('sealed', 'src/*/OpenRule.php', 'So.'), ['Acme\Rules.hasSuffix', 'Acme\Rules.isFinal']],
    'another class' => [new Exemption('sealed', MinimumRule::class, 'So.'), ['Acme\Rules.hasSuffix', 'Acme\Rules.isFinal', 'sealed']],
]);

it('exempts a class, and not what is beside it in the file', function () {
    $root = folderWith(['src/A.php' => '<?php namespace Acme; class A {} class B {}']);
    $Ratify = anything([new Shape('Acme', new IsFinal), new Exemption(IsFinal::class, 'Acme\A', 'So.')], $root);

    expect(array_map(fn ($Bound): ?string => $Bound->Subject->class, asked($Ratify)->bounds))->toBe(['Acme\B']);
});

it('says where the rules of a tool are off', function () {
    $Ratify = definition([
        new Checker(['src']), new CheckerRule('checker.strict'), new Rule('sealed', 'Acme', new IsFinal, 'So.'),
        new Exemption(['checker.strict', 'sealed'], [Layer::calls, OpenRule::class, 'src/Actions', 'src/Gone'], 'A trial.', optional: true),
    ]);

    expect($Ratify->off($Ratify->tool(Checker::class)))->toEqual([
        new Off('checker.strict', 'src/Integrations/Google/Read', null, 'A trial.', true),
        new Off('checker.strict', 'src/Integrations/Mail/Read', null, 'A trial.', true),
        new Off('checker.strict', 'src/Rules/OpenRule.php', OpenRule::class, 'A trial.', true),
        new Off('checker.strict', 'src/Actions', null, 'A trial.', true),
    ]);
});

it('groups what is asked for a tool that takes a configuration', function () {
    $Ratify = example();
    $configuration = $Ratify->tool(DependencyChecker::class)->configuration($Ratify);

    expect($configuration[ListCall::class])->toBe([['Acme\Integrations\Google\Read', GoogleClient::class]])
        // Given back to the folder above.
        ->and($configuration[BatchCall::class])->toBe([['Acme\Integrations', 'Psr\Http']])
        ->and($configuration)->toHaveCount(3);
});

it('takes an expectation from outside the package, in a shape and with the nearest folder winning', function () {
    $define = [new Checker(['src']), new Shape('Acme', new HasDocblock('api')), new Shape('Acme\Rules', new HasDocblock('internal'))];
    $Ratify = definition([...$define, new DocblockCheck]);
    $asked = array_column(array_map(fn ($Bound): array => [$Bound->Subject->class, json_encode($Bound->Expectation)], $Ratify->checks($Ratify->tool(Checker::class))->bounds), 1, 0);

    expect($asked[OpenRule::class])->toBe('{"checker.docblock":"internal"}')
        ->and($asked[SendAction::class])->toBe('{"checker.docblock":"api"}')
        // Without the check, no tool has it.
        ->and(mistakesOf(fn () => definition($define)))->toHaveCount(2);
});

it('gives a tool that is not in PHP its rows in the JSON', function () {
    $External = new ExternalTool('depcheck', supports: [MayUse::class], paths: ['src/Rules', './src/Actions/SendAction.php'], skip: ['src/Rules/OpenRule.php']);
    $Ratify = definition([$External, new DependencyChecker(['src']), new Shape('Acme', new MayUse('Acme'))]);
    /** @var array{asked: array<string, array<string, list<array{tools: list<string>}>>>, tools: array<string, mixed>} $printed */
    $printed = json_decode((string) json_encode($Ratify), true);
    $tools = array_map(fn (array $classes): array => array_values($classes)[0][0]['tools'], $printed['asked']);

    expect($tools['src/Rules/MinimumRule.php'])->toBe(['dependencies', 'depcheck'])
        ->and($tools['src/Rules/OpenRule.php'])->toBe(['dependencies'])
        ->and($tools['src/Actions/SendAction.php'])->toBe(['dependencies', 'depcheck'])
        ->and($tools['src/Integrations/Google/GoogleClient.php'])->toBe(['dependencies'])
        ->and($printed['tools']['depcheck'])->toBe(['supports' => ['mayUse'], 'paths' => ['src/Rules', './src/Actions/SendAction.php'], 'skip' => ['exclusion' => ['src/Rules/OpenRule.php']]])
        ->and($Ratify->Subjects->of(OpenRule::class)?->path)->toBe('src/Rules/OpenRule.php');
});

it('takes a path for the file that it is, whatever leads to it', function () {
    $Ratify = example();
    $link = sys_get_temp_dir().'/RatifyLink'.bin2hex(random_bytes(6));
    symlink(__DIR__.'/Fixtures/example', $link);
    $rules = fn (string $path): array => array_map(fn ($Bound): string => $Bound->rule, $Ratify->checksFor($Ratify->tool(Checker::class), new Subject($path, OpenRule::class, Kind::Class_, parents: [], interfaces: [], unresolved: []))->bounds);

    try {
        expect($rules("$link/src/Rules/OpenRule.php"))->toHaveCount(2)
            ->and($rules(__DIR__.'/Fixtures/example//src/Rules//OpenRule.php'))->toHaveCount(2)
            ->and($rules('././src/Rules/OpenRule.php'))->toHaveCount(2);
    } finally {
        unlink($link);
    }
});

it('refuses a class of the project that is not in the root, and lets another be', function (string $path) {
    $Ratify = example();
    $Checker = $Ratify->tool(Checker::class);

    expect(fn () => $Ratify->checksFor($Checker, new Subject($path, 'Acme\Rules\One', Kind::Class_)))->toThrow(InvalidArgumentException::class, "Acme\Rules\One is in $path, which is not in ")
        ->and($Ratify->checksFor($Checker, new Subject($path, 'Other\One', Kind::Class_))->bounds)->toBeEmpty()
        ->and($Ratify->checksFor($Checker, new Subject($path))->bounds)->toBeEmpty();
})->with(['/elsewhere/src/One.php', '../src/One.php']);

it('makes the subjects of a file, or of what an editor has of it', function () {
    $Ratify = anything([new Rule('handlers', new Implementing('Countable'), new IsFinal, 'So.'), new Rule('files', new Not(new In('Acme')), new MayUse, 'So.')]);
    $rules = function (string $path, ?string $code = null) use ($Ratify): array {
        $rules = [];

        foreach ($Ratify->subjectsIn($path, $code) as $Subject) {
            array_push($rules, ...array_map(fn ($Bound): string => "{$Bound->Subject->class} $Bound->rule", $Ratify->checksFor($Ratify->tool(Anything::class), $Subject)->bounds));
        }

        return $rules;
    };

    expect($rules('src/Rules/OpenRule.php'))->toBeEmpty()
        ->and($Ratify->subjectsIn(project().'/src/Rules/OpenRule.php'))->toEqual([$Ratify->Subjects->of(OpenRule::class)])
        ->and($rules('src/Rules/OpenRule.php', '<?php namespace Acme\Rules; class OpenRule extends \ArrayObject {}'))->toBe(['Acme\Rules\OpenRule handlers'])
        ->and($rules('src/new.php', '<?php function a() {}'))->toBe([' files'])
        ->and($Ratify->subjectsIn('lib/a.php', '<?php class A {}'))->toBeEmpty()
        ->and(example()->subjectsIn('tests/Fixtures/BrokenRule.php'))->toBeEmpty()
        ->and(fn () => $Ratify->subjectsIn('src/Gone.php'))->toThrow(UnreadableFile::class, 'src/Gone.php cannot be read');
});

it('says what a class may use, and what to report', function () {
    $Subject = new Subject('src/One.php', 'Acme\One', Kind::Class_);
    $of = fn (Expectation $Expectation, ?string $because = null): Bound => new Bound($Subject, $Expectation, 'a', $because, true);

    expect([$of(new MayUse('Acme\Two'))->allows('Acme\Two\Deep'), $of(new MayUse('Acme\Two'))->allows('\acme\one'), $of(new MayUse('Acme\Two'))->allows('strlen')])->toBe([true, true, false])
        ->and([$of(new MayNotUse('Acme'))->allows('Acme\Two'), $of(new MayNotUse('Acme'))->allows('Acme\One'), $of(new MayNotUse('Acme'))->allows('Other')])->toBe([false, true, true])
        ->and([$of(new UsedOnlyBy)->allows('Acme\Two'), $of(new UsedOnlyBy('Acme\T*'))->allows('Acme\Two')])->toBe([false, true])
        ->and(fn () => $of(new IsFinal)->allows('Acme\Two'))->toThrow(LogicException::class, 'a asks isFinal, which says nothing of what is used.')
        ->and([$of(new IsFinal)->message, $of(new IsFinal, 'So.')->message])->toBe(['a', 'a: So.']);
});

it('refuses a tool that is not in the definition, as it would be asked nothing', function () {
    $Ratify = anything([new Shape('Acme', new IsFinal)]);

    expect(fn () => $Ratify->checks(new Checker(['src'])))->toThrow(InvalidArgumentException::class, 'Checker checker is not one of the tools.')
        // The same value is the same tool.
        ->and($Ratify->checks(new Anything)->bounds)->not->toBeEmpty();
});

it('says so when a tool asks for what is not settled yet', function (bool $isLater) {
    $Tool = new class($isLater) implements Adapter
    {
        private bool $isMade = false;

        public function __construct(private readonly bool $isLater) {}

        public function key(): string
        {
            return 'curious';
        }

        public function reads(): array
        {
            return [];
        }

        public function supports(Expectation $Expectation, Ratify $Ratify): bool
        {
            // Once while it is made, and then for each row.
            if ($this->isLater && ! $this->isMade) {
                return $this->isMade = true;
            }

            return $Ratify->checks($this)->bounds !== [];
        }

        public function reaches(string $path): bool
        {
            return true;
        }

        public function settings(Ratify $Ratify): array
        {
            return [];
        }
    };

    expect(fn () => definition([$Tool, new Shape('Acme', new IsFinal)])->checks($Tool))->toThrow(LogicException::class, 'use read() and nothing else');
})->with([false, true]);

it('looks where it is told, and not where it is told to skip', function () {
    $Paths = new Paths(['src', './run.php'], ['src/Old/']);

    expect(array_map($Paths->reach(...), ['src/One.php', 'srcs/One.php', 'src/Old/One.php', 'run.php']))->toBe([true, false, false, true])
        ->and(new Paths(['.'])->reach('any/One.php'))->toBeTrue();
});
