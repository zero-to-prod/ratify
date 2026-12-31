<?php

use Acme\Actions\SendAction;
use Acme\Integrations\Google\GoogleClient;
use Acme\Integrations\Google\Read\ListCall;
use Acme\Integrations\Mail\Read\FetchCall;
use Acme\Rules\OpenRule;
use Zerotoprod\Ratify\ClassesIn;
use Zerotoprod\Ratify\Except;
use Zerotoprod\Ratify\Expectation;
use Zerotoprod\Ratify\Expectations\BeFinal;
use Zerotoprod\Ratify\Expectations\BeOfKind;
use Zerotoprod\Ratify\Expectations\BeReadonly;
use Zerotoprod\Ratify\Expectations\Extend;
use Zerotoprod\Ratify\Expectations\ExtendNothing;
use Zerotoprod\Ratify\Expectations\HaveSuffix;
use Zerotoprod\Ratify\Expectations\UseOnly;
use Zerotoprod\Ratify\Kind;
use Zerotoprod\Ratify\Subject;

/** Each declaration of a small project, in a folder of its own. */
function precedenceProject(): string
{
    static $root = null;

    if ($root !== null) {
        return $root;
    }

    $files = [];

    foreach ([
        'Actions/SendAction' => 'class', 'Actions/Deep/CanOpen' => 'class', 'Actions/State' => 'enum', 'Actions/helpers' => '',
        'Integrations/Google/GoogleClient' => 'class', 'Integrations/Google/Read/ListCall' => 'class', 'Integrations/Google/Read/Old/OldCall' => 'class',
        'Integrations/Mail/MailClient' => 'interface', 'Integrations/Mail/Read/FetchCall' => 'class',
        'Rules/OpenRule' => 'class', 'Rules/MinimumRule' => 'class', 'Rules/Deep/DeepRule' => 'trait',
    ] as $path => $kind) {
        $files["src/$path.php"] = "<?php\n\nnamespace Acme\\".str_replace('/', '\\', dirname($path)).";\n\n".($kind === '' ? 'function help() {}' : "$kind ".basename($path).' {}')."\n";
    }

    return $root = folderWith($files);
}

/**
 * @template T
 *
 * @param  non-empty-list<T>  $of
 * @return T
 */
function pickOf(array $of): mixed
{
    return $of[mt_rand(0, count($of) - 1)];
}

/** @return array<string, array<string, mixed>> the options of each folder, as version 1 had them */
function randomOptions(int $seed): array
{
    mt_srand($seed);
    $folders = [
        'Acme', 'Acme\Actions', 'Acme\Actions\Deep', 'Acme\Rules', 'Acme\Integrations', 'Acme\Integrations\<System>', 'Acme\Integrations\Google',
        'Acme\Integrations\<System>\Read', 'Acme\<Kind>\Google\Read', 'Acme\Integrations\Google\Read', 'Acme\Integrations\Google\Read\Old',
    ];
    $names = ['Acme\Actions\Deep', OpenRule::class, 'Acme\Integrations\Google', ListCall::class, 'Acme\Integrations\Mail\Read'];
    $values = ['final' => [true, false], 'suffix' => ['Call', 'Rule'], 'extends' => ['P', false, null], 'mayUse' => [[], ['dd']], 'kind' => ['class', 'enum'], 'fix' => [true, false]];
    $shapes = [];

    for ($folder = mt_rand(2, 5); $folder > 0; $folder--) {
        $shape = [];

        for ($option = mt_rand(1, 3); $option > 0; $option--) {
            $name = pickOf(array_keys($values));
            $shape[$name] = pickOf($values[$name]);
        }

        if (mt_rand(0, 2) === 0) {
            $shape['except'] = mt_rand(0, 1) === 0 ? [pickOf($names)] : [pickOf(array_keys($shape)) => pickOf($names)];
        }

        $shapes[pickOf($folders)] = $shape;
    }

    return $shapes;
}

/** @param  array<string, mixed>  $options */
function shapeFrom(string $folder, array $options): ?ClassesIn
{
    $classes = ['final' => BeFinal::class, 'suffix' => HaveSuffix::class, 'extends' => Extend::class, 'mayUse' => UseOnly::class, 'kind' => BeOfKind::class];
    $expect = [];
    $needNot = [];
    $except = [];

    foreach (array_intersect_key($options, $classes) as $option => $value) {
        $Expectation = match (true) {
            $option === 'final' && $value === true => new BeFinal,
            $option === 'suffix' && is_string($value) => new HaveSuffix($value),
            $option === 'extends' && is_string($value) => new Extend($value),
            $option === 'extends' && $value === false => new ExtendNothing,
            // A folder could use itself, and has to say so now.
            $option === 'mayUse' => new UseOnly($value === [] ? [$folder] : [$folder, 'dd']),
            $option === 'kind' && is_string($value) => new BeOfKind(Kind::from($value)),
            default => null,
        };
        $Expectation === null ? $needNot[$classes[$option]] = 'So.' : $expect[] = $Expectation;
    }

    foreach (is_array($options['except'] ?? null) ? $options['except'] : [] as $of => $name) {
        if (is_string($name) && (is_int($of) || isset($classes[$of]))) {
            $except[] = new Except($name, from: is_int($of) ? [] : $classes[$of], because: 'So.');
        }
    }

    return $expect === [] && $needNot === [] ? null : new ClassesIn($folder, must: $expect, needNot: $needNot, except: $except);
}

/** What is asked, in the names that it was recorded with. */
function asVersionOne(Expectation $Expectation): string
{
    $names = ['beFinal' => 'final', 'haveSuffix' => 'suffix', 'extend' => 'extends', 'beOfKind' => 'kind', 'useOnly' => 'mayUse'];
    $name = $Expectation::name();

    return (string) json_encode($Expectation instanceof ExtendNothing
        ? ['extendsNothing' => true]
        : [$names[$name] ?? $name => ((array) $Expectation->jsonSerialize())[$name]]);
}

it('asks what version 1 asked, of any definition that it took', function () {
    /** @var list<string|null> $recorded null: it was refused */
    $recorded = json_decode((string) file_get_contents(__DIR__.'/Fixtures/precedence.json'), true);

    foreach ($recorded as $seed => $expected) {
        if ($expected === null) {
            continue;
        }

        $options = randomOptions($seed);
        $Ratify = anything(array_values(array_filter(array_map(shapeFrom(...), array_keys($options), $options))), precedenceProject());
        $asked = [];

        foreach (asked($Ratify)->requirements as $Requirement) {
            // Of what is not a class it asks more than it did.
            if ($Requirement->Subject->kind === Kind::Class_ || $Requirement->Expectation instanceof UseOnly || $Requirement->Expectation instanceof BeOfKind) {
                $asked[] = "{$Requirement->Subject->class} ".asVersionOne($Requirement->Expectation);
            }
        }

        sort($asked, SORT_STRING);

        // The options are compared too, so that a failure says which they were.
        expect([$seed, $options, md5((string) json_encode($asked))])->toBe([$seed, $options, $expected]);
    }

    expect($recorded)->toHaveCount(600);
});

it('takes each expectation from the nearest folder, by slot', function () {
    $Ratify = anything([
        new ClassesIn('Acme', must: [new BeFinal, new ExtendNothing, new HaveSuffix('Thing')], because: 'All are.'),
        new ClassesIn('Acme\Rules', must: [new Extend('Base'), new HaveSuffix('Rule')], mayAutoFix: false),
        new ClassesIn('Acme\Integrations', needNot: [BeFinal::class, Extend::class], because: 'Not here.'),
    ]);

    expect(askedOf($Ratify, OpenRule::class))->toBe(['Acme.beFinal' => ['beFinal' => true], 'Acme\Rules.extend' => ['extend' => 'Base'], 'Acme\Rules.haveSuffix' => ['haveSuffix' => 'Rule']])
        ->and(askedOf($Ratify, ListCall::class))->toBe(['Acme.haveSuffix' => ['haveSuffix' => 'Thing']]);

    $requirements = array_column(array_map(fn ($Requirement): array => [$Requirement->rule, [$Requirement->because, $Requirement->mayAutoFix]], asked($Ratify)->requirements), 1, 0);

    expect($requirements['Acme.beFinal'])->toBe(['All are.', true])->and($requirements['Acme\Rules.haveSuffix'])->toBe([null, false]);
});

it('holds each of several folders to the same rule', function () {
    $ClassesIn = new ClassesIn(['Acme\Rules', 'Acme\Actions'], must: new BeFinal);
    $Ratify = anything([$ClassesIn]);

    expect(askedOf($Ratify, SendAction::class))->toBe(['Acme\Actions.beFinal' => ['beFinal' => true]])
        ->and(askedOf($Ratify, OpenRule::class))->toBe(['Acme\Rules.beFinal' => ['beFinal' => true]])
        ->and(array_map(fn (ClassesIn $one): array => $one->folders, $Ratify->all(ClassesIn::class)))->toBe([['Acme\Actions'], ['Acme\Rules']])
        ->and($ClassesIn->folder)->toBe('Acme\Rules')
        ->and($ClassesIn->key())->toBe('Acme\Actions|Acme\Rules');
});

it('asks literal folders at multiple depths, nearest first, and keeps wildcard ones', function () {
    $Ratify = anything([
        new ClassesIn('Acme', must: new BeFinal),
        new ClassesIn('Acme\Integrations\Google', must: new BeReadonly),
        new ClassesIn('Acme\Integrations\<System>\Read', must: new HaveSuffix('Call')),
    ]);

    expect(askedOf($Ratify, ListCall::class))->toBe([
        'Acme.beFinal' => ['beFinal' => true],
        'Acme\Integrations\<System>\Read.haveSuffix' => ['haveSuffix' => 'Call'],
        'Acme\Integrations\Google.beReadonly' => ['beReadonly' => true],
    ]);
});

it('gives an exception back to the folder above', function () {
    $Ratify = anything([
        new ClassesIn('Acme', must: [new BeFinal, new HaveSuffix('Thing')]),
        new ClassesIn('Acme\Rules', must: [new HaveSuffix('Rule'), new BeReadonly], except: [new Except(OpenRule::class, from: HaveSuffix::class, because: 'It is open.')]),
        new ClassesIn('Acme\Integrations\<System>', must: new HaveSuffix('Client'), except: new Except('Acme\Integrations\<System>\Read', because: 'They are calls.')),
    ]);

    expect(askedOf($Ratify, OpenRule::class))->toBe(['Acme.beFinal' => ['beFinal' => true], 'Acme.haveSuffix' => ['haveSuffix' => 'Thing'], 'Acme\Rules.beReadonly' => ['beReadonly' => true]])
        ->and(askedOf($Ratify, ListCall::class))->toHaveKey('Acme.haveSuffix')
        ->and(askedOf($Ratify, GoogleClient::class))->toHaveKey('Acme\Integrations\<System>.haveSuffix');
});

it('does not choose between two that are as near and differ', function () {
    $shapes = [new ClassesIn('Acme\Integrations\<System>\Read', must: new HaveSuffix('Call')), new ClassesIn('Acme\<Kind>\Google\Read', must: new HaveSuffix('Query'))];
    $Ratify = anything($shapes);
    $message = 'Acme\<Kind>\Google\Read and Acme\Integrations\<System>\Read are as near, and differ on haveSuffix. Give Acme\Integrations\Google\Read a ClassesIn of its own.';
    $undecided = asked($Ratify)->undecided;

    expect($undecided)->toHaveCount(1)
        ->and([$undecided[0]->Subject->class, $undecided[0]->rule, $undecided[0]->message])->toBe([ListCall::class, 'Acme\<Kind>\Google\Read.haveSuffix', $message])
        ->and(askedOf($Ratify, ListCall::class))->toBeEmpty()
        // Every other class has its answer.
        ->and(askedOf($Ratify, FetchCall::class))->toBe(['Acme\Integrations\<System>\Read.haveSuffix' => ['haveSuffix' => 'Call']])
        ->and(problemsOf($Ratify))->toBe(['undecided: Whether Acme\<Kind>\Google\Read.haveSuffix is asked of Acme\Integrations\Google\Read\ListCall cannot be said. '.$message])
        ->and(asked(anything(array_reverse($shapes)))->undecided)->toEqual($undecided)
        ->and(askedOf(anything([...$shapes, new ClassesIn('Acme\Integrations\Google\Read', must: new HaveSuffix('Call'))]), ListCall::class))->toBe(['Acme\Integrations\Google\Read.haveSuffix' => ['haveSuffix' => 'Call']]);
});

it('takes two that are as near and agree', function () {
    $Ratify = anything([
        new ClassesIn('Acme\Integrations\<System>\Read', must: new HaveSuffix('Call'), because: 'So.'),
        new ClassesIn('Acme\<Kind>\Google\Read', must: new HaveSuffix('Call'), mayAutoFix: false),
    ]);
    $requirements = array_values(array_filter(asked($Ratify)->requirements, fn ($Requirement): bool => $Requirement->Subject->class === ListCall::class));

    expect($requirements)->toHaveCount(1)->and([$requirements[0]->because, $requirements[0]->mayAutoFix])->toBe(['So.', false]);
});

it('asks an expectation only of the kinds that it is for', function () {
    $Ratify = anything([new ClassesIn('Acme', must: [new BeFinal, new HaveSuffix('X')])], precedenceProject());

    expect(askedOf($Ratify, 'Acme\Actions\State'))->toBe(['Acme.haveSuffix' => ['haveSuffix' => 'X']])
        ->and(array_filter(asked($Ratify)->requirements, fn ($Requirement): bool => $Requirement->Subject->class === null))->toBeEmpty()
        ->and(new Subject('a.php', '\Acme\One')->class)->toBe('Acme\One');
});
