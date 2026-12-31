<?php

use Acme\Rules\OpenRule;
use Tests\Fixtures\Anything;
use Zerotoprod\Ratify\Checker;
use Zerotoprod\Ratify\ClassesIn;
use Zerotoprod\Ratify\EveryClass;
use Zerotoprod\Ratify\Expectation;
use Zerotoprod\Ratify\Expectations\BeFinal;
use Zerotoprod\Ratify\Expectations\HaveSuffix;
use Zerotoprod\Ratify\Place;
use Zerotoprod\Ratify\Ratify;
use Zerotoprod\Ratify\Selectors\In;
use Zerotoprod\Ratify\Selectors\Pattern;
use Zerotoprod\Ratify\Source;
use Zerotoprod\Ratify\Subject;

it('keeps what a place found for one source, and a new source sees what changed', function () {
    $root = folderWith(['src/Rules/One.php' => '<?php namespace Acme\Rules; class One {}']);
    $Source = new Source($root, ['Acme' => 'src']);
    $Place = new Place('src/R*', $Source);
    $found = $Place->found();

    mkdir("$root/src/Read");

    expect($found)->toBe(['src/Rules' => null])
        ->and($Place->found())->toBe($found)
        ->and(new Place('src/R*', new Source($root, ['Acme' => 'src']))->found())->toBe(['src/Read' => null, 'src/Rules' => null])
        ->and(new Place('Gone\Deep', new Source($root, ['Gone' => 'gone']))->found())->toBeEmpty();
});

it('matches a compiled pattern the same on repeated calls', function () {
    $match = fn (string $pattern, string $name, bool $isBelow = false): ?array => Pattern::match($pattern, $name, $isBelow);

    expect($match('Acme\<System>\<System>Client', 'Acme\Google\GoogleClient'))->toBe(['System' => 'Google'])
        ->and($match('Acme\<System>\<System>Client', 'acme\google\googleclient'))->toBe(['System' => 'google'])
        ->and($match('Acme\<System>\<System>Client', 'Acme\Google\MailClient'))->toBeNull()
        ->and($match('Acme\*', 'Acme\Google'))->toBe([])
        ->and($match('Acme\*', 'Acme\Google\Deep'))->toBeNull()
        ->and($match('Acme\<Name>', OpenRule::class, isBelow: true))->toBe(['Name' => 'Rules'])
        ->and($match('Acme\<Name>', 'Acme\Rules', isBelow: true))->toBeNull();
});

it('matches a literal pattern as the regex did', function (string $pattern, string $name, bool $isBelow, ?array $captures) {
    expect(Pattern::match($pattern, $name, $isBelow))->toBe($captures);
})->with([
    'exact case' => ['Acme\Rules', 'Acme\Rules', false, []],
    'mixed case' => ['Acme\Rules', 'acme\rules', false, []],
    'deeper namespace' => ['Acme\Rules', 'Acme\Rules\One', false, null],
    'is below deeper' => ['Acme\Rules', 'Acme\Rules\One', true, []],
    'is below mixed case' => ['Acme\Rules', 'ACME\rules\One', true, []],
    'is below sibling prefix' => ['Acme\Rules', 'Acme\RulesOld\One', true, null],
    'is below equal to folder' => ['Acme\Rules', 'Acme\Rules', true, null],
    'is below trailing separator' => ['Acme\Rules', 'Acme\Rules\\', true, null],
    'is below empty name' => ['Acme\Rules', '', true, null],
    'exact empty name' => ['Acme\Rules', '', false, null],
    'empty pattern falls back' => ['', 'Acme\Rules', false, null],
    'empty pattern below falls back' => ['', '\\Acme\Rules', true, []],
    'trailing backslash falls back' => ['Acme\Rules\\', 'Acme\Rules\\', false, []],
    'regex characters are literal' => ['Acme\Rules.(One)', 'Acme\Rules.(One)', false, []],
    'wildcard still matches' => ['Acme\*', 'Acme\One', false, []],
    'name capture still matches' => ['Acme\<Name>', 'Acme\One', false, ['Name' => 'One']],
]);

it('keeps the public one answer across branches', function () {
    expect(Pattern::one([], ['Name']))->toBeNull()
        ->and(Pattern::one([['Name' => 'One', 'Other' => 'A'], ['Name' => 'One', 'Other' => 'B']], ['Name']))->toBe(['Name' => 'One']);
});

it('keeps a definition snapshot for both its files and its subjects', function () {
    $root = folderWith(['src/One.php' => '<?php namespace Acme; class One {}']);
    $Ratify = new Ratify($root, [new Anything], ['Acme' => 'src']);
    $Ratify->Source->files();
    file_put_contents("$root/src/Two.php", '<?php namespace Acme; class Two {}');

    expect(array_map(fn (Subject $Subject): ?string => $Subject->class, $Ratify->Subjects->all()))->toBe(['Acme\One'])
        ->and(new Ratify($root, [new Anything], ['Acme' => 'src'])->Source->files())->toContain('src/Two.php');
});

it('gives the contributions of one type the same list on every ask', function () {
    $Ratify = new Ratify(folderWith(['src/One.php' => '<?php']), [new Anything], ['Acme' => 'src']);
    $tools = $Ratify->all(Anything::class);
    $tools[] = new Anything;

    expect($Ratify->all(Anything::class))->toHaveCount(1)
        ->and($Ratify->own(Anything::class))->toHaveCount(1);
});

it('asks a tool about each kind of expectation once, and keeps its rules and answers', function () {
    $root = folderWith(['src/One.php' => '<?php namespace Acme; class One {}']);
    $Checker = new class implements Checker
    {
        public int $calls = 0;

        /** @var array<class-string<Expectation>, bool> */
        public array $answers = [];

        public function key(): string
        {
            return 'counter';
        }

        public function reads(): array
        {
            return [];
        }

        public function canCheck(Expectation $Expectation, Ratify $Ratify): bool
        {
            $this->calls++;

            return $this->answers[$Expectation::class] ?? true;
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
        new ClassesIn('Acme', must: [new BeFinal, new HaveSuffix('One')]),
        new EveryClass(new In('Acme'), must: new BeFinal, because: 'So.', name: 'sealed', mayMatchNothing: true),
        new EveryClass(new In('Acme\Gone'), must: new BeFinal, because: 'So.', name: 'empty', mayMatchNothing: true),
    ], ['Acme' => 'src']);
    $Checker->answers = [HaveSuffix::class => false];
    $afterDefinition = $Checker->calls;
    $rules = $Ratify->rulesFor($Checker);

    expect($rules)->toBe(['Acme.beFinal', 'empty', 'sealed'])
        ->and($Checker->calls)->toBe($afterDefinition + 2)
        ->and($Ratify->rulesFor($Checker))->toBe($rules)
        ->and($Checker->calls)->toBe($afterDefinition + 2);

    $checks = $Ratify->checksForRule($Checker, 'Acme.beFinal');

    expect($checks->requirements)->toHaveCount(1)
        ->and($Checker->calls)->toBe($afterDefinition + 2)
        ->and($Ratify->checksForRule($Checker, 'Acme.beFinal'))->toEqual($checks)
        ->and($Checker->calls)->toBe($afterDefinition + 2)
        ->and($Ratify->allChecksFor($Checker)->requirements)->toHaveCount(2)
        ->and($Checker->calls)->toBe($afterDefinition + 2);

    $empty = $Ratify->checksForRule($Checker, 'empty');

    expect($empty->requirements)->toBeEmpty()
        ->and($empty->undecided)->toBeEmpty()
        ->and($Checker->calls)->toBe($afterDefinition + 2);
});
