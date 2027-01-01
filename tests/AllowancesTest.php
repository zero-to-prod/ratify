<?php

use Tests\Fixtures\Bundle;
use Zerotoprod\Ratify\ClassesIn;
use Zerotoprod\Ratify\CodeLivesIn;
use Zerotoprod\Ratify\EveryClass;
use Zerotoprod\Ratify\Exempt;
use Zerotoprod\Ratify\Expectations\BeFinal;
use Zerotoprod\Ratify\Selectors\AnyOf;
use Zerotoprod\Ratify\Selectors\Implementing;
use Zerotoprod\Ratify\Selectors\In;

it('reports a mayMatchNothing where the selector selects a class', function (array $define, array $problems) {
    // @phpstan-ignore argument.type (a data set has lists)
    expect(problemsOf(anything($define, folderWith(['src/Rules/OpenRule.php' => '<?php namespace Acme\Rules; final class OpenRule {}']))))->toBe($problems);
})->with([
    'a selector that selects a class' => [
        [new EveryClass(new In('Acme\Rules'), must: new BeFinal, because: 'So.', name: 'a', mayMatchNothing: true)],
        ['unusedExemption: mayMatchNothing of a changes nothing: its selector selects classes.'],
    ],
    'a selector that selects nothing' => [[new EveryClass(new In('Acme\Gone'), must: new BeFinal, because: 'So.', name: 'a', mayMatchNothing: true)], []],
    'one of a preset' => [[new Bundle([new EveryClass(new In('Acme\Rules'), must: new BeFinal, because: 'So.', name: 'a', mayMatchNothing: true)])], []],
]);

it('does not count a selector that cannot be decided for a class as selecting it', function () {
    $root = folderWith(['src/Three.php' => '<?php namespace Acme; class Three extends \Gone {}']);

    expect(problemsOf(anything([new EveryClass(new Implementing('Acme\Handler'), must: new BeFinal, because: 'So.', name: 'handlers', mayMatchNothing: true)], $root)))
        ->toBe(['undecided: Whether handlers is asked of Acme\Three cannot be said. Acme\Three in src/Three.php has ancestors that were not found: Gone.']);
});

it('does not count a selector that captures two values for a class as selecting it', function () {
    $root = folderWith(['src/Rules/OpenRule.php' => '<?php namespace Acme\Rules; final class OpenRule {}']);

    // The branches capture <A> as Rules and as Acme, so it cannot be said whether the class is selected. Asking says that too.
    expect(problemsOf(anything([new EveryClass(new AnyOf(new In('Acme\<A>'), new In('<A>\Rules')), must: new BeFinal, because: 'So.', name: 'a', mayMatchNothing: true)], $root)))
        ->toBe(['undecided: Whether a is asked of Acme\Rules\OpenRule cannot be said. <A> is both Rules and Acme.']);
});

it('reports a mayBeMissing of a ClassesIn whose folder is there', function (array $files, array $problems) {
    expect(problemsOf(anything([new ClassesIn('Acme\Rules', must: new BeFinal, mayBeMissing: true)], folderWith($files))))->toBe($problems);
})->with([
    'a folder with a PHP file' => [
        ['src/Rules/OpenRule.php' => '<?php namespace Acme\Rules; final class OpenRule {}'],
        ['unusedExemption: mayBeMissing of Acme\Rules changes nothing: its folder is there.'],
    ],
    'a folder that is absent' => [['src/Other/One.php' => '<?php namespace Acme\Other; final class One {}'], []],
    // Git does not track an empty folder, so it is not there in a clean checkout.
    'a folder with no PHP file' => [['src/Rules/.gitkeep' => ''], []],
]);

it('does not report a mayBeMissing of a ClassesIn of a preset', function () {
    $root = folderWith(['src/Rules/OpenRule.php' => '<?php namespace Acme\Rules; final class OpenRule {}']);

    expect(problemsOf(anything([new Bundle([new ClassesIn('Acme\Rules', must: new BeFinal, mayBeMissing: true)])], $root)))->toBeEmpty();
});

it('reports a mayBeMissing of a CodeLivesIn whose folders have classes', function (array $files, array $problems) {
    expect(problemsOf(anything([new CodeLivesIn('Acme\Rules', mayBeMissing: true), new ClassesIn('Acme\Rules', must: new BeFinal)], folderWith($files))))->toBe($problems);
})->with([
    'a folder with a class' => [
        ['src/Rules/OpenRule.php' => '<?php namespace Acme\Rules; final class OpenRule {}'],
        ['unusedExemption: mayBeMissing of the CodeLivesIn of Acme\Rules changes nothing: they have classes.'],
    ],
    'a folder that is absent' => [['src/Other/.gitkeep' => ''], []],
    'a folder with a file that declares no class' => [['src/Rules/_register.php' => '<?php'], []],
]);

it('reports a mayChangeNothing of an exemption that turns something off, and not one that turns nothing off', function (array $define, array $files, array $problems) {
    // @phpstan-ignore argument.type (a data set has lists)
    expect(problemsOf(anything($define, folderWith($files))))->toBe($problems);
})->with([
    'an exemption that turns something off' => [
        [new ClassesIn('Acme\Rules', must: new BeFinal), new Exempt('Acme\Rules\OpenRule', from: BeFinal::class, because: 'So.', mayChangeNothing: true)],
        ['src/Rules/OpenRule.php' => '<?php namespace Acme\Rules; final class OpenRule {}'],
        ['unusedExemption: mayChangeNothing of the exemption of '.BeFinal::class.' in Acme\Rules\OpenRule is not needed: it turns '.BeFinal::class.' off there.'],
    ],
    'an exemption that turns nothing off' => [
        [new ClassesIn('Acme\Rules', must: new BeFinal), new Exempt('Acme\Actions', from: BeFinal::class, because: 'So.', mayChangeNothing: true)],
        ['src/Rules/OpenRule.php' => '<?php namespace Acme\Rules; final class OpenRule {}', 'src/Actions/Run.php' => '<?php namespace Acme\Actions; class Run {}'],
        [],
    ],
]);
