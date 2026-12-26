<?php

use Acme\Integrations\Google\GoogleClient;
use Acme\Integrations\Google\Read\ListCall;
use Acme\Rules\OpenRule;
use Zerotoprod\Ratify\ComposerLocator;
use Zerotoprod\Ratify\Expectations\HasNoConstructor;
use Zerotoprod\Ratify\Kind;
use Zerotoprod\Ratify\Resolution;
use Zerotoprod\Ratify\Rule;
use Zerotoprod\Ratify\ScannedSubjects;
use Zerotoprod\Ratify\Shapes;
use Zerotoprod\Ratify\Subject;

/** Each declaration of a small project, in a folder of its own. */
function parityProject(): string
{
    static $root = null;

    if ($root !== null) {
        return $root;
    }

    $root = sys_get_temp_dir().'/Parity'.bin2hex(random_bytes(6));
    $files = [
        'Actions/SendAction' => 'class', 'Actions/Deep/CanOpen' => 'class', 'Actions/State' => 'enum', 'Actions/helpers' => '',
        'Integrations/Google/GoogleClient' => 'class', 'Integrations/Google/Read/ListCall' => 'class', 'Integrations/Google/Read/Old/OldCall' => 'class',
        'Integrations/Mail/MailClient' => 'interface', 'Integrations/Mail/Read/FetchCall' => 'class',
        'Rules/OpenRule' => 'class', 'Rules/MinimumRule' => 'class', 'Rules/Deep/DeepRule' => 'trait',
    ];

    foreach ($files as $path => $kind) {
        $namespace = 'Acme\\'.str_replace('/', '\\', dirname($path));
        $contents = "<?php\n\nnamespace $namespace;\n\n".($kind === '' ? 'function help() {}' : "$kind ".basename($path).' {}')."\n";
        is_dir(dirname("$root/src/$path")) || mkdir(dirname("$root/src/$path"), recursive: true);
        file_put_contents("$root/src/$path.php", $contents);
    }

    return $root;
}

/** @return list<Subject> */
function subjectsUnder(string $root, string $path): array
{
    static $subjects = [];

    return $subjects[$root] ??= new ScannedSubjects($root, [$path], new ComposerLocator(dirname(__DIR__).'/vendor'))->all();
}

/**
 * What a value of an option asks, said here again and apart from the rules.
 *
 * @return array<string, array<string, mixed>> by what ends the name of the rule
 */
function askedBy(string $option, mixed $value, string $self): array
{
    $of = fn (string $class, array $properties = []): array => ['expectation' => "Zerotoprod\\Ratify\\Expectations\\$class", ...$properties];

    if ($option === 'parameters') {
        assert(is_array($value));

        return [
            ...($value['inject'] ?? []) === [] ? [] : ['parameters.inject' => $of('ParametersInjected', ['inject' => $value['inject']])],
            ...($value['order'] ?? []) === [] ? [] : ['parameters.order' => $of('ParametersOrdered', ['attributes' => $value['order']])],
        ];
    }

    $asked = match ($option) {
        'kind' => $of('IsKind', ['kind' => $value]),
        'final' => $value === true ? $of('IsFinal') : null,
        'readonly' => $value === true ? $of('IsReadonly') : null,
        'invokable' => $value === true ? $of('IsInvokable') : null,
        'constructor' => $value === false ? $of('HasNoConstructor') : null,
        'extends' => is_string($value) ? $of('Extending', ['class' => $value]) : ($value === false ? $of('ExtendsNothing') : null),
        'implements' => $of('Implementing', ['class' => $value]),
        'traits' => $value === [] ? null : $of('UsesTraits', ['classes' => $value]),
        'attributes' => $value === [] ? null : $of('HasAttributes', ['classes' => $value]),
        'withoutAttributes' => $value === [] ? null : $of('LacksAttributes', ['classes' => $value]),
        'suffix' => $of('HasSuffix', ['suffix' => $value]),
        'withoutSuffix' => $of('LacksSuffix', ['suffix' => $value]),
        'methods' => $value === [] ? null : $of('HasMethods', ['methods' => $value]),
        'publicMethods' => $of('NoPublicMethodsBesides', ['methods' => $value]),
        'returns' => $of('Returns', ['type' => $value]),
        'mayUse' => $of('MayUse', ['names' => [$self, ...(array) $value]]),
        'mayNotUse' => $value === [] ? null : $of('MayNotUse', ['names' => $value]),
        'usedOnlyBy' => $of('UsedOnlyBy', ['names' => $value]),
        default => throw new InvalidArgumentException($option),
    };

    return $asked === null ? [] : [$option => $asked];
}

/**
 * @param  array<string, array<string, list<string>>>  $asked
 * @return array<string, array<string, list<string>>>
 */
function ordered(array $asked): array
{
    ksort($asked);

    return array_map(function (array $options): array {
        ksort($options);

        return array_map(function (array $values): array {
            $values = array_values(array_unique($values));
            sort($values);

            return $values;
        }, $options);
    }, $asked);
}

/**
 * What Shapes holds each class to that its file is named for, and what its rules ask of it.
 *
 * @return array{array<string, array<string, list<string>>>, array<string, array<string, list<string>>>}
 */
function parity(Shapes $Shapes): array
{
    $subjects = array_values(array_filter(subjectsUnder($Shapes->root, $Shapes->path), fn (Subject $Subject): bool => $Subject->class !== null
        && $Subject->class === $Shapes->namespaceOf("$Shapes->root/$Subject->path")));
    $kinds = array_column(array_map(fn (Subject $Subject): array => [$Subject->class, $Subject->kind], $subjects), 1, 0);
    $expected = [];
    $got = [];
    // Each value with whether it is to be fixed, which the folder that holds the class says.
    $add = function (string $class, array $asked, bool $fix, string $prefix = '') use (&$expected, $kinds): void {
        foreach ($asked as $suffix => $expectation) {
            $option = explode('.', $suffix)[0];

            if (in_array($option, ['kind', 'mayUse', 'mayNotUse', 'usedOnlyBy'], true) || $kinds[$class] === Kind::Class_) {
                $expected[$class][$prefix.$suffix][] = json_encode([$expectation, $fix], JSON_THROW_ON_ERROR);
            }
        }
    };

    foreach ($Shapes->all as $namespace => $shape) {
        foreach (array_diff(array_keys($shape), [...Shapes::modifiers, 'classes', 'onlyHere']) as $option) {
            foreach (array_intersect($Shapes->held($namespace, $option), array_keys($kinds)) as $class) {
                $add($class, askedBy($option, $shape[$option] ?? null, $namespace), $shape['fix'] ?? true);
            }
        }

        foreach (array_keys($shape['classes'] ?? []) as $name) {
            if (isset($kinds["$namespace\\$name"])) {
                foreach ($Shapes->shapeOf($namespace, $name) as $option => $value) {
                    $add("$namespace\\$name", askedBy($option, $value, "$namespace\\$name"), $shape['fix'] ?? true, 'classes.');
                }
            }
        }

        foreach ($shape['onlyHere'] ?? [] as $option) {
            $valueOf = fn (array $of): ?string => is_string($value = $of[$option] ?? null) ? ($value === 'string enum' ? 'enum' : $value) : null;
            $value = $valueOf($shape);

            if ($value === null) {
                continue;
            }

            $homes = array_keys(array_filter($Shapes->all, fn (array $other): bool => $valueOf($other) === $value));
            $expectation = ['expectation' => 'Zerotoprod\Ratify\Expectations\MayNot'.['kind' => 'BeKind', 'suffix' => 'HaveSuffix', 'extends' => 'Extend', 'implements' => 'Implement'][$option], 'value' => $value];

            foreach (array_keys($kinds) as $class) {
                if (! array_any($homes, fn (string $home): bool => str_starts_with($class, "$home\\"))) {
                    $expected[$class]["onlyHere.$option"][] = json_encode([$expectation, $shape['fix'] ?? true], JSON_THROW_ON_ERROR);
                }
            }
        }
    }

    foreach (new Resolution($Shapes->rules(), $subjects)->bound() as $Bound) {
        // A folder has no `.`, so the name splits at its first one.
        // A class may be written with a `<Name>`, and each answer is by class already.
        // Where folders that are as deep differ on `fix`, a rule has two parts.
        $asked = (string) preg_replace(['/^classes\.[^.]+\./', '/\.(un)?fixed$/'], ['classes.', ''], explode('.', $Bound->Rule->name, 2)[1]);
        $got[(string) $Bound->Subject->class][$asked][] = json_encode([$Bound->Expectation, $Bound->Rule->fix], JSON_THROW_ON_ERROR);
    }

    return [ordered($expected), ordered($got)];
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

/** @param  array<array-key, mixed>  $shapes */
function parityShapes(array $shapes): Shapes
{
    return new Shapes(parityProject(), 'Acme', 'src', $shapes);
}

it('asks of each class what Shapes does', function (array $shapes) {
    [$expected, $got] = parity(parityShapes($shapes));

    expect($got)->toBe($expected)->not->toBeEmpty();
})->with([
    'a deeper override' => [['Acme\Actions' => ['suffix' => 'Action'], 'Acme\Actions\Deep' => ['suffix' => 'Open']]],
    'a deeper false' => [['Acme' => ['final' => true, 'extends' => false, 'traits' => ['A']], 'Acme\Rules' => ['final' => false, 'extends' => null, 'traits' => []]]],
    'except, everywhere and by option' => [['Acme\Rules' => ['final' => true, 'readonly' => true, 'except' => ['Acme\Rules\Deep', 'final' => OpenRule::class]]]],
    'a deeper one with exceptions' => [['Acme' => ['suffix' => 'Thing'], 'Acme\Rules' => ['suffix' => 'Rule', 'except' => ['suffix' => [OpenRule::class]]]]],
    'a name in mayUse' => [['Acme\Integrations\<System>' => ['mayUse' => ['Acme\Integrations\<System>\<System>Client']], 'Acme\Integrations\<System>\Read' => ['mayUse' => []]]],
    'a class with a name' => [['Acme\Integrations\<System>' => ['classes' => ['<System>Client' => ['final' => true]]]]],
    'classes' => [['Acme\Rules' => ['classes' => ['OpenRule' => ['readonly' => true, 'mayNotUse' => ['dd']]]]]],
    'onlyHere' => [['Acme\Rules' => ['suffix' => 'Rule', 'onlyHere' => ['suffix']], 'Acme\Actions' => ['kind' => 'string enum', 'onlyHere' => ['kind']], 'Acme\Integrations' => ['suffix' => 'Rule', 'extends' => false, 'onlyHere' => ['extends']], 'Acme\Sources' => ['implements' => 'I', 'onlyHere' => ['implements']]]],
    'a folder written out that says not to fix, over a name' => [['Acme\Integrations\<System>' => ['final' => true, 'classes' => ['GoogleClient' => ['readonly' => true]]], 'Acme\Integrations\Google' => ['fix' => false]]],
    'a name that says not to fix, under a folder written out' => [['Acme\Integrations\<System>' => ['fix' => false], 'Acme\Integrations\Google' => ['final' => true]]],
    'a folder written out that says to fix, over a name' => [['Acme\Integrations\<System>' => ['final' => true, 'fix' => false], 'Acme\Integrations\Google' => ['fix' => true]]],
    'the same below, where a name says not to fix' => [['Acme' => ['final' => true], 'Acme\Integrations\<System>' => ['fix' => false], 'Acme\Integrations\Google' => ['final' => true]]],
    'fix false' => [['Acme' => ['final' => true], 'Acme\Rules' => ['final' => true, 'fix' => false]]],
    'a folder that replaces a name, with other exceptions' => [[
        'Acme\Integrations\<System>' => ['final' => true, 'classes' => ['GoogleClient' => ['readonly' => true]], 'except' => ['final' => 'Acme\Integrations\<System>\Read']],
        'Acme\Integrations\Google' => ['final' => true, 'classes' => ['GoogleClient' => ['invokable' => true]], 'except' => ['final' => GoogleClient::class]],
    ]],
    'a deeper name in exceptions' => [['Acme' => ['final' => true], 'Acme\Integrations\<System>\Read' => ['final' => false, 'except' => ['Acme\Integrations\<System>\Read\Old']]]],
    'the most specific pattern' => [['Acme\Integrations\Google' => ['final' => false], 'Acme\Integrations\<System>' => ['final' => true, 'readonly' => true]]],
    'two that agree' => [['Acme\Integrations\<System>\Read' => ['final' => true], 'Acme\<Kind>\Google\Read' => ['final' => true, 'readonly' => true]]],
    'a tie that is settled' => [['Acme\Integrations\<System>\Read' => ['final' => true], 'Acme\<Kind>\Google\Read' => ['final' => false], 'Acme\Integrations\Google\Read' => ['final' => true]]],
    'every option' => [['Acme' => [
        'kind' => 'class', 'final' => true, 'readonly' => true, 'invokable' => true, 'constructor' => false, 'extends' => 'P', 'implements' => 'I',
        'traits' => ['T'], 'attributes' => ['A'], 'withoutAttributes' => ['B'], 'suffix' => 'S', 'withoutSuffix' => 'W', 'methods' => ['m'],
        'publicMethods' => [], 'returns' => 'R', 'parameters' => ['inject' => ['Acme\Rules' => 'A'], 'order' => ['B']], 'mayUse' => [],
        'mayNotUse' => ['x'], 'usedOnlyBy' => [], 'coversBelow' => true, 'optional' => true, 'withoutClass' => ['boot'],
    ]]],
]);

it('asks what Shapes does of any definition that it takes', function () {
    $folders = [
        'Acme', 'Acme\Actions', 'Acme\Actions\Deep', 'Acme\Rules', 'Acme\Integrations', 'Acme\Integrations\<System>', 'Acme\Integrations\Google',
        'Acme\Integrations\<System>\Read', 'Acme\<Kind>\Google\Read', 'Acme\Integrations\Google\Read', 'Acme\Integrations\Google\Read\Old',
    ];
    $names = ['Acme\Actions\Deep', OpenRule::class, 'Acme\Integrations\Google', ListCall::class, 'Acme\Integrations\Mail\Read'];
    $values = [
        'final' => [true, false], 'suffix' => ['Call', 'Rule'], 'extends' => ['P', false, null], 'mayUse' => [[], ['dd']], 'kind' => ['class', 'enum'],
        'classes' => [['ListCall' => ['final' => true]], ['GoogleClient' => ['suffix' => 'Client']]], 'onlyHere' => [['suffix'], ['kind', 'extends']],
        'fix' => [true, false],
    ];
    mt_srand(7);
    $taken = 0;

    for ($run = 0; $run < 600; $run++) {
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

        try {
            $Shapes = parityShapes($shapes);
        } catch (InvalidArgumentException) {
            continue;
        }

        [$expected, $got] = parity($Shapes);
        $taken++;

        expect([$shapes, $got])->toBe([$shapes, $expected]);
    }

    expect($taken)->toBeGreaterThan(300);
});

it('asks of another project what its Shapes do', function () {
    $json = json_decode((string) file_get_contents((string) getenv('PARITY_JSON')), true, flags: JSON_THROW_ON_ERROR);
    assert(is_array($json) && is_array($json['shapes']));
    $Shapes = new Shapes((string) getenv('PARITY_ROOT'), (string) getenv('PARITY_NAMESPACE'), (string) getenv('PARITY_PATH'), $json['shapes']);
    [$expected, $got] = parity($Shapes);
    fwrite(STDERR, sprintf("\n%d classes, %d values, %d rules\n", count($expected), array_sum(array_map(fn (array $options): int => array_sum(array_map(count(...), $options)), $expected)), count($Shapes->rules())));

    expect($got)->toBe($expected);
})->skip(fn (): bool => getenv('PARITY_ROOT') === false, 'PARITY_ROOT, PARITY_NAMESPACE, PARITY_PATH and PARITY_JSON are not set.');

it('names each rule for its folder and option, and says it in data', function (array $shapes, array $expected) {
    $rules = parityShapes($shapes)->rules();
    $printed = array_combine(array_map(fn (Rule $Rule): string => $Rule->name, $rules), array_map(fn (Rule $Rule): string => (string) json_encode($Rule->select), $rules));

    expect($printed)->toBe($expected);
})->with([
    'an option of classes' => [['Acme\Rules' => ['final' => true, 'mayNotUse' => ['dd'], 'optional' => true]], [
        'Acme\Rules.final' => '{"allOf":[{"in":["Acme\\\\Rules"]},{"kind":["class"]}]}',
        'Acme\Rules.mayNotUse' => '{"in":["Acme\\\\Rules"]}',
    ]],
    'except' => [['Acme\Rules' => ['mayUse' => [], 'except' => ['Acme\Rules\Deep']]], [
        'Acme\Rules.mayUse' => '{"allOf":[{"in":["Acme\\\\Rules"]},{"not":{"anyOf":[{"in":["Acme\\\\Rules\\\\Deep"]},{"named":["Acme\\\\Rules\\\\Deep"]}]}}]}',
    ]],
    'a deeper value that asks nothing' => [['Acme' => ['suffix' => 'A'], 'Acme\<Any>' => ['suffix' => 'B']], [
        'Acme.suffix' => '{"allOf":[{"in":["Acme"]},{"kind":["class"]},{"not":{"in":["Acme\\\\*"]}}]}',
        'Acme\<Any>.suffix' => '{"allOf":[{"in":["Acme\\\\<Any>"]},{"kind":["class"]}]}',
    ]],
    'classes and parameters' => [['Acme\Rules' => ['parameters' => ['order' => ['A']], 'classes' => ['OpenRule' => ['kind' => 'class']]]], [
        'Acme\Rules.classes.OpenRule.kind' => '{"allOf":[{"in":["Acme\\\\Rules"]},{"named":["Acme\\\\Rules\\\\OpenRule"]}]}',
        'Acme\Rules.parameters.order' => '{"allOf":[{"in":["Acme\\\\Rules"]},{"kind":["class"]}]}',
    ]],
    'onlyHere' => [['Acme\Rules' => ['kind' => 'string enum', 'onlyHere' => ['kind', 'suffix']]], [
        'Acme\Rules.kind' => '{"in":["Acme\\\\Rules"]}',
        'Acme\Rules.onlyHere.kind' => '{"not":{"anyOf":[{"in":["Acme\\\\Rules"]}]}}',
    ]],
]);

it('keeps what a shape says of fixing and of being empty', function () {
    $rules = parityShapes(['Acme\Rules' => ['constructor' => false, 'fix' => false]])->rules();

    expect($rules[0])->fix->toBeFalse()->optional->toBeTrue()->because->toBe('shapes asks constructor of Acme\Rules')
        ->and($rules[0]->expect)->toEqual([new HasNoConstructor]);
});
