<?php

use Acme\Rules\OpenRule;
use InvalidArgumentException;
use Tests\Fixtures\Anything;
use Tests\Fixtures\Bundle;
use Tests\Fixtures\DependencyChecker;
use Tests\Fixtures\PlacedReader;
use Tests\Fixtures\Placing;
use Tests\Fixtures\Selecting;
use Tests\Fixtures\SettingReader;
use Tests\Fixtures\StyleChecker;
use Zerotoprod\Ratify\ClassesIn;
use Zerotoprod\Ratify\CodeLivesIn;
use Zerotoprod\Ratify\Contribution;
use Zerotoprod\Ratify\EveryClass;
use Zerotoprod\Ratify\Except;
use Zerotoprod\Ratify\Exempt;
use Zerotoprod\Ratify\Expectation;
use Zerotoprod\Ratify\Expectations\BeFinal;
use Zerotoprod\Ratify\Expectations\BeUsedOnlyBy;
use Zerotoprod\Ratify\Expectations\Extend;
use Zerotoprod\Ratify\Expectations\HaveAttributes;
use Zerotoprod\Ratify\Expectations\HaveParameterAttributes;
use Zerotoprod\Ratify\Expectations\HaveSuffix;
use Zerotoprod\Ratify\Expectations\Implement;
use Zerotoprod\Ratify\Expectations\NotExtend;
use Zerotoprod\Ratify\Expectations\NotHaveAttributes;
use Zerotoprod\Ratify\Expectations\NotImplement;
use Zerotoprod\Ratify\Expectations\NotUse;
use Zerotoprod\Ratify\Expectations\OrderParametersBy;
use Zerotoprod\Ratify\Expectations\UseOnly;
use Zerotoprod\Ratify\Expectations\UseTraits;
use Zerotoprod\Ratify\ExternalTool;
use Zerotoprod\Ratify\Kind;
use Zerotoprod\Ratify\Preset;
use Zerotoprod\Ratify\ProblemKind;
use Zerotoprod\Ratify\Ratify;
use Zerotoprod\Ratify\Selector;
use Zerotoprod\Ratify\Selectors\AnyOf;
use Zerotoprod\Ratify\Selectors\Implementing;
use Zerotoprod\Ratify\Selectors\In;
use Zerotoprod\Ratify\Selectors\Named;
use Zerotoprod\Ratify\Selectors\Not;
use Zerotoprod\Ratify\Selectors\OfKind;

it('reports what only a look at the project shows', function (array $define, string ...$problems) {
    // @phpstan-ignore argument.type (a data set has lists)
    expect(problemsOf(anything($define)))->toBe($problems);
})->with([
    'nothing' => [[new ClassesIn('Acme\Rules', must: new BeFinal), new EveryClass(new In('Acme'), must: new BeFinal, because: 'So.', name: 'a')]],
    'a ClassesIn for a folder that is not there' => [[new ClassesIn('Acme\Rulez', must: new BeFinal)], 'missingFolder: There is no folder Acme\Rulez, which has a ClassesIn.'],
    'one that may be missing' => [[new ClassesIn('Acme\Rulez', must: new BeFinal), new CodeLivesIn('Acme'), new CodeLivesIn('Acme\Rulez', mayBeMissing: true)]],
    'one of a preset' => [[new Bundle([new ClassesIn('Acme\Rulez', must: new BeFinal)])]],
    'an exception that is not there' => [[new ClassesIn('Acme\Rules', must: new BeFinal, except: new Except('Acme\Rules\Gone', because: 'So.'))], 'missingClass: There is no Acme\Rules\Gone, which the ClassesIn of Acme\Rules excepts.'],
    'an expectation that names what is not there' => [[new ClassesIn('Acme\Rules', must: new NotUse('Acme\Gone'))], 'missingClass: There is no Acme\Gone, which the ClassesIn of Acme\Rules expects notUse.'],
    'an EveryClass expectation that names what is not there' => [[new EveryClass(new In('Acme\Rules'), must: new NotUse('Acme\Gone'), because: 'So.', name: 'a')], 'missingClass: There is no Acme\Gone, which a expects notUse.'],
    'an expectation that names what is there' => [[new ClassesIn('Acme\Rules', must: new NotUse(OpenRule::class))]],
    'an expectation that names what is not for this project to have' => [[new ClassesIn('Acme\Rules', must: new NotUse('Vendor\Gone', 'dd', 'Acme\*\Gone'))]],
    'an expectation of a preset that names what is not there' => [[new Bundle([new ClassesIn('Acme\Rules', must: new NotUse('Acme\Gone'))])]],
    'a rule that selects nothing' => [[new EveryClass(new In('Acme\Gone'), must: new BeFinal, because: 'So.', name: 'a'), new EveryClass(new In('Acme\Gone'), must: new BeFinal, because: 'So.', name: 'b', mayMatchNothing: true)], 'deadRule: a asks nothing of anything. It selects nothing, or only kinds that it cannot be asked of.'],
    'a rule that selects no kind that it is for' => [[new EveryClass(new OfKind(Kind::Enum), must: new BeFinal, because: 'So.', name: 'a')], 'deadRule: a asks nothing of anything. It selects nothing, or only kinds that it cannot be asked of.'],
    'an exemption where nothing is' => [[new EveryClass(new In('Acme'), must: new BeFinal, because: 'So.', name: 'a'), new Exempt('src/Gone', from: 'a', because: 'So.')], 'missingFolder: There is no src/Gone, where a is off.'],
    'an exemption where it is not asked' => [[new ClassesIn('Acme\Rules', must: new BeFinal), new Exempt('Acme\Actions', from: BeFinal::class, because: 'So.')], 'unusedExemption: The exemption of '.BeFinal::class.' in Acme\Actions changes nothing. It is not asked there, or another exemption covers it.'],
    'one that may be unused' => [[new ClassesIn('Acme\Rules', must: new BeFinal), new Exempt(['Acme\Actions', 'src/Gone'], from: BeFinal::class, because: 'So.', mayChangeNothing: true)], 'missingFolder: There is no src/Gone, where '.BeFinal::class.' is off.'],
    'an exemption of what another rule still asks' => [
        [new ClassesIn('Acme\Rules', must: new BeFinal), new EveryClass(new In('Acme\Rules'), must: new BeFinal, because: 'So.', name: 'sealed'), new Exempt(OpenRule::class, from: BeFinal::class, because: 'So.')],
        'unusedExemption: The exemption of '.BeFinal::class.' in Acme\Rules\OpenRule changes nothing. Acme\Rules\OpenRule is still asked beFinal, by sealed.',
    ],
    'an exemption of a class within that of its folder' => [
        [new ClassesIn('Acme\Rules', must: new BeFinal), new Exempt(['Acme\Rules', OpenRule::class], from: BeFinal::class, because: 'So.')],
        'unusedExemption: The exemption of '.BeFinal::class.' in Acme\Rules\OpenRule changes nothing. It is not asked there, or another exemption covers it.',
    ],
    'what cannot both hold' => [
        [new ClassesIn('Acme\Rules', must: new HaveSuffix('Rule')), new EveryClass(new In(OpenRule::class), must: new BeFinal, because: 'So.', name: 'open', mayMatchNothing: true), new EveryClass(new In('Acme\Rules'), must: new HaveSuffix('Handler'), because: 'So.', name: 'handlers')],
        'contradiction: Acme\Rules\MinimumRule cannot meet both Acme\Rules.haveSuffix and handlers.',
        'contradiction: Acme\Rules\OpenRule cannot meet both Acme\Rules.haveSuffix and handlers.',
    ],
    'files in no folder' => [[new CodeLivesIn(['Acme\Actions', 'Acme\Rules'])], 'strayFile: Acme\Integrations\Google\GoogleClient is in no folder of a CodeLivesIn.', 'strayFile: Acme\Integrations\Google\Read\ListCall is in no folder of a CodeLivesIn.', 'strayFile: Acme\Integrations\Mail\Read\FetchCall is in no folder of a CodeLivesIn.'],
    'a folder below one that is covered alone' => [[new CodeLivesIn(['Acme\Actions', 'Acme\Rules']), new CodeLivesIn('Acme\Integrations\<System>', includingSubfolders: false)], 'strayFile: Acme\Integrations\Google\Read\ListCall is in no folder of a CodeLivesIn.', 'strayFile: Acme\Integrations\Mail\Read\FetchCall is in no folder of a CodeLivesIn.'],
    'covered folders that are not there' => [[new CodeLivesIn(['Acme', 'Acme\Sources\<System>', 'Acme\Values'])], 'missingFolder: There is no folder Acme\Sources\<System>.', 'missingFolder: There is no folder Acme\Values.'],
    'a class that has to be in each folder' => [[new CodeLivesIn('Acme'), new CodeLivesIn('Acme\Integrations\<System>', eachContaining: '<System>Client')], 'missingClass: Acme\Integrations\Mail\MailClient is not there.'],
    'a folder written out says how, and not its pattern' => [[new CodeLivesIn('Acme'), new CodeLivesIn('Acme\Integrations\<System>\Read', includingSubfolders: false), new CodeLivesIn('Acme\Integrations\Google\Read', eachContaining: ['Gone'])], 'missingClass: Acme\Integrations\Google\Read\Gone is not there.'],
]);

it('reports what each kind of expectation names and is not there', function (Expectation $Expectation): void {
    $Ratify = anything([new EveryClass(new In('Acme\Rules'), must: $Expectation, because: 'So.', name: 'a')]);

    expect(problemsOf($Ratify))->toContain("missingClass: There is no Acme\Gone, which a expects {$Expectation::name()}.");
})->with([
    'notUse' => [new NotUse('Acme\Gone')],
    'useOnly' => [new UseOnly('Acme\Gone')],
    'beUsedOnlyBy' => [new BeUsedOnlyBy('Acme\Gone')],
    'extend' => [new Extend('Acme\Gone')],
    'notExtend' => [new NotExtend('Acme\Gone')],
    'implement' => [new Implement('Acme\Gone')],
    'notImplement' => [new NotImplement('Acme\Gone')],
    'useTraits' => [new UseTraits('Acme\Gone')],
    'haveAttributes' => [new HaveAttributes('Acme\Gone')],
    'notHaveAttributes' => [new NotHaveAttributes('Acme\Gone')],
    'orderParametersBy' => [new OrderParametersBy('Acme\Gone')],
    'haveParameterAttributes value' => [new HaveParameterAttributes(['Acme\Rules' => 'Acme\Gone'])],
    'haveParameterAttributes key' => [new HaveParameterAttributes(['Acme\Gone' => 'Acme\Rules'])],
]);

it('reports a folder without files, and places that are not there', function () {
    $root = folderWith(['src/Rules/One.php' => '<?php namespace Acme\Rules; final class One {}']);
    mkdir("$root/src/Empty");

    expect(problemsOf(new Ratify($root, [new Anything, new CodeLivesIn(['Acme', 'Acme\Empty'])], ['Acme' => 'src', 'Acme\Tests' => 'tests'], ['gone'])))->toBe([
        'emptyFolder: Acme\Empty has no files.',
        'missingFolder: `namespaces` has tests for Acme\Tests, and there is no such folder.',
        'missingFolder: There is no gone, which is in `skipping`.',
    ]);
});

it('reports what is asked where no tool looks, once for each rule', function () {
    $define = [new ClassesIn('Acme', must: new BeFinal), new EveryClass(new In('Acme\Rules'), must: new HaveSuffix('Rule'), because: 'So.', name: 'a')];

    expect(problemsOf(definition([new StyleChecker(['src'], skipping: ['src/Integrations']), ...$define])))
        ->toBe(['unchecked: Acme.beFinal is asked where no tool that checks it looks, such as src/Integrations/Google/GoogleClient.php.'])
        // One that looks there and does not check it is no help.
        ->and(definition([new StyleChecker(['src'], skipping: ['src/Integrations']), new DependencyChecker(['src']), ...$define])->problems())->toHaveCount(1)
        ->and(definition([new StyleChecker(['src'], skipping: ['src/Integrations']), new Anything, ...$define])->problems())->toBeEmpty();
});

it('does not take what cannot be known for a pass, or let it hide the rest', function () {
    $root = folderWith(['src/One.php' => '<?php namespace Acme; class One extends \Gone {} class Two {}']);
    $define = [new EveryClass(new Implementing('Acme\Handler'), must: new HaveSuffix('Handler'), because: 'So.', name: 'handlers', mayMatchNothing: true), new EveryClass(new In('Acme'), must: new BeFinal, because: 'So.', name: 'final')];
    $Ratify = definition([new StyleChecker(['src']), new DependencyChecker(['src']), new ClassesIn('Acme', must: new UseOnly('Acme')), ...$define], root: $root);
    $Checks = $Ratify->allChecksFor($Ratify->tool(StyleChecker::class));

    expect($Checks->requirements)->toHaveCount(2)
        ->and([$Checks->undecided[0]->rule, $Checks->undecided[0]->message])->toBe(['handlers', 'Acme\One in src/One.php has ancestors that were not found: Gone.'])
        // A tool that does not have the rule is not told.
        ->and($Ratify->allChecksFor($Ratify->tool(DependencyChecker::class))->undecided)->toBeEmpty()
        ->and(problemsOf($Ratify))->toBe(['undecided: Whether handlers is asked of Acme\One cannot be said. Acme\One in src/One.php has ancestors that were not found: Gone.'])
        ->and($Ratify->printed()['undecided'])->toEqual((object) ['src/One.php' => (object) ['Acme\One' => [
            (object) ['rule' => 'handlers', 'message' => 'Acme\One in src/One.php has ancestors that were not found: Gone.', 'line' => 1, 'tools' => ['checker']],
        ]]])
        ->and(problemsOf(anything([...$define, new Exempt('Acme\One', from: 'handlers', because: 'So.')], $root)))->toBeEmpty();
});

it('reads a class of an expectation that asks for a parent', function () {
    expect(askedOf(anything([new ClassesIn('Acme\Rules', must: new Extend('\Acme\Rule'))]), OpenRule::class))->toBe(['Acme\Rules.extend' => ['extend' => 'Acme\Rule']]);
});

/**
 * A project with a folder of its own for each case.
 *
 * @param  list<Contribution|Preset|Exempt>  $define
 * @param  list<string>  $skipping
 */
function orders(array $define, array $skipping = []): Ratify
{
    $root = folderWith([
        'src/Orders/Place.php' => '<?php namespace Acme\Orders; final class Place {} final class Several {}',
        'routes/web.php' => '<?php',
        'tests/Unit/OneTest.php' => '<?php',
    ]);
    mkdir("$root/src/Empty");

    return new Ratify($root, $define, ['Acme' => 'src'], $skipping);
}

it('matches the case of a namespace to the folder, and of a path to nothing', function (Exempt $Exempt, array $problems, array $paths) {
    $Ratify = orders([new Anything, new StyleChecker(['src']), new EveryClass(new In('Acme'), must: new BeFinal, because: 'So.', name: 'a'), $Exempt]);

    expect(problemsOf($Ratify))->toBe($problems)
        ->and(array_column($Ratify->disabledRulesFor($Ratify->tool(StyleChecker::class)), 'path'))->toBe($paths);
})->with([
    'a namespace' => [new Exempt('Acme\orders', from: 'a', because: 'So.', mayChangeNothing: true), [], []],
    'a path' => [new Exempt('src/orders', from: 'a', because: 'So.', mayChangeNothing: true), ['missingFolder: There is no src/orders, where a is off.'], []],
]);

it('gives the folder as it is spelled, and skips it', function () {
    $Ratify = orders([new Anything, new ClassesIn('Acme', must: new BeFinal)], ['Acme\orders']);

    expect($Ratify->problems())->toBeEmpty()
        ->and($Ratify->skippedPaths())->toBe(['src/Orders'])
        ->and(asked($Ratify)->requirements)->toBeEmpty();
});

it('checks the places that a setting names', function (string $place, string ...$problems) {
    expect(problemsOf(orders([new PlacedReader(['src', 'tests'], ['src/Orders/Gone']), new Placing([$place])])))->toBe($problems);
})->with([
    'a misspelled namespace' => ['Acme\Ordrs', 'missingFolder: There is no Acme\Ordrs, which placing is about.'],
    'a misspelled root' => ['Ap\Orders', 'missingFolder: There is no Ap\Orders, which placing is about. It is in none of `namespaces`. Write its path, such as `tests/Unit`.'],
    'a misspelled path' => ['routs/', 'missingFolder: There is no routs/, which placing is about.'],
    'a second class of a file' => ['Acme\Orders\Several'],
    'an empty folder' => ['Acme\Empty'],
    'a folder that is looked at' => ['tests/Unit'],
    'a file that is looked at' => ['tests/Unit/OneTest.php'],
    'a folder outside the paths' => ['routes/', 'unchecked: placing is about routes/, where no tool that reads it looks.'],
]);

it('reports a place that is all skipped, unless a reader does not say where it looks', function () {
    $define = [new PlacedReader(['src']), new Placing(['Acme\Orders'])];

    expect(problemsOf(orders($define, ['src/Orders'])))->toBe(['unchecked: placing is about Acme\Orders, where no tool that reads it looks.'])
        ->and(problemsOf(orders([new SettingReader, ...$define], ['src/Orders'])))->toBeEmpty();
});

it('finds the first missed file of the checkers that apply, for each BeUsedOnlyBy row', function (bool $seesAll) {
    $root = folderWith([
        'src/A/Free.php' => '<?php namespace Acme\A; final class Free {}',
        'src/Actions/Allowed.php' => '<?php namespace Acme\Actions; final class Allowed {}',
        'src/Rules/One.php' => '<?php namespace Acme\Rules; final class One {}',
        'src/Rules/Two.php' => '<?php namespace Acme\Rules; final class Two {}',
        'src/Z/Free.php' => '<?php namespace Acme\Z; final class Free {}',
    ]);
    $tools = [
        new ExternalTool('a', [BeUsedOnlyBy::class], ['src/Rules']),
        new ExternalTool('b', [BeUsedOnlyBy::class], ['src/A', 'src/Rules']),
    ];

    if ($seesAll) {
        $tools[] = new ExternalTool('c', [BeUsedOnlyBy::class], ['src']);
    }

    $Ratify = new Ratify($root, [...$tools, new ClassesIn('Acme\Rules', must: new BeUsedOnlyBy('Acme\Actions'))], ['Acme' => 'src']);

    expect(problemsOf($Ratify))->toBe($seesAll ? [] : [
        'unchecked: Acme\Rules.beUsedOnlyBy can be broken in any file, and no tool that checks it looks at all of them. One that is missed is src/A/Free.php.',
    ]);
})->with(['one looks at all of them' => [true], 'none looks at all of them' => [false]]);

it('checks places and settings that name the same folder', function () {
    $root = folderWith([
        'src/Rules/One.php' => '<?php namespace Acme\Rules; final class One {}',
        'src/Rules/Two.php' => '<?php namespace Acme\Rules; final class Two {}',
    ]);
    $Ratify = new Ratify($root, [
        new Anything,
        new PlacedReader(['src']),
        new Placing(['src/Rules', 'src/Rules/One.php', 'Acme\Rules']),
        new ClassesIn('Acme\Rules', must: new BeFinal),
    ], ['Acme' => 'src']);

    expect(problemsOf($Ratify))->toBeEmpty()
        ->and($Ratify->problems())->toBeEmpty();
});

it('checks the selectors that a setting holds', function (Selecting|Bundle $Setting, string ...$problems) {
    expect(problemsOf(orders([new SettingReader, $Setting])))->toBe($problems);
})->with([
    'one that selects' => [new Selecting(new In('Acme'))],
    'one that selects nothing' => [new Selecting(new In('Acme\Dta')), 'deadRule: pure selects no class by {"in":["Acme\\\\Dta"]}.'],
    'one partly misspelled' => [new Selecting(new In('Acme\Orders', 'Acme\Vlues')), 'missingClass: There is no Acme\Vlues, which pure selects by.'],
    'one under a Not' => [new Selecting(new Not(new In('Acme\Vlues'))), 'missingClass: There is no Acme\Vlues, which pure selects by.'],
    'one of a preset' => [new Bundle([new Selecting(new In('Acme\Orders', 'Acme\Vlues'))]), 'missingClass: There is no Acme\Vlues, which pure selects by.'],
    'a vendor class' => [new Selecting(new AnyOf(new In('Acme'), new In('Vendor\Gone')))],
]);

it('takes a parent that is not found for a match', function () {
    $root = folderWith(['src/One.php' => '<?php namespace Acme; class One extends \Gone {}']);

    expect(new Ratify($root, [new SettingReader, new Selecting(new Implementing('Acme\Handler'))], ['Acme' => 'src'])->problems())
        ->each(fn ($Problem) => $Problem->kind->not->toBe(ProblemKind::DeadRule));
});

it('holds each folder of eachFolder to the class that the rule names, unless it is excepted', function () {
    $root = folderWith([
        'src/Integrations/FusionAuth/Client.php' => '<?php namespace Acme\Integrations\FusionAuth; final class Client {}',
        'src/Integrations/Mail/Client.php' => '<?php namespace Acme\Integrations\Mail; final class Client {}',
        'src/Integrations/Assets/Layout.php' => '<?php namespace Acme\Integrations\Assets; final class Layout {}',
        'src/Providers/FusionAuthServiceProvider.php' => '<?php namespace Acme\Providers; final class FusionAuthServiceProvider {}',
    ]);
    $providers = new EveryClass(
        new Named('Acme\Providers\<System>ServiceProvider'),
        must: new BeFinal,
        because: 'So.',
        name: 'providers',
        eachFolder: 'Acme\Integrations\<System>',
        exceptFolders: 'Acme\Integrations\Assets',
    );

    expect(problemsOf(anything([$providers], $root)))->toBe([
        'missingClass: Acme\Providers\MailServiceProvider is not there, which providers asks of Acme\Integrations\Mail.',
    ]);
});

it('refuses an eachFolder that is not a Named, or names a <Name> that it does not have', function (Selector $Selector, string $eachFolder, string $message) {
    expect(fn () => new EveryClass($Selector, must: new BeFinal, because: 'So.', name: 'providers', eachFolder: $eachFolder))
        ->toThrow(InvalidArgumentException::class, $message);
})->with([
    'not a Named' => [new In('Acme\Providers'), 'Acme\Integrations\<System>', 'providers has an eachFolder, so it takes one Named, which names the class of each folder.'],
    'a Name that the folder does not have' => [new Named('Acme\Providers\<Other>ServiceProvider'), 'Acme\Integrations\<System>', 'providers names a <Name> that its eachFolder, Acme\Integrations\<System>, does not have.'],
]);
