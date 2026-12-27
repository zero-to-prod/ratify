<?php

use Acme\Integrations\Google\GoogleClient;
use Acme\Integrations\Google\Read\ListCall;
use Acme\Integrations\Mail\Read\FetchCall;
use Acme\Rules\OpenRule;
use Zerotoprod\Ratify\Except;
use Zerotoprod\Ratify\Expectation;
use Zerotoprod\Ratify\Expectations\HasSuffix;
use Zerotoprod\Ratify\Expectations\IsFinal;
use Zerotoprod\Ratify\Expectations\IsKind;
use Zerotoprod\Ratify\Expectations\IsReadonly;
use Zerotoprod\Ratify\Expectations\MayUse;
use Zerotoprod\Ratify\Expectations\MustExtend;
use Zerotoprod\Ratify\Kind;
use Zerotoprod\Ratify\Shape;
use Zerotoprod\Ratify\Subject;
use Zerotoprod\Ratify\Without;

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
function shapeFrom(string $folder, array $options): ?Shape
{
    $classes = ['final' => IsFinal::class, 'suffix' => HasSuffix::class, 'extends' => MustExtend::class, 'mayUse' => MayUse::class, 'kind' => IsKind::class];
    $expect = [];
    $without = [];
    $except = [];

    foreach (array_intersect_key($options, $classes) as $option => $value) {
        $Expectation = match (true) {
            $option === 'final' && $value === true => new IsFinal,
            $option === 'suffix' && is_string($value) => new HasSuffix($value),
            $option === 'extends' && is_string($value) => new MustExtend($value),
            $option === 'extends' && $value === false => new MustExtend(null),
            // A folder could use itself, and has to say so now.
            $option === 'mayUse' => new MayUse($value === [] ? [$folder] : [$folder, 'dd']),
            $option === 'kind' && is_string($value) => new IsKind(Kind::from($value)),
            default => null,
        };
        $Expectation === null ? $without[] = new Without($classes[$option], 'So.') : $expect[] = $Expectation;
    }

    foreach (is_array($options['except'] ?? null) ? $options['except'] : [] as $of => $name) {
        if (is_string($name) && (is_int($of) || isset($classes[$of]))) {
            $except[] = new Except($name, 'So.', is_int($of) ? [] : $classes[$of]);
        }
    }

    return $expect === [] && $without === [] ? null : new Shape($folder, $expect, without: $without, except: $except);
}

/** What is asked, in the names that it was recorded with. */
function asVersionOne(Expectation $Expectation): string
{
    $names = ['isFinal' => 'final', 'hasSuffix' => 'suffix', 'mustExtend' => 'extends', 'isKind' => 'kind'];
    $name = $Expectation::name();

    return (string) json_encode($Expectation instanceof MustExtend && $Expectation->value === null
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

        foreach (asked($Ratify)->bounds as $Bound) {
            // Of what is not a class it asks more than it did.
            if ($Bound->Subject->kind === Kind::Class_ || $Bound->Expectation instanceof MayUse || $Bound->Expectation instanceof IsKind) {
                $asked[] = "{$Bound->Subject->class} ".asVersionOne($Bound->Expectation);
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
        new Shape('Acme', [new IsFinal, new MustExtend(null), new HasSuffix('Thing')], because: 'All are.'),
        new Shape('Acme\Rules', [new MustExtend('Base'), new HasSuffix('Rule')], fix: false),
        new Shape('Acme\Integrations', without: new Without([IsFinal::class, MustExtend::class], 'Not here.')),
    ]);

    expect(askedOf($Ratify, OpenRule::class))->toBe(['Acme.isFinal' => ['isFinal' => true], 'Acme\Rules.hasSuffix' => ['hasSuffix' => 'Rule'], 'Acme\Rules.mustExtend' => ['mustExtend' => 'Base']])
        ->and(askedOf($Ratify, ListCall::class))->toBe(['Acme.hasSuffix' => ['hasSuffix' => 'Thing']]);

    $bounds = array_column(array_map(fn ($Bound): array => [$Bound->rule, [$Bound->because, $Bound->fix]], asked($Ratify)->bounds), 1, 0);

    expect($bounds['Acme.isFinal'])->toBe(['All are.', true])->and($bounds['Acme\Rules.hasSuffix'])->toBe([null, false]);
});

it('gives an exception back to the folder above', function () {
    $Ratify = anything([
        new Shape('Acme', [new IsFinal, new HasSuffix('Thing')]),
        new Shape('Acme\Rules', [new HasSuffix('Rule'), new IsReadonly], except: [new Except(OpenRule::class, 'It is open.', of: HasSuffix::class)]),
        new Shape('Acme\Integrations\<System>', new HasSuffix('Client'), except: new Except('Acme\Integrations\<System>\Read', 'They are calls.')),
    ]);

    expect(askedOf($Ratify, OpenRule::class))->toBe(['Acme.hasSuffix' => ['hasSuffix' => 'Thing'], 'Acme.isFinal' => ['isFinal' => true], 'Acme\Rules.isReadonly' => ['isReadonly' => true]])
        ->and(askedOf($Ratify, ListCall::class))->toHaveKey('Acme.hasSuffix')
        ->and(askedOf($Ratify, GoogleClient::class))->toHaveKey('Acme\Integrations\<System>.hasSuffix');
});

it('does not choose between two that are as near and differ', function () {
    $shapes = [new Shape('Acme\Integrations\<System>\Read', new HasSuffix('Call')), new Shape('Acme\<Kind>\Google\Read', new HasSuffix('Query'))];
    $Ratify = anything($shapes);
    $message = 'Acme\<Kind>\Google\Read and Acme\Integrations\<System>\Read are as near, and differ on hasSuffix. Give Acme\Integrations\Google\Read a shape of its own.';
    $undecided = asked($Ratify)->undecided;

    expect($undecided)->toHaveCount(1)
        ->and([$undecided[0]->Subject->class, $undecided[0]->rule, $undecided[0]->message])->toBe([ListCall::class, 'Acme\<Kind>\Google\Read.hasSuffix', $message])
        ->and(askedOf($Ratify, ListCall::class))->toBeEmpty()
        // Every other class has its answer.
        ->and(askedOf($Ratify, FetchCall::class))->toBe(['Acme\Integrations\<System>\Read.hasSuffix' => ['hasSuffix' => 'Call']])
        ->and(problemsOf($Ratify))->toBe(['undecided: Whether Acme\<Kind>\Google\Read.hasSuffix is asked of Acme\Integrations\Google\Read\ListCall cannot be said. '.$message])
        ->and(asked(anything(array_reverse($shapes)))->undecided)->toEqual($undecided)
        ->and(askedOf(anything([...$shapes, new Shape('Acme\Integrations\Google\Read', new HasSuffix('Call'))]), ListCall::class))->toBe(['Acme\Integrations\Google\Read.hasSuffix' => ['hasSuffix' => 'Call']]);
});

it('takes two that are as near and agree', function () {
    $Ratify = anything([
        new Shape('Acme\Integrations\<System>\Read', new HasSuffix('Call'), because: 'So.'),
        new Shape('Acme\<Kind>\Google\Read', new HasSuffix('Call'), fix: false),
    ]);
    $bounds = array_values(array_filter(asked($Ratify)->bounds, fn ($Bound): bool => $Bound->Subject->class === ListCall::class));

    expect($bounds)->toHaveCount(1)->and([$bounds[0]->because, $bounds[0]->fix])->toBe(['So.', false]);
});

it('asks an expectation only of the kinds that it is for', function () {
    $Ratify = anything([new Shape('Acme', [new IsFinal, new HasSuffix('X')])], precedenceProject());

    expect(askedOf($Ratify, 'Acme\Actions\State'))->toBe(['Acme.hasSuffix' => ['hasSuffix' => 'X']])
        ->and(array_filter(asked($Ratify)->bounds, fn ($Bound): bool => $Bound->Subject->class === null))->toBeEmpty()
        ->and(new Subject('a.php', '\Acme\One')->class)->toBe('Acme\One');
});
