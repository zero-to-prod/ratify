<?php

use Acme\Actions\SendAction;
use Acme\Integrations\Google\GoogleClient;
use Acme\Integrations\Google\Read\BatchCall;
use Acme\Integrations\Google\Read\ListCall;
use Acme\Integrations\Mail\Read\FetchCall;
use Acme\Rules\Legacy\OldThing;
use Acme\Rules\MinimumRule;
use Acme\Rules\OpenRule;
use Tests\Fixtures\Anything;
use Tests\Fixtures\Bundle;
use Tests\Fixtures\CheckerRule;
use Tests\Fixtures\DependencyChecker;
use Tests\Fixtures\DocblockCheck;
use Tests\Fixtures\HasDocblock;
use Tests\Fixtures\Layer;
use Tests\Fixtures\StyleChecker;
use Tests\Interop\Fixes;
use Zerotoprod\Ratify\Checker;
use Zerotoprod\Ratify\ClassesIn;
use Zerotoprod\Ratify\DisabledRule;
use Zerotoprod\Ratify\EveryClass;
use Zerotoprod\Ratify\Exempt;
use Zerotoprod\Ratify\Expectation;
use Zerotoprod\Ratify\Expectations\BeFinal;
use Zerotoprod\Ratify\Expectations\BeUsedOnlyBy;
use Zerotoprod\Ratify\Expectations\HaveSuffix;
use Zerotoprod\Ratify\Expectations\NotUse;
use Zerotoprod\Ratify\Expectations\UseOnly;
use Zerotoprod\Ratify\ExternalTool;
use Zerotoprod\Ratify\IncompleteSubject;
use Zerotoprod\Ratify\Kind;
use Zerotoprod\Ratify\Omit;
use Zerotoprod\Ratify\Paths;
use Zerotoprod\Ratify\Ratify;
use Zerotoprod\Ratify\Replace;
use Zerotoprod\Ratify\Requirement;
use Zerotoprod\Ratify\Selectors\AllOf;
use Zerotoprod\Ratify\Selectors\Implementing;
use Zerotoprod\Ratify\Selectors\In;
use Zerotoprod\Ratify\Selectors\Named;
use Zerotoprod\Ratify\Selectors\Not;
use Zerotoprod\Ratify\Subject;
use Zerotoprod\Ratify\UnreadableFile;

it('gives the same for a class as for the project', function (string $tool) {
    $Ratify = example();
    // @phpstan-ignore argument.type, argument.templateType (a data set has strings)
    $Checker = $Ratify->tool($tool);
    assert($Checker instanceof Checker);
    $requirements = [];

    foreach ($Ratify->Subjects->all() as $Subject) {
        array_push($requirements, ...$Ratify->checksFor($Checker, on: $Subject)->requirements);
    }

    expect($requirements)->toEqual($Ratify->allChecksFor($Checker)->requirements)->not->toBeEmpty();
})->with([StyleChecker::class, DependencyChecker::class]);

it('takes the path and the class as a tool has them', function (string $path) {
    $Ratify = example();
    $requirements = $Ratify->checksFor($Ratify->tool(StyleChecker::class), on: new Subject($path, OpenRule::class, Kind::Class_, parents: [], interfaces: [], unresolved: []))->requirements;

    expect(array_map(fn ($Requirement): string => $Requirement->rule, $requirements))->toBe(['Acme\Rules.beReadonly', 'Acme\Rules.haveSuffix']);
})->with(['src/Rules/OpenRule.php', './src/Rules/OpenRule.php', __DIR__.'/Fixtures/example/src/Rules/OpenRule.php']);

it('asks nothing of what is planted, or in no source', function (string $path) {
    $Ratify = example();

    expect($Ratify->checksFor($Ratify->tool(StyleChecker::class), on: new Subject($path, 'Acme\Rules\One', Kind::Class_))->requirements)->toBeEmpty();
})->with(['tests/Fixtures/BrokenRule.php', 'lib/One.php']);

it('uses fresh metadata for a subject that shares a path with a scanned one', function () {
    $root = folderWith(['src/One.php' => '<?php namespace Acme; class One {}']);
    $Ratify = new Ratify($root, [
        new Anything,
        new Fixes('fixer', [BeFinal::class]),
        new EveryClass(new Implementing('Acme\Signed'), must: new BeFinal, because: 'So.', name: 'signed'),
    ], ['Acme' => 'src']);
    $Anything = $Ratify->tool(Anything::class);
    $Fixer = $Ratify->tool(Fixes::class);
    $Scanned = $Ratify->Subjects->of('Acme\One');
    assert($Scanned instanceof Subject);

    expect($Ratify->allChecksFor($Anything)->requirements)->toBeEmpty()
        ->and($Ratify->fixesFor($Fixer, $Scanned))->toBeEmpty();

    $fresh = new Subject('src/One.php', 'Acme\One', Kind::Class_, parents: [], interfaces: ['Acme\Signed'], traits: [], attributes: [], unresolved: []);

    expect(array_map(fn (Requirement $Requirement): string => $Requirement->rule, $Ratify->checksFor($Anything, on: $fresh)->requirements))->toBe(['signed'])
        ->and(array_map(fn (Requirement $Requirement): string => $Requirement->rule, $Ratify->fixesFor($Fixer, $fresh)))->toBe(['signed']);
});

it('fixes the rows that allChecksFor has already built for the scanned subjects', function () {
    $root = folderWith(['src/One.php' => '<?php namespace Acme; class One {}']);
    $define = [new Anything, new Fixes('fixer', [BeFinal::class]), new ClassesIn('Acme', must: new BeFinal)];
    $Ratify = new Ratify($root, $define, ['Acme' => 'src']);
    $Ratify->allChecksFor($Ratify->tool(Anything::class));
    $Subject = $Ratify->Subjects->all()[0];
    $after = $Ratify->fixesFor($Ratify->tool(Fixes::class), $Subject);
    $Fresh = new Ratify($root, $define, ['Acme' => 'src']);
    $FreshSubject = $Fresh->Subjects->all()[0];

    expect($after)->toEqual($Fresh->fixesFor($Fresh->tool(Fixes::class), $FreshSubject))
        ->and(array_map(fn (Requirement $Requirement): string => $Requirement->rule, $after))->toBe(['Acme.beFinal']);
});

it('finds a checker of the same value among those that were already found', function () {
    $Ratify = anything([new ClassesIn('Acme\Rules', must: new BeFinal)]);
    $Ratify->problems();

    expect($Ratify->allChecksFor(new Anything)->requirements)->not->toBeEmpty();
});

it('refuses a subject that does not say what a rule depends on', function () {
    $Ratify = anything([new EveryClass(new Implementing('Acme\Handler'), must: new HaveSuffix('Handler'), because: 'So.', name: 'handlers', mayMatchNothing: true)]);
    $Anything = $Ratify->tool(Anything::class);

    expect(fn () => $Ratify->checksFor($Anything, on: new Subject('src/One.php', 'Acme\One', Kind::Class_)))->toThrow(IncompleteSubject::class, 'without its interfaces')
        ->and(fn () => $Ratify->checksFor($Anything, on: new Subject('src/One.php', 'Acme\One')))->toThrow(IncompleteSubject::class, 'without its kind')
        ->and($Ratify->checksFor($Anything, on: new Subject('src/One.php', 'Acme\One', Kind::Class_, interfaces: [], unresolved: []))->requirements)->toBeEmpty();
});

it('takes a list of selectors as all of them', function () {
    $selectors = [new In('Acme\Rules'), new Not(new Named(OpenRule::class))];
    $EveryClass = new EveryClass($selectors, must: new BeFinal, because: 'So.', name: 'sealed');
    $Ratify = anything([$EveryClass]);

    expect(askedOf($Ratify, MinimumRule::class))->toBe(['sealed' => ['beFinal' => true]])
        ->and(askedOf($Ratify, OpenRule::class))->toBeEmpty()
        ->and($EveryClass)->toEqual(new EveryClass(new AllOf(...$selectors), must: new BeFinal, because: 'So.', name: 'sealed'))
        // It would select every class.
        ->and(mistakesOf(fn () => anything([new EveryClass([], must: new BeFinal, because: 'So.', name: 'sealed')])))->toBe(['sealed selects by something that is empty: {"allOf":[]}.']);
});

it('leaves out what is exempt', function (Exempt $Exempt, array $left) {
    $Ratify = anything([new ClassesIn('Acme\Rules', must: [new BeFinal, new HaveSuffix('Rule')]), new EveryClass(new In('Acme\Rules'), must: new BeFinal, because: 'So.', name: 'sealed'), $Exempt]);

    expect(array_keys(askedOf($Ratify, OpenRule::class)))->toBe($left);
})->with([
    'an expectation, by a class' => [new Exempt(OpenRule::class, from: BeFinal::class, because: 'So.'), ['Acme\Rules.haveSuffix', 'sealed']],
    'a rule, by a folder' => [new Exempt(Layer::rules, from: 'sealed', because: 'So.'), ['Acme\Rules.beFinal', 'Acme\Rules.haveSuffix']],
    'both, by a path' => [new Exempt('./src/Rules/', from: [BeFinal::class, 'sealed'], because: 'So.'), ['Acme\Rules.haveSuffix']],
    'by a path with a star' => [new Exempt('src/*/OpenRule.php', from: 'sealed', because: 'So.'), ['Acme\Rules.beFinal', 'Acme\Rules.haveSuffix']],
    'another class' => [new Exempt(MinimumRule::class, from: 'sealed', because: 'So.'), ['Acme\Rules.beFinal', 'Acme\Rules.haveSuffix', 'sealed']],
]);

it('exempts a class, and not what is beside it in the file', function () {
    $root = folderWith(['src/A.php' => '<?php namespace Acme; class A {} class B {}']);
    $Ratify = anything([new ClassesIn('Acme', must: new BeFinal), new Exempt('Acme\A', from: BeFinal::class, because: 'So.')], $root);

    expect(array_map(fn ($Requirement): ?string => $Requirement->Subject->class, asked($Ratify)->requirements))->toBe(['Acme\B']);
});

it('says where the rules of a tool are off', function () {
    $Ratify = definition([
        new StyleChecker(['src']), new CheckerRule('checker.strict'), new EveryClass(new In('Acme'), must: new BeFinal, because: 'So.', name: 'sealed'),
        new Exempt([Layer::calls, OpenRule::class, 'src/Actions', 'src/Gone'], from: ['checker.strict', 'sealed'], because: 'A trial.', mayChangeNothing: true),
    ]);

    expect($Ratify->disabledRulesFor($Ratify->tool(StyleChecker::class)))->toEqual([
        new DisabledRule('checker.strict', 'src/Integrations/Google/Read', null, 'A trial.', true),
        new DisabledRule('checker.strict', 'src/Integrations/Mail/Read', null, 'A trial.', true),
        new DisabledRule('checker.strict', 'src/Rules/OpenRule.php', OpenRule::class, 'A trial.', true),
        new DisabledRule('checker.strict', 'src/Actions', null, 'A trial.', true),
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

it('takes an expectation from outside the package, in a ClassesIn and with the nearest folder winning', function () {
    $define = [new StyleChecker(['src']), new ClassesIn('Acme', must: new HasDocblock('api')), new ClassesIn('Acme\Rules', must: new HasDocblock('internal'))];
    $Ratify = definition([...$define, new DocblockCheck]);
    $asked = array_column(array_map(fn ($Requirement): array => [$Requirement->Subject->class, json_encode($Requirement->Expectation)], $Ratify->allChecksFor($Ratify->tool(StyleChecker::class))->requirements), 1, 0);

    expect($asked[OpenRule::class])->toBe('{"checker.docblock":"internal"}')
        ->and($asked[SendAction::class])->toBe('{"checker.docblock":"api"}')
        // Without the check, no tool has it.
        ->and(mistakesOf(fn () => definition($define)))->toHaveCount(2);
});

it('gives a tool that is not in PHP its rows in the JSON', function () {
    $External = new ExternalTool('depcheck', checks: [UseOnly::class], in: ['src/Rules', './src/Actions/SendAction.php'], skipping: ['src/Rules/OpenRule.php']);
    $Ratify = definition([$External, new DependencyChecker(['src']), new ClassesIn('Acme', must: new UseOnly('Acme'))]);
    /** @var array{checks: array<string, array<string, list<array{tools: list<string>}>>>, tools: array<string, mixed>} $printed */
    $printed = json_decode((string) json_encode($Ratify), true);
    $tools = array_map(fn (array $classes): array => array_values($classes)[0][0]['tools'], $printed['checks']);

    expect($tools['src/Rules/MinimumRule.php'])->toBe(['dependencies', 'depcheck'])
        ->and($tools['src/Rules/OpenRule.php'])->toBe(['dependencies'])
        ->and($tools['src/Actions/SendAction.php'])->toBe(['dependencies', 'depcheck'])
        ->and($tools['src/Integrations/Google/GoogleClient.php'])->toBe(['dependencies'])
        ->and($printed['tools']['depcheck'])->toBe(['checks' => ['useOnly'], 'in' => ['src/Rules', './src/Actions/SendAction.php'], 'skipping' => ['exclusion' => ['src/Rules/OpenRule.php']]])
        ->and($Ratify->Subjects->of(OpenRule::class)?->path)->toBe('src/Rules/OpenRule.php');
});

it('takes a path for the file that it is, whatever leads to it', function () {
    $Ratify = example();
    $link = sys_get_temp_dir().'/RatifyLink'.bin2hex(random_bytes(6));
    symlink(__DIR__.'/Fixtures/example', $link);
    $rules = fn (string $path): array => array_map(fn ($Requirement): string => $Requirement->rule, $Ratify->checksFor($Ratify->tool(StyleChecker::class), on: new Subject($path, OpenRule::class, Kind::Class_, parents: [], interfaces: [], unresolved: []))->requirements);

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
    $StyleChecker = $Ratify->tool(StyleChecker::class);

    expect(fn () => $Ratify->checksFor($StyleChecker, on: new Subject($path, 'Acme\Rules\One', Kind::Class_)))->toThrow(InvalidArgumentException::class, "Acme\Rules\One is in $path, which is not in ")
        ->and($Ratify->checksFor($StyleChecker, on: new Subject($path, 'Other\One', Kind::Class_))->requirements)->toBeEmpty()
        ->and($Ratify->checksFor($StyleChecker, on: new Subject($path))->requirements)->toBeEmpty();
})->with(['/elsewhere/src/One.php', '../src/One.php']);

it('makes the subjects of a file, or of what an editor has of it', function () {
    $Ratify = anything([new EveryClass(new Implementing('Countable'), must: new BeFinal, because: 'So.', name: 'handlers'), new EveryClass(new Not(new In('Acme')), must: new UseOnly, because: 'So.', name: 'files')]);
    $rules = function (string $path, ?string $code = null) use ($Ratify): array {
        $rules = [];

        foreach ($Ratify->subjectsIn($path, $code) as $Subject) {
            array_push($rules, ...array_map(fn ($Requirement): string => "{$Requirement->Subject->class} $Requirement->rule", $Ratify->checksFor($Ratify->tool(Anything::class), on: $Subject)->requirements));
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
    $of = fn (Expectation $Expectation, ?string $because = null): Requirement => new Requirement($Subject, $Expectation, 'a', $because, true);

    expect([$of(new UseOnly('Acme\Two'))->allows('Acme\Two\Deep'), $of(new UseOnly('Acme\Two'))->allows('\acme\one'), $of(new UseOnly('Acme\Two'))->allows('strlen')])->toBe([true, true, false])
        ->and([$of(new NotUse('Acme'))->allows('Acme\Two'), $of(new NotUse('Acme'))->allows('Acme\One'), $of(new NotUse('Acme'))->allows('Other')])->toBe([false, true, true])
        ->and([$of(new BeUsedOnlyBy)->allows('Acme\Two'), $of(new BeUsedOnlyBy('Acme\T*'))->allows('Acme\Two')])->toBe([false, true])
        ->and(fn () => $of(new BeFinal)->allows('Acme\Two'))->toThrow(LogicException::class, 'a asks beFinal, which says nothing of what is used.')
        ->and([$of(new BeFinal)->message, $of(new BeFinal, 'So.')->message])->toBe(['Acme\One must be final. [a]', 'Acme\One must be final, because: So. [a]'])
        // A file that declares nothing.
        ->and(new Requirement(new Subject('src/a.php'), new NotUse('Acme\Two', 'dd'), 'a', null, true)->message)->toBe('src/a.php must not use Acme\Two or dd. [a]');
});

it('says which of the expectations of one rule is broken', function () {
    $Ratify = anything([new EveryClass(new Named(OpenRule::class), must: [new BeFinal, new HaveSuffix('Model')], because: 'The loader needs it.', name: 'models')]);

    expect(array_map(fn (Requirement $Requirement): string => $Requirement->message, asked($Ratify)->requirements))->toBe([
        'Acme\Rules\OpenRule must be final, because: The loader needs it. [models]',
        'Acme\Rules\OpenRule must have suffix Model, because: The loader needs it. [models]',
    ]);
});

it('refuses a tool that is not in the definition, as it would be asked nothing', function () {
    $Ratify = anything([new ClassesIn('Acme', must: new BeFinal)]);

    expect(fn () => $Ratify->allChecksFor(new StyleChecker(['src'])))->toThrow(InvalidArgumentException::class, 'StyleChecker checker is not one of the tools.')
        // The same value is the same tool.
        ->and($Ratify->allChecksFor(new Anything)->requirements)->not->toBeEmpty();
});

it('says so when a tool asks for what is not settled yet', function (bool $isLater) {
    $Tool = new class($isLater) implements Checker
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

        public function canCheck(Expectation $Expectation, Ratify $Ratify): bool
        {
            // Once while it is made, and then for each row.
            if ($this->isLater && ! $this->isMade) {
                return $this->isMade = true;
            }

            return $Ratify->allChecksFor($this)->requirements !== [];
        }

        public function looksAt(string $path): bool
        {
            return true;
        }

        public function settings(Ratify $Ratify): array
        {
            return [];
        }
    };

    expect(fn () => definition([$Tool, new ClassesIn('Acme', must: new BeFinal)])->allChecksFor($Tool))->toThrow(LogicException::class, 'use all() and nothing else');
})->with([false, true]);

it('looks where it is told, and not where it is told to skip', function () {
    $Paths = new Paths(['src', './run.php'], ['src/Old/']);

    expect(array_map($Paths->contains(...), ['src/One.php', 'srcs/One.php', 'src/Old/One.php', 'run.php']))->toBe([true, false, false, true])
        ->and(new Paths(['.'])->contains('any/One.php'))->toBeTrue();
});

it('says so when a tool asks for rows while it lists rules', function () {
    $Tool = new class implements Checker
    {
        private bool $isMade = false;

        public function key(): string
        {
            return 'curious';
        }

        public function reads(): array
        {
            return [];
        }

        public function canCheck(Expectation $Expectation, Ratify $Ratify): bool
        {
            if (! $this->isMade) {
                return $this->isMade = true;
            }

            return $Ratify->allChecksFor($this)->requirements !== [];
        }

        public function looksAt(string $path): bool
        {
            return true;
        }

        public function settings(Ratify $Ratify): array
        {
            return [];
        }
    };

    expect(fn () => definition([$Tool, new ClassesIn('Acme', must: new BeFinal)])->rulesFor($Tool))->toThrow(LogicException::class, 'use all() and nothing else');
});

it('lists the rules that a tool can check, without reading the project', function () {
    $Ratify = example();

    expect($Ratify->rulesFor($Ratify->tool(StyleChecker::class)))->toBe([
        'Acme\Rules.beFinal',
        'Acme\Rules.beReadonly',
        'Acme\Rules.haveSuffix',
        'Acme\Integrations\<System>\Read.beFinal',
        'exceptions.suffix',
        'handlers.suffix',
        'rules.only-here',
    ])->and($Ratify->rulesFor($Ratify->tool(DependencyChecker::class)))->toBe([
        'Acme\Integrations.useOnly',
        'Acme\Integrations\<System>\Read.useOnly',
    ]);
});

it('lists the rules of a ClassesIn in the order given, and of an EveryClass by name, each once', function () {
    $root = folderWith([
        'src/One.php' => '<?php namespace Acme; class One {}',
        'src/Sub/Two.php' => '<?php namespace Acme\Sub; class Two {}',
    ]);
    $Ratify = definition([
        new Anything,
        new EveryClass(new In('Acme'), must: new BeFinal, because: 'So.', name: 'zebra', mayMatchNothing: true),
        new ClassesIn('Acme\Sub', must: new HaveSuffix('Two')),
        new ClassesIn('Acme', must: new BeFinal),
        new EveryClass(new In('Acme'), must: [new BeFinal, new HaveSuffix('One')], because: 'So.', name: 'alpha', mayMatchNothing: true),
    ], root: $root);

    expect($Ratify->rulesFor($Ratify->tool(Anything::class)))->toBe([
        'Acme\Sub.haveSuffix',
        'Acme.beFinal',
        'alpha',
        'zebra',
    ]);
});

it('lists a rule for each tool that can check any of what it expects', function () {
    $Ratify = definition([
        new StyleChecker(['src']),
        new DependencyChecker(['src']),
        new EveryClass(new In('Acme\Rules'), must: [new BeFinal, new UseOnly('Acme')], because: 'So.', name: 'both', mayMatchNothing: true),
        new ClassesIn('Acme\Rules', must: new BeFinal),
    ]);

    expect($Ratify->rulesFor($Ratify->tool(StyleChecker::class)))->toBe(['Acme\Rules.beFinal', 'both'])
        ->and($Ratify->rulesFor($Ratify->tool(DependencyChecker::class)))->toBe(['both']);
});

it('lists the rules that a preset leaves after a replace and an omit', function () {
    $Bundle = new Bundle([
        new EveryClass(new In('Acme'), must: new UseOnly('Acme'), because: 'So.', name: 'replaced', mayMatchNothing: true),
        new EveryClass(new In('Acme'), must: new HaveSuffix('Rule'), because: 'So.', name: 'omitted', mayMatchNothing: true),
        new ClassesIn('Acme\Rules', must: new BeFinal),
    ]);
    $Ratify = definition([
        new StyleChecker(['src']),
        $Bundle,
        new Replace(new EveryClass(new In('Acme'), must: new BeFinal, because: 'So.', name: 'replaced', mayMatchNothing: true), 'So.'),
        new Omit(EveryClass::class, 'omitted', 'So.'),
    ]);

    expect($Ratify->rulesFor($Ratify->tool(StyleChecker::class)))->toBe(['Acme\Rules.beFinal', 'replaced']);
});

it('lists rules when a broken file is in the project', function () {
    $root = folderWith(['src/Broken.php' => '<?php class {']);
    $Checker = new readonly class implements Checker
    {
        public function key(): string
        {
            return 'all-only';
        }

        public function reads(): array
        {
            return [CheckerRule::class];
        }

        public function canCheck(Expectation $Expectation, Ratify $Ratify): bool
        {
            return $Ratify->all(CheckerRule::class) !== [];
        }

        public function looksAt(string $path): bool
        {
            return true;
        }

        public function settings(Ratify $Ratify): array
        {
            return [];
        }
    };
    $Ratify = new Ratify($root, [
        $Checker,
        new CheckerRule('a'),
        new ClassesIn('Acme', must: new BeFinal),
        new EveryClass(new In('Acme'), must: new HaveSuffix('Rule'), because: 'So.', name: 'named', mayMatchNothing: true),
    ], ['Acme' => 'src']);

    expect($Ratify->rulesFor($Checker))->toBe(['Acme.beFinal', 'named'])
        ->and(fn () => $Ratify->allChecksFor($Checker))->toThrow(UnreadableFile::class)
        ->and(fn () => $Ratify->problems())->toThrow(UnreadableFile::class);
});

it('gives for one rule what allChecksFor gives for it', function () {
    foreach ([StyleChecker::class, DependencyChecker::class] as $tool) {
        $full = example();
        $Checker = $full->tool($tool);
        $all = $full->allChecksFor($Checker);
        $fresh = example();
        $FreshChecker = $fresh->tool($tool);

        foreach ($fresh->rulesFor($FreshChecker) as $rule) {
            $only = $fresh->checksForRule($FreshChecker, $rule);

            expect($only->requirements)->toEqual(array_values(array_filter($all->requirements, fn (Requirement $Requirement): bool => $Requirement->rule === $rule)))
                ->and($only->undecided)->toEqual(array_values(array_filter($all->undecided, fn ($Undecided): bool => $Undecided->rule === $rule)));
        }

        // The same after all of the rows have been built.
        $fresh->allChecksFor($FreshChecker);

        foreach ($fresh->rulesFor($FreshChecker) as $rule) {
            $only = $fresh->checksForRule($FreshChecker, $rule);

            expect($only->requirements)->toEqual(array_values(array_filter($all->requirements, fn (Requirement $Requirement): bool => $Requirement->rule === $rule)))
                ->and($only->undecided)->toEqual(array_values(array_filter($all->undecided, fn ($Undecided): bool => $Undecided->rule === $rule)));
        }
    }
});

it('gives the undecided rows of a rule that allChecksFor gives', function () {
    $root = folderWith([
        'src/One.php' => '<?php namespace Acme; class One extends \\Gone {}',
        'src/Two.php' => '<?php namespace Acme; class Two {}',
    ]);
    $Ratify = definition([
        new Anything,
        new ClassesIn('Acme', must: new BeFinal),
        new EveryClass(new Implementing('Acme\Handler'), must: new HaveSuffix('Handler'), because: 'So.', name: 'handlers', mayMatchNothing: true),
    ], root: $root);
    $Checker = $Ratify->tool(Anything::class);
    $all = $Ratify->allChecksFor($Checker);
    $fresh = definition([
        new Anything,
        new ClassesIn('Acme', must: new BeFinal),
        new EveryClass(new Implementing('Acme\Handler'), must: new HaveSuffix('Handler'), because: 'So.', name: 'handlers', mayMatchNothing: true),
    ], root: $root);
    $FreshChecker = $fresh->tool(Anything::class);

    foreach (['Acme.beFinal', 'handlers'] as $rule) {
        $only = $fresh->checksForRule($FreshChecker, $rule);

        expect($only->requirements)->toEqual(array_values(array_filter($all->requirements, fn (Requirement $Requirement): bool => $Requirement->rule === $rule)))
            ->and($only->undecided)->toEqual(array_values(array_filter($all->undecided, fn ($Undecided): bool => $Undecided->rule === $rule)));
    }
});

it('refuses a rule that is not there, or that a tool cannot check', function () {
    $Ratify = example();
    $StyleChecker = $Ratify->tool(StyleChecker::class);

    expect(fn () => $Ratify->checksForRule($StyleChecker, 'Acme\Rules.gone'))->toThrow(InvalidArgumentException::class, 'Acme\Rules.gone is not a rule of the definition.')
        ->and(fn () => $Ratify->checksForRule($StyleChecker, 'Acme\Integrations.useOnly'))->toThrow(InvalidArgumentException::class, 'Acme\Integrations.useOnly is not a rule that checker can check.')
        ->and(fn () => $Ratify->checksForRule($StyleChecker, 'Acme\Rules\Legacy.beReadonly'))->toThrow(InvalidArgumentException::class, 'not a rule that checker can check')
        ->and(fn () => $Ratify->rulesFor(new StyleChecker(['src'])))->toThrow(InvalidArgumentException::class, 'is not one of the tools');
});

it('checks one ClassesIn rule without reading a file outside its folder', function () {
    $root = folderWith([
        'src/Rules/One.php' => '<?php namespace Acme\Rules; class One {}',
        'src/Other/Broken.php' => '<?php class {',
    ]);
    $Ratify = new Ratify($root, [new Anything, new ClassesIn('Acme\Rules', must: new BeFinal)], ['Acme' => 'src']);
    $Anything = $Ratify->tool(Anything::class);

    expect(array_map(fn (Requirement $Requirement): string => $Requirement->rule, $Ratify->checksForRule($Anything, 'Acme\Rules.beFinal')->requirements))->toBe(['Acme\Rules.beFinal'])
        ->and(fn () => $Ratify->allChecksFor($Anything))->toThrow(UnreadableFile::class);
});

it('gives an empty check for a ClassesIn folder that is not there', function () {
    $root = folderWith([
        'src/Rules/One.php' => '<?php namespace Acme\Rules; class One {}',
        'src/Other/Broken.php' => '<?php class {',
    ]);
    $Ratify = new Ratify($root, [new Anything, new ClassesIn('Acme\Gone', must: new BeFinal)], ['Acme' => 'src']);
    $Anything = $Ratify->tool(Anything::class);
    $Checks = $Ratify->checksForRule($Anything, 'Acme\Gone.beFinal');

    expect($Checks->requirements)->toBeEmpty()
        ->and($Checks->undecided)->toBeEmpty()
        ->and(fn () => $Ratify->allChecksFor($Anything))->toThrow(UnreadableFile::class);
});

it('reads the namespace prefix of a ClassesIn pattern alone', function () {
    $root = folderWith([
        'src/Integrations/Google/Read/ListCall.php' => '<?php namespace Acme\Integrations\Google\Read; class ListCall {}',
        'src/Integrations/Mail/Read/FetchCall.php' => '<?php namespace Acme\Integrations\Mail\Read; class FetchCall {}',
        'src/Other/Broken.php' => '<?php class {',
    ]);
    $Ratify = new Ratify($root, [new Anything, new ClassesIn('Acme\Integrations\<System>\Read', must: new BeFinal)], ['Acme' => 'src']);
    $Anything = $Ratify->tool(Anything::class);
    $classes = array_map(fn (Requirement $Requirement): ?string => $Requirement->Subject->class, $Ratify->checksForRule($Anything, 'Acme\Integrations\<System>\Read.beFinal')->requirements);

    expect($classes)->toBe([ListCall::class, FetchCall::class])
        ->and(fn () => $Ratify->allChecksFor($Anything))->toThrow(UnreadableFile::class);
});

it('finds a ClassesIn folder whatever its case', function () {
    $root = folderWith([
        'src/Rules/One.php' => '<?php namespace Acme\Rules; class One {}',
        'src/Other/Broken.php' => '<?php class {',
    ]);
    $Ratify = new Ratify($root, [new Anything, new ClassesIn('Acme\rules', must: new BeFinal)], ['Acme' => 'src']);
    $classes = array_map(fn (Requirement $Requirement): ?string => $Requirement->Subject->class, $Ratify->checksForRule($Ratify->tool(Anything::class), 'Acme\rules.beFinal')->requirements);

    expect($classes)->toBe(['Acme\Rules\One']);
});

it('reads every source root that a ClassesIn namespace covers', function () {
    $root = folderWith([
        'src/Tests/Shared.php' => '<?php namespace Acme\Tests; class Shared {}',
        'tests/Two.php' => '<?php namespace Acme\Tests; class Two {}',
        'other/Broken.php' => '<?php class {',
    ]);
    $Ratify = new Ratify($root, [new Anything, new ClassesIn('Acme\Tests', must: new BeFinal)], ['Acme' => 'src', 'Acme\Tests' => 'tests']);
    $classes = array_map(fn (Requirement $Requirement): ?string => $Requirement->Subject->class, $Ratify->checksForRule($Ratify->tool(Anything::class), 'Acme\Tests.beFinal')->requirements);

    expect($classes)->toBe(['Acme\Tests\Shared', 'Acme\Tests\Two']);
});

it('reads a nested root below a ClassesIn namespace', function () {
    $root = folderWith([
        'src/One.php' => '<?php namespace Acme; class One {}',
        'tests/Two.php' => '<?php namespace Acme\Tests; class Two {}',
    ]);
    $Ratify = new Ratify($root, [new Anything, new ClassesIn('Acme', must: new BeFinal)], ['Acme' => 'src', 'Acme\Tests' => 'tests']);
    $classes = array_map(fn (Requirement $Requirement): ?string => $Requirement->Subject->class, $Ratify->checksForRule($Ratify->tool(Anything::class), 'Acme.beFinal')->requirements);

    expect($classes)->toBe(['Acme\One', 'Acme\Tests\Two']);
});

it('resolves an ancestor outside a rule scope, and leaves out what is skipped', function () {
    $root = folderWith([
        'src/Rules/Child.php' => '<?php namespace Acme\Rules; class Child extends \\Acme\\Base {}',
        'src/Rules/Lost.php' => '<?php namespace Acme\Rules; class Lost extends \\Gone {}',
        'src/Base.php' => '<?php namespace Acme; class Base {}',
    ]);
    $define = [
        new Anything,
        new ClassesIn('Acme\Rules', must: new BeFinal),
        new EveryClass(new Implementing('Acme\Base'), must: new HaveSuffix('Child'), because: 'So.', name: 'base', mayMatchNothing: true),
    ];
    $Ratify = new Ratify($root, $define, ['Acme' => 'src']);
    $subjects = [];

    foreach ($Ratify->subjectsInPaths(['src/Rules'])->all() as $Subject) {
        $subjects[(string) $Subject->class] = $Subject;
    }

    expect($subjects['Acme\Rules\Child']->parents())->toBe(['Acme\Base'])
        ->and($subjects['Acme\Rules\Lost']->unresolved())->toBe(['Gone'])
        ->and($Ratify->checksForRule($Ratify->tool(Anything::class), 'Acme\Rules.beFinal')->requirements)->toEqual($Ratify->allChecksFor($Ratify->tool(Anything::class))->requirements)
        ->and($Ratify->checksForRule($Ratify->tool(Anything::class), 'base')->undecided)->not->toBeEmpty();

    $Skipped = new Ratify($root, $define, ['Acme' => 'src'], ['src/Base.php']);
    $Checker = $Skipped->tool(Anything::class);
    $only = $Skipped->checksForRule($Checker, 'base');
    $all = $Skipped->allChecksFor($Checker);

    expect($only->undecided)->toEqual($all->undecided)->not->toBeEmpty()
        ->and($only->requirements)->toEqual(array_values(array_filter($all->requirements, fn (Requirement $Requirement): bool => $Requirement->rule === 'base')));
});

it('takes a scoped path as it is written', function () {
    $Ratify = example();
    $rules = [OldThing::class, MinimumRule::class, OpenRule::class];

    expect(array_map(fn (Subject $Subject): ?string => $Subject->class, $Ratify->subjectsInPaths(['./src/Rules/'])->all()))->toBe($rules)
        ->and(array_map(fn (Subject $Subject): ?string => $Subject->class, $Ratify->subjectsInPaths(['src\\Rules'])->all()))->toBe($rules)
        ->and(array_map(fn (Subject $Subject): ?string => $Subject->class, $Ratify->subjectsInPaths(null)->all()))->toBe(array_map(fn (Subject $Subject): ?string => $Subject->class, $Ratify->Subjects->all()));
});

it('parses a file once across a rule and the whole project', function () {
    $root = folderWith(['src/Rules/One.php' => '<?php namespace Acme\Rules; class One {}']);
    $Ratify = new Ratify($root, [new Anything, new ClassesIn('Acme\Rules', must: new BeFinal)], ['Acme' => 'src']);
    $Anything = $Ratify->tool(Anything::class);
    $rule = $Ratify->checksForRule($Anything, 'Acme\Rules.beFinal');

    file_put_contents("$root/src/Rules/One.php", '<?php class {');
    $all = $Ratify->allChecksFor($Anything);

    expect($all->requirements)->toEqual($rule->requirements);
});
