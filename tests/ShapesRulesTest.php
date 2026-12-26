<?php

use Acme\Integrations\Google\GoogleClient;
use Acme\Integrations\Google\Read\ListCall;
use Acme\Rules\OpenRule;
use Zerotoprod\Ratify\ComposerLocator;
use Zerotoprod\Ratify\Expectations\HasNoConstructor;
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
 * What the rules of the shapes ask of each class that its file is named for, by option, with whether it is to be fixed.
 *
 * @return array<string, array<string, list<string>>>
 */
function askedByRules(Shapes $Shapes): array
{
    $subjects = array_values(array_filter(subjectsUnder($Shapes->root, $Shapes->path), fn (Subject $Subject): bool => $Subject->class !== null
        && $Subject->class === $Shapes->namespaceOf("$Shapes->root/$Subject->path")));
    $asked = [];

    foreach (new Resolution($Shapes->rules(), $subjects)->bound() as $Bound) {
        // A folder has no `.`, so the name splits at its first one. A class may be written with a `<Name>`, and each answer
        // is by class already. Where folders that are as deep differ on `fix`, a rule has two parts.
        $option = (string) preg_replace(['/^classes\.[^.]+\./', '/\.(un)?fixed$/'], ['classes.', ''], explode('.', $Bound->Rule->name, 2)[1]);
        $asked[(string) $Bound->Subject->class][$option][] = json_encode([$Bound->Expectation, $Bound->Rule->fix], JSON_THROW_ON_ERROR);
    }

    return ordered($asked);
}

/**
 * What the lookups of Shapes, which settled precedence before the rules did, answered for these cases.
 *
 * @return array{cases: array<string, array<string, array<string, list<string>>>>, random: list<string>, faults: list<string>}
 */
function precedence(): array
{
    /** @var array{cases: array<string, array<string, array<string, list<string>>>>, random: list<string>, faults: list<string>} */
    return json_decode((string) file_get_contents(__DIR__.'/Fixtures/precedence.json'), true, flags: JSON_THROW_ON_ERROR);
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

it('asks of each class what precedence says', function (array $shapes) {
    expect(askedByRules(parityShapes($shapes)))->toBe(precedence()['cases'][(string) $this->dataName()])->not->toBeEmpty();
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

it('asks what precedence says of any definition that it takes', function () {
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

        // The shapes are compared too, so that a failure says which they were.
        $expected = precedence()['random'][$taken++];

        expect([$shapes, md5((string) json_encode(askedByRules($Shapes)))])->toBe([$shapes, $expected]);
    }

    expect($taken)->toBe(count(precedence()['random']));
});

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
