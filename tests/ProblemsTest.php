<?php

use Acme\Rules\OpenRule;
use Tests\Fixtures\Anything;
use Tests\Fixtures\Bundle;
use Tests\Fixtures\Checker;
use Tests\Fixtures\DependencyChecker;
use Zerotoprod\Ratify\Covers;
use Zerotoprod\Ratify\Except;
use Zerotoprod\Ratify\Exemption;
use Zerotoprod\Ratify\Expectations\HasSuffix;
use Zerotoprod\Ratify\Expectations\IsFinal;
use Zerotoprod\Ratify\Expectations\MayUse;
use Zerotoprod\Ratify\Expectations\MustExtend;
use Zerotoprod\Ratify\Kind;
use Zerotoprod\Ratify\Ratify;
use Zerotoprod\Ratify\Rule;
use Zerotoprod\Ratify\Selectors\Implementing;
use Zerotoprod\Ratify\Selectors\OfKind;
use Zerotoprod\Ratify\Shape;

it('reports what only a look at the project shows', function (array $define, string ...$problems) {
    // @phpstan-ignore argument.type (a data set has lists)
    expect(problemsOf(anything($define)))->toBe($problems);
})->with([
    'nothing' => [[new Shape('Acme\Rules', new IsFinal), new Rule('a', 'Acme', new IsFinal, 'So.')]],
    'a shape for a folder that is not there' => [[new Shape('Acme\Rulez', new IsFinal)], 'missingFolder: There is no folder Acme\Rulez, which has a shape.'],
    'one that may be missing' => [[new Shape('Acme\Rulez', new IsFinal), new Covers('Acme'), new Covers('Acme\Rulez', optional: true)]],
    'one of a preset' => [[new Bundle([new Shape('Acme\Rulez', new IsFinal)])]],
    'an exception that is not there' => [[new Shape('Acme\Rules', new IsFinal, except: new Except('Acme\Rules\Gone', 'So.'))], 'missingClass: There is no Acme\Rules\Gone, which the shape of Acme\Rules excepts.'],
    'a rule that selects nothing' => [[new Rule('a', 'Acme\Gone', new IsFinal, 'So.'), new Rule('b', 'Acme\Gone', new IsFinal, 'So.', optional: true)], 'deadRule: a asks nothing of anything. It selects nothing, or only kinds that it cannot be asked of.'],
    'a rule that selects no kind that it is for' => [[new Rule('a', new OfKind(Kind::Enum), new IsFinal, 'So.')], 'deadRule: a asks nothing of anything. It selects nothing, or only kinds that it cannot be asked of.'],
    'an exemption where nothing is' => [[new Rule('a', 'Acme', new IsFinal, 'So.'), new Exemption('a', 'src/Gone', 'So.')], 'missingFolder: There is no src/Gone, where a is off.'],
    'an exemption where it is not asked' => [[new Shape('Acme\Rules', new IsFinal), new Exemption(IsFinal::class, 'Acme\Actions', 'So.')], 'unusedExemption: The exemption of '.IsFinal::class.' in Acme\Actions changes nothing. It is not asked there, or another exemption covers it.'],
    'one that may be unused' => [[new Shape('Acme\Rules', new IsFinal), new Exemption(IsFinal::class, ['Acme\Actions', 'src/Gone'], 'So.', optional: true)], 'missingFolder: There is no src/Gone, where '.IsFinal::class.' is off.'],
    'an exemption of what another rule still asks' => [
        [new Shape('Acme\Rules', new IsFinal), new Rule('sealed', 'Acme\Rules', new IsFinal, 'So.'), new Exemption(IsFinal::class, OpenRule::class, 'So.')],
        'unusedExemption: The exemption of '.IsFinal::class.' in Acme\Rules\OpenRule changes nothing. Acme\Rules\OpenRule is still asked isFinal, by sealed.',
    ],
    'an exemption of a class within that of its folder' => [
        [new Shape('Acme\Rules', new IsFinal), new Exemption(IsFinal::class, ['Acme\Rules', OpenRule::class], 'So.')],
        'unusedExemption: The exemption of '.IsFinal::class.' in Acme\Rules\OpenRule changes nothing. It is not asked there, or another exemption covers it.',
    ],
    'what cannot both hold' => [
        [new Shape('Acme\Rules', new HasSuffix('Rule')), new Rule('open', OpenRule::class, new IsFinal, 'So.', optional: true), new Rule('handlers', 'Acme\Rules', new HasSuffix('Handler'), 'So.')],
        'contradiction: Acme\Rules\MinimumRule cannot meet both Acme\Rules.hasSuffix and handlers.',
        'contradiction: Acme\Rules\OpenRule cannot meet both Acme\Rules.hasSuffix and handlers.',
    ],
    'files in no folder' => [[new Covers(['Acme\Actions', 'Acme\Rules'])], 'uncovered: Acme\Integrations\Google\GoogleClient is in no folder of a Covers.', 'uncovered: Acme\Integrations\Google\Read\ListCall is in no folder of a Covers.', 'uncovered: Acme\Integrations\Mail\Read\FetchCall is in no folder of a Covers.'],
    'a folder below one that is covered alone' => [[new Covers(['Acme\Actions', 'Acme\Rules']), new Covers('Acme\Integrations\<System>', below: false)], 'uncovered: Acme\Integrations\Google\Read\ListCall is in no folder of a Covers.', 'uncovered: Acme\Integrations\Mail\Read\FetchCall is in no folder of a Covers.'],
    'covered folders that are not there' => [[new Covers(['Acme', 'Acme\Sources\<System>', 'Acme\Values'])], 'missingFolder: There is no folder Acme\Sources\<System>.', 'missingFolder: There is no folder Acme\Values.'],
    'a class that has to be in each folder' => [[new Covers('Acme'), new Covers('Acme\Integrations\<System>', classes: '<System>Client')], 'missingClass: Acme\Integrations\Mail\MailClient is not there.'],
    'a folder written out says how, and not its pattern' => [[new Covers('Acme'), new Covers('Acme\Integrations\<System>\Read', below: false), new Covers('Acme\Integrations\Google\Read', classes: ['Gone'])], 'missingClass: Acme\Integrations\Google\Read\Gone is not there.'],
]);

it('reports a folder without files, and places that are not there', function () {
    $root = folderWith(['src/Rules/One.php' => '<?php namespace Acme\Rules; final class One {}']);
    mkdir("$root/src/Empty");

    expect(problemsOf(new Ratify($root, [new Anything, new Covers(['Acme', 'Acme\Empty'])], ['Acme' => 'src', 'Acme\Tests' => 'tests'], ['gone'])))->toBe([
        'emptyFolder: Acme\Empty has no files.',
        'missingFolder: source has tests for Acme\Tests, and there is no such folder.',
        'missingFolder: There is no gone, which is in planted.',
    ]);
});

it('reports what is asked where no tool looks, once for each rule', function () {
    $define = [new Shape('Acme', new IsFinal), new Rule('a', 'Acme\Rules', new HasSuffix('Rule'), 'So.')];

    expect(problemsOf(definition([new Checker(['src'], skip: ['src/Integrations']), ...$define])))
        ->toBe(['unreached: Acme.isFinal is asked where no tool that checks it looks, such as src/Integrations/Google/GoogleClient.php.'])
        // One that looks there and does not check it is no help.
        ->and(definition([new Checker(['src'], skip: ['src/Integrations']), new DependencyChecker(['src']), ...$define])->problems())->toHaveCount(1)
        ->and(definition([new Checker(['src'], skip: ['src/Integrations']), new Anything, ...$define])->problems())->toBeEmpty();
});

it('does not take what cannot be known for a pass, or let it hide the rest', function () {
    $root = folderWith(['src/One.php' => '<?php namespace Acme; class One extends \Gone {} class Two {}']);
    $define = [new Rule('handlers', new Implementing('Acme\Handler'), new HasSuffix('Handler'), 'So.', optional: true), new Rule('final', 'Acme', new IsFinal, 'So.')];
    $Ratify = definition([new Checker(['src']), new DependencyChecker(['src']), new Shape('Acme', new MayUse('Acme')), ...$define], root: $root);
    $Asked = $Ratify->checks($Ratify->tool(Checker::class));

    expect($Asked->bounds)->toHaveCount(2)
        ->and([$Asked->undecided[0]->rule, $Asked->undecided[0]->message])->toBe(['handlers', 'Acme\One in src/One.php has ancestors that were not found: Gone.'])
        // A tool that does not have the rule is not told.
        ->and($Ratify->checks($Ratify->tool(DependencyChecker::class))->undecided)->toBeEmpty()
        ->and(problemsOf($Ratify))->toBe(['undecided: Whether handlers is asked of Acme\One cannot be said. Acme\One in src/One.php has ancestors that were not found: Gone.'])
        ->and($Ratify->printed()['undecided'])->toEqual((object) ['src/One.php' => (object) ['Acme\One' => [
            (object) ['rule' => 'handlers', 'message' => 'Acme\One in src/One.php has ancestors that were not found: Gone.', 'line' => 1, 'tools' => ['checker']],
        ]]])
        ->and(problemsOf(anything([...$define, new Exemption('handlers', 'Acme\One', 'So.')], $root)))->toBeEmpty();
});

it('reads a class of an expectation that asks for a parent', function () {
    expect(askedOf(anything([new Shape('Acme\Rules', new MustExtend('\Acme\Rule'))]), OpenRule::class))->toBe(['Acme\Rules.mustExtend' => ['mustExtend' => 'Acme\Rule']]);
});
