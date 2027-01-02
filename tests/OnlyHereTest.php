<?php

use Zerotoprod\Ratify\ClassesIn;
use Zerotoprod\Ratify\CodeLivesIn;
use Zerotoprod\Ratify\Contribution;
use Zerotoprod\Ratify\EveryClass;
use Zerotoprod\Ratify\Exempt;
use Zerotoprod\Ratify\Expectations\BeFinal;
use Zerotoprod\Ratify\Expectations\Extend;
use Zerotoprod\Ratify\Expectations\HaveAttributes;
use Zerotoprod\Ratify\Expectations\HaveSuffix;
use Zerotoprod\Ratify\Expectations\Implement;
use Zerotoprod\Ratify\Expectations\NotExtend;
use Zerotoprod\Ratify\Expectations\NotHaveAttributes;
use Zerotoprod\Ratify\Expectations\NotHaveSuffix;
use Zerotoprod\Ratify\Expectations\NotImplement;
use Zerotoprod\Ratify\Omit;
use Zerotoprod\Ratify\Preset;
use Zerotoprod\Ratify\Replace;
use Zerotoprod\Ratify\Selectors\In;
use Zerotoprod\Ratify\Selectors\Not;

/**
 * @param  list<Contribution|Preset|Replace|Omit|CodeLivesIn|Exempt>  $define
 * @return list<EveryClass> the rules that hold the classes outside a folder
 */
function onlyHereRulesOf(array $define): array
{
    return array_values(array_filter(anything($define)->all(EveryClass::class), fn (EveryClass $EveryClass): bool => str_ends_with($EveryClass->name, '.onlyHere')));
}

it('holds the classes outside the folder to the opposite of an onlyHere expectation', function () {
    $rules = onlyHereRulesOf([new ClassesIn('Acme\Console\Commands', must: [new HaveSuffix('Command'), new Extend('Acme\Command')], onlyHere: Extend::class)]);

    expect($rules)->toHaveCount(1)
        ->and($rules[0]->name)->toBe('Acme\Console\Commands.onlyHere')
        ->and($rules[0]->Select)->toBeInstanceOf(Not::class)
        ->and($rules[0]->Select->jsonSerialize())->toBe((new Not(new In('Acme\Console\Commands')))->jsonSerialize())
        ->and($rules[0]->must)->toEqual([new NotExtend('Acme\Command')])
        ->and($rules[0]->mayAutoFix)->toBeFalse()
        ->and($rules[0]->because)->toBe('Only Acme\Console\Commands may extend Acme\Command.');
});

it('writes no rule when nothing is onlyHere, and keeps the definition as it was', function () {
    $define = [new ClassesIn('Acme\Console\Commands', must: [new HaveSuffix('Command'), new Extend('Acme\Command')])];

    expect(onlyHereRulesOf($define))->toBe([])
        ->and(anything($define)->all(ClassesIn::class)[0]->jsonSerialize())->not->toHaveKey('onlyHere');
});

it('shows onlyHere in the JSON only when it is used', function () {
    $json = anything([new ClassesIn('Acme\Console\Commands', must: [new Extend('Acme\Command')], onlyHere: Extend::class)])
        ->all(ClassesIn::class)[0]->jsonSerialize();

    expect($json['onlyHere'] ?? null)->toBe(['extend']);
});

it('holds the classes outside all of several folders, once, and not only those outside one of them', function () {
    $rules = onlyHereRulesOf([new ClassesIn(['Acme\Console\Commands', 'Acme\Jobs'], must: new Extend('Acme\Command'), onlyHere: Extend::class)]);

    expect($rules)->toHaveCount(1)
        ->and($rules[0]->Select->jsonSerialize())->toBe((new Not(new In('Acme\Console\Commands', 'Acme\Jobs')))->jsonSerialize());
});

it('holds the opposite of each onlyHere expectation in one rule', function () {
    $rules = onlyHereRulesOf([new ClassesIn('Acme\Console\Commands', must: [new Extend('Acme\Command'), new HaveSuffix('Command')], onlyHere: [Extend::class, HaveSuffix::class])]);

    expect($rules)->toHaveCount(1)
        ->and(array_map(fn (object $Expectation): string => $Expectation::class, $rules[0]->must))->toBe([NotExtend::class, NotHaveSuffix::class]);
});

it('keeps the opposite of an onlyHere expectation in the folder of a preset', function () {
    $Preset = new class implements Preset
    {
        public function define(): array
        {
            return [new ClassesIn('Acme\Console\Commands', must: new Extend('Acme\Command'), onlyHere: Extend::class)];
        }
    };

    expect(onlyHereRulesOf([$Preset]))->toHaveCount(1);
});

it('refuses an onlyHere that its must does not ask', function () {
    expect(mistakesOf(fn () => anything([new ClassesIn('Acme\Console\Commands', must: new HaveSuffix('Command'), onlyHere: Extend::class)])))
        ->toBe(['The `onlyHere` of Acme\Console\Commands names '.Extend::class.', which `must` does not ask.']);
});

it('refuses an onlyHere that has no opposite', function () {
    // @phpstan-ignore argument.type (a data set has classes that are not reversible)
    expect(mistakesOf(fn () => anything([new ClassesIn('Acme\Console\Commands', must: new BeFinal, onlyHere: BeFinal::class)])))
        ->toBe(['The `onlyHere` of Acme\Console\Commands names '.BeFinal::class.', which has no opposite.']);
});

it('refuses an onlyHere for a folder with a <Name>, which is one of many', function () {
    expect(mistakesOf(fn () => anything([new ClassesIn('Acme\Integrations\<System>', must: new Extend('Acme\Base'), onlyHere: Extend::class)])))
        ->toBe(['The `onlyHere` of Acme\Integrations\<System> is for a folder with <Name>, which is one of many. Name one folder.']);
});

it('holds the classes outside the folder to the opposite of an onlyHere implementation or attribute', function () {
    expect(onlyHereRulesOf([new ClassesIn('Acme\Jobs', must: new Implement('Acme\Job'), onlyHere: Implement::class)])[0]->must)
        ->toEqual([new NotImplement('Acme\Job')]);

    expect(onlyHereRulesOf([new ClassesIn('Acme\Http\Controllers', must: new HaveAttributes('Acme\Route', 'Acme\Auth'), onlyHere: HaveAttributes::class)])[0]->must)
        ->toEqual([new NotHaveAttributes('Acme\Route', 'Acme\Auth')]);
});
