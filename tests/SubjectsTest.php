<?php

use Symfony\Component\Finder\Finder;
use Tests\Fixtures\Subjects\Failure;
use Zerotoprod\Ratify\ComposerLocator;
use Zerotoprod\Ratify\Expectations\HaveReturnType;
use Zerotoprod\Ratify\IncompleteSubject;
use Zerotoprod\Ratify\Kind;
use Zerotoprod\Ratify\Locator;
use Zerotoprod\Ratify\ScannedSubjects;
use Zerotoprod\Ratify\Source;
use Zerotoprod\Ratify\Subject;
use Zerotoprod\Ratify\UnreadableFile;

/**
 * A folder of its own with these files.
 *
 * @param  array<string, string>  $files
 */
function folderOf(array $files): string
{
    $root = sys_get_temp_dir().'/Subjects'.bin2hex(random_bytes(6));

    foreach ($files as $path => $contents) {
        is_dir(dirname("$root/$path")) || mkdir(dirname("$root/$path"), recursive: true);
        file_put_contents("$root/$path", $contents);
    }

    return (string) realpath($root);
}

/**
 * @param  list<string>  $paths
 * @param  list<string>  $without
 */
function subjectsOf(string $root, array $paths = ['.'], array $without = []): ScannedSubjects
{
    return new ScannedSubjects($root, $paths, new ComposerLocator(dirname(__DIR__).'/vendor'), without: $without);
}

/**
 * @param  array<string>  $names
 * @return list<string>
 */
function sorted(array $names): array
{
    sort($names);

    return $names;
}

/** @return list<string> the traits of a class, its parents and their traits, which reflection gives one level at a time */
function reflectedTraits(string $class): array
{
    $traits = [];
    $queue = [$class, ...array_values(class_parents($class) ?: [])];

    for ($index = 0; $index < count($queue); $index++) {
        foreach (class_uses($queue[$index]) ?: [] as $trait) {
            $traits[$trait] = $queue[] = $trait;
        }
    }

    return array_keys($traits);
}

it('agrees with reflection', function () {
    $root = dirname(__DIR__);
    $subjects = subjectsOf($root, ['src', 'tests/Fixtures/Subjects'])->all();

    foreach ($subjects as $Subject) {
        assert($Subject->class !== null && (class_exists($Subject->class) || interface_exists($Subject->class) || trait_exists($Subject->class)));
        $Class = new ReflectionClass($Subject->class);
        $kind = match (true) {
            $Class->isEnum() => Kind::Enum,
            $Class->isInterface() => Kind::Interface_,
            $Class->isTrait() => Kind::Trait_,
            default => Kind::Class_,
        };
        $methods = array_map(fn (ReflectionMethod $Method): string => $Method->getName(), $Class->getMethods());
        $parent = $Class->getParentClass();

        while ($parent !== false) {
            foreach ($parent->getMethods(ReflectionMethod::IS_PRIVATE) as $Method) {
                if ($Method->getDeclaringClass()->getName() === $parent->getName()) {
                    $methods[] = $Method->getName();
                }
            }

            $parent = $parent->getParentClass();
        }

        $public = array_map(fn (ReflectionMethod $Method): string => $Method->getName(), $Class->getMethods(ReflectionMethod::IS_PUBLIC));
        $generated = $kind === Kind::Enum ? ['cases', 'from', 'tryFrom'] : [];
        $methods = array_values(array_diff($methods, $generated));
        $public = array_values(array_diff($public, $generated));
        $returnTypes = [];
        $file = realpath("$root/{$Subject->path}");

        foreach ($Class->getMethods() as $Method) {
            $name = $Method->getName();

            if ($Method->getDeclaringClass()->getName() !== $Class->getName() || in_array($name, $generated, true)) {
                continue;
            }

            if (realpath((string) $Method->getFileName()) !== $file || $Method->getReturnType() === null) {
                continue;
            }

            // Before PHP 8.5 reflection has these two as they are written, and since then as the class that they mean.
            $returnTypes[strtolower($name)] = (string) preg_replace_callback(
                '/(?<![\w\\\\])(?:self|parent)(?![\w\\\\])/i',
                fn (array $match): string => strtolower($match[0]) === 'self' ? $Class->getName() : (string) get_parent_class($Class->getName()),
                (string) $Method->getReturnType(),
            );
        }

        expect([$Subject->class, $Subject->kind, sorted($Subject->parents()), sorted($Subject->interfaces()), sorted($Subject->traits()), $Subject->attributes(), $Subject->unresolved()])
            ->toBe([$Class->getName(), $kind, sorted(class_parents($Subject->class) ?: []), sorted($Class->getInterfaceNames()), sorted(reflectedTraits($Subject->class)), array_map(fn (ReflectionAttribute $Attribute): string => $Attribute->getName(), $Class->getAttributes()), []])
            ->and($Subject->isFinal())->toBe($kind === Kind::Class_ && $Class->isFinal())
            ->and($Subject->isReadonly())->toBe($kind === Kind::Class_ && $Class->isReadOnly())
            ->and(sorted(array_map(strtolower(...), $Subject->methods())))->toBe(sorted(array_map(strtolower(...), $methods)))
            ->and(sorted(array_map(strtolower(...), $Subject->publicMethods())))->toBe(sorted(array_map(strtolower(...), $public)))
            ->and(array_keys($Subject->returnTypes()))->toEqualCanonicalizing(array_keys($returnTypes));

        foreach ($returnTypes as $name => $type) {
            expect((new HaveReturnType($type, on: $name))->matches($Subject->returnTypes()[$name]))->toBeTrue();
        }
    }

    expect(count($subjects))->toBeGreaterThan(25);
});

it('has one subject for each declaration, and one for a file without any, by path and line', function () {
    $root = folderOf([
        'b.php' => "<?php\n\nclass One {}\nenum Two: int {}\n",
        'a/view.blade.php' => '<div></div>',
        'a/.hidden.php' => '<?php return [];',
        'a/notes.md' => 'class Three {}',
    ]);

    expect(subjectsOf($root)->all())->toEqual([
        new Subject('a/.hidden.php', parents: [], interfaces: [], traits: [], attributes: [], unresolved: [], final: false, readonly: false, methods: [], publicMethods: [], returnTypes: []),
        new Subject('a/view.blade.php', parents: [], interfaces: [], traits: [], attributes: [], unresolved: [], final: false, readonly: false, methods: [], publicMethods: [], returnTypes: []),
        new Subject('b.php', 'One', Kind::Class_, 3, parents: [], interfaces: [], traits: [], attributes: [], unresolved: [], final: false, readonly: false, methods: [], publicMethods: [], returnTypes: []),
        new Subject('b.php', 'Two', Kind::Enum, 4, 'int', parents: [], interfaces: ['UnitEnum', 'BackedEnum'], traits: [], attributes: [], unresolved: [], final: false, readonly: false, methods: [], publicMethods: [], returnTypes: []),
    ]);
});

it('keeps the files of a source to the first look, and leaves hidden files out of them', function () {
    $root = folderOf([
        'src/One.php' => '<?php class One {}',
        'src/sub/Two.php' => '<?php class Two {}',
        'src/.hidden.php' => '<?php',
        'src/.hidden/Deep.php' => '<?php',
        'src/.git/Ignored.php' => '<?php',
        'src/CVS/Ignored.php' => '<?php',
        'src/Notes.md' => 'not php',
    ]);
    $Source = new Source($root, ['Acme' => 'src']);

    expect($Source->files())->toBe(['src/One.php', 'src/sub/Two.php']);

    file_put_contents("$root/src/Three.php", '<?php class Three {}');
    unlink("$root/src/sub/Two.php");

    expect($Source->files())->toBe(['src/One.php', 'src/sub/Two.php'])
        ->and(new Source($root, ['Acme' => 'src'])->files())->toBe(['src/One.php', 'src/Three.php'])
        ->and(array_map(fn (Subject $Subject): string => $Subject->path, subjectsOf($root, ['src'])->all()))->toBe([
            'src/.hidden.php', 'src/.hidden/Deep.php', 'src/One.php', 'src/Three.php',
        ]);
});

it('reads a path once, a file as given, and not what it is without', function () {
    $root = folderOf(['src/One.php' => '<?php', 'src/Old/Two.php' => '<?php', 'src/OldToo.php' => '<?php', 'src/Three.php' => '<?php', 'run' => '<?php class Four {}']);
    $paths = array_map(fn (Subject $Subject): string => $Subject->path, subjectsOf($root, ['src/', './src/One.php', 'run'], without: ['src/Old', 'src/Three.php'])->all());

    expect($paths)->toBe(['run', 'src/OldToo.php', 'src/One.php']);
});

it('names what nothing is found for', function () {
    $root = folderOf(['One.php' => '<?php namespace Acme; class One extends Gone implements Lost { use Missing; }']);

    expect(subjectsOf($root)->all()[0])
        ->parents()->toBe(['Acme\Gone'])
        ->interfaces()->toBe(['Acme\Lost'])
        ->traits()->toBe(['Acme\Missing'])
        ->unresolved()->toBe(['Acme\Gone', 'Acme\Lost', 'Acme\Missing']);
});

it('takes a name without case', function () {
    $root = folderOf(['One.php' => '<?php namespace Acme; class One extends REAL {} class Real {}']);
    $Subjects = subjectsOf($root);

    expect($Subjects->all()[0])->parents()->toBe(['Acme\Real'])
        ->and($Subjects->of('\acme\REAL')?->class)->toBe('Acme\Real')
        ->and($Subjects->of('Nothing'))->toBeNull();
});

it('reads code that is not on the disk, with what is above it', function () {
    $root = folderOf(['src/One.php' => '<?php namespace Acme; class One {}', 'src/Base.php' => '<?php namespace Acme; class Base implements \Countable {}']);
    $Subjects = subjectsOf($root, ['src']);
    [$One, $Two] = $Subjects->in('src/One.php', '<?php namespace Acme; class One extends Base {} class Two extends One {}');

    expect([$One->class, $One->parents(), $One->interfaces()])->toBe(['Acme\One', ['Acme\Base'], ['Countable']])
        ->and($Two->parents())->toBe(['Acme\One', 'Acme\Base'])
        // What was on the disk is still that.
        ->and($Subjects->of('Acme\One')?->parents())->toBe([])
        ->and($Subjects->of('Acme\Two'))->toBeNull()
        ->and($Subjects->in('src/helpers.php', '<?php'))->toEqual([new Subject('src/helpers.php', parents: [], interfaces: [], traits: [], attributes: [], unresolved: [], final: false, readonly: false, methods: [], publicMethods: [], returnTypes: [])])
        ->and(fn () => $Subjects->in('src/One.php', '<?php class {'))->toThrow(UnreadableFile::class, 'src/One.php cannot be read');
});

it('ends a cycle', function () {
    $root = folderOf(['One.php' => '<?php class A extends B {} class B extends A {} interface C extends D {} interface D extends C {} trait E { use F; } trait F { use E; }']);
    $Subjects = subjectsOf($root);

    expect($Subjects->of('A')?->parents())->toBe(['B'])
        ->and($Subjects->of('C')?->interfaces())->toBe(['D', 'C'])
        ->and($Subjects->of('E')?->traits())->toBe(['F', 'E']);
});

it('answers with the first by path of two declarations', function () {
    $root = folderOf(['b.php' => '<?php class Twice {}', 'a.php' => '<?php class Twice {}']);

    expect(subjectsOf($root)->all())->toHaveCount(2)
        ->and(subjectsOf($root)->of('Twice')?->path)->toBe('a.php');
});

it('asks PHP first, then the scanned files, then the locator', function () {
    $root = folderOf(['polyfill.php' => '<?php interface Countable extends Nothing {} ']);
    $Subjects = subjectsOf($root);

    expect($Subjects->of('countable'))->toEqual(new Subject('', 'Countable', Kind::Interface_, parents: [], interfaces: [], traits: [], attributes: [], unresolved: [], final: false, readonly: false, methods: ['count'], publicMethods: ['count'], returnTypes: []))
        ->and($Subjects->of('ArrayIterator'))->path->toBe('')->interfaces()->toContain('Countable')
        ->and($Subjects->of('RoundingMode'))->kind->toBe(Kind::Enum)
        ->and($Subjects->of(Finder::class)?->path)->toEndWith('/vendor/symfony/finder/Finder.php');
});

it('gives the path from the root of what the locator finds in it', function () {
    expect(subjectsOf(dirname(__DIR__), ['tests/Fixtures/Subjects'])->of(Subject::class)?->path)->toBe('src/Subject.php');
});

it('takes nothing from a file that does not declare what it was located for', function () {
    $root = folderOf(['One.php' => '<?php class Other {}']);
    $Locator = new readonly class("$root/One.php") implements Locator
    {
        public function __construct(private string $file) {}

        public function locate(string $class): string
        {
            return $this->file;
        }
    };

    expect(new ScannedSubjects($root, [], $Locator)->of('One'))->toBeNull();
});

it('refuses a path that is not there', function () {
    expect(fn () => subjectsOf(__DIR__, ['nowhere']))->toThrow(InvalidArgumentException::class, 'nowhere is not in');
});

it('reads nothing until it is asked, and each file once', function () {
    $root = folderOf(['One.php' => '<?php class {']);
    $Subjects = subjectsOf($root);

    expect(fn () => $Subjects->all())->toThrow(UnreadableFile::class);
    file_put_contents("$root/One.php", '<?php class One {}');
    $all = $Subjects->all();
    unlink("$root/One.php");

    expect($Subjects->all())->toBe($all)
        ->and($Subjects->of('One')?->path)->toBe('One.php');
});

it('locates by the maps of Composer and then the extra places', function () {
    $root = folderOf([
        'map/Mapped.php' => '', 'psr4/Deep/One.php' => '', 'short/Deep/One.php' => '', 'psr0/Old/Style/Name.php' => '', 'extra/Two.php' => '',
    ]);
    $maps = [
        'classmap' => ['Acme\Mapped' => "$root/map/Mapped.php", 'Acme\Gone' => "$root/map/Gone.php"],
        'psr4' => ['Acme\\' => ["$root/short"], 'Acme\Long\\' => ["$root/psr4"]],
        'namespaces' => ['Old_' => ["$root/nowhere"], 'Old' => ["$root/psr0"]],
    ];
    mkdir("$root/composer");

    foreach ($maps as $name => $map) {
        file_put_contents("$root/composer/autoload_$name.php", '<?php return '.var_export($map, true).';');
    }

    $Locator = new ComposerLocator($root, ['Extra' => ["$root/extra"]]);

    expect($Locator->locate('\acme\mapped'))->toBe("$root/map/Mapped.php")
        ->and($Locator->locate('Acme\Long\Deep\One'))->toBe("$root/psr4/Deep/One.php")
        ->and($Locator->locate('Acme\Deep\One'))->toBe("$root/short/Deep/One.php")
        ->and($Locator->locate('Old\Style_Name'))->toBe("$root/psr0/Old/Style/Name.php")
        ->and($Locator->locate('Extra\Two'))->toBe("$root/extra/Two.php")
        ->and($Locator->locate('Acme\Gone'))->toBeNull();
});

it('takes the interface that every backed enum has for an interface', function (string $class) {
    expect(anything([])->Subjects->of($class)?->kind)->toBe(Kind::Interface_);
})->with(['UnitEnum', 'BackedEnum']);

it('refuses a vendor directory without maps', function () {
    expect(fn () => new ComposerLocator(__DIR__))->toThrow(InvalidArgumentException::class, 'is not a map of Composer');
});

it('collects methods from parents, interfaces and nested traits, with adaptations and own return types', function () {
    $root = folderOf([
        'TraitDeep.php' => '<?php namespace Acme; trait TraitDeep { public function deep(): bool { return true; } protected function deepHidden(): void {} }',
        'TraitInner.php' => "<?php namespace Acme; trait TraitInner { use TraitDeep; public function inner(): int { return 1; } protected function hidden(): string { return ''; } private function secret(): void {} }",
        'BaseContract.php' => '<?php namespace Acme; interface BaseContract { public function base(): void; }',
        'Contract.php' => '<?php namespace Acme; interface Contract extends BaseContract { public function required(): self; }',
        'ParentClass.php' => "<?php namespace Acme; class ParentClass { private function parentPrivate(): void {} protected function parentProtected(): int { return 1; } public function parentPublic(): string { return ''; } }",
        'Child.php' => '<?php namespace Acme; final class Child extends ParentClass implements Contract { use TraitInner { inner as aliasInner; hidden as public shown; hidden as crossAlias; TraitInner::hidden as crossTraitAlias; TraitInner::deepHidden as nestedAlias; } public function own(): ?int { return null; } public function untyped() {} public function required(): self { return $this; } public function base(): void {} }',
        'Same.php' => '<?php namespace Acme; trait SameTrait { protected function sameHidden(): int { return 1; } } class SameClass { use SameTrait { sameHidden as sameAlias; } }',
        'ReadonlyOne.php' => '<?php namespace Acme; final readonly class ReadonlyOne implements Contract { public function required(): self { return $this; } public function base(): void {} }',
        'Choices.php' => "<?php namespace Acme; enum Choices: string implements Contract { case One = 'one'; public function required(): self { return \$this; } public function base(): void {} public function own(): int { return 1; } }",
        'AliasEdges.php' => '<?php namespace Acme; trait CycleA { use CycleB; } trait CycleB { use CycleA; } trait BrokenTrait { use MissingInner; } class AliasEdges { use CycleA { absent as cycleAlias; } use BrokenTrait { absent as brokenAlias; } use CycleA { MissingTrait::absent as missingTraitAlias; } }',
    ]);
    $byClass = [];

    foreach (subjectsOf($root)->all() as $Subject) {
        $byClass[(string) $Subject->class] = $Subject;
    }

    $Child = $byClass['Acme\Child'];
    $public = array_map(strtolower(...), $Child->publicMethods());

    expect($Child->isFinal())->toBeTrue()
        ->and($Child->isReadonly())->toBeFalse()
        ->and($Child->traits())->toContain('Acme\TraitInner', 'Acme\TraitDeep')
        ->and(array_map(strtolower(...), $Child->methods()))->toEqualCanonicalizing([
            'own', 'untyped', 'required', 'base', 'inner', 'hidden', 'secret', 'deep', 'deephidden',
            'parentprivate', 'parentprotected', 'parentpublic', 'aliasinner', 'shown', 'crossalias', 'crosstraitalias', 'nestedalias',
        ])
        ->and($public)->toEqualCanonicalizing(['own', 'untyped', 'required', 'base', 'inner', 'deep', 'parentpublic', 'aliasinner', 'shown'])
        ->and($Child->returnTypes())->toBe(['own' => '?int', 'required' => 'Acme\Child', 'base' => 'void']);

    $Same = $byClass['Acme\SameClass'];

    expect(array_map(strtolower(...), $Same->methods()))->toContain('samehidden', 'samealias')
        ->and(array_map(strtolower(...), $Same->publicMethods()))->not->toContain('samehidden')
        ->and(array_map(strtolower(...), $Same->publicMethods()))->not->toContain('samealias');

    $Edges = $byClass['Acme\AliasEdges'];

    expect(array_map(strtolower(...), $Edges->methods()))->toEqualCanonicalizing(['cyclealias', 'brokenalias', 'missingtraitalias'])
        ->and(array_map(strtolower(...), $Edges->publicMethods()))->toEqualCanonicalizing(['cyclealias', 'brokenalias', 'missingtraitalias']);

    $Readonly = $byClass['Acme\ReadonlyOne'];

    expect($Readonly->isFinal())->toBeTrue()
        ->and($Readonly->isReadonly())->toBeTrue()
        ->and($Readonly->returnTypes())->toBe(['required' => 'Acme\ReadonlyOne', 'base' => 'void']);

    $Choices = $byClass['Acme\Choices'];

    expect($Choices->isFinal())->toBeFalse()
        ->and($Choices->isReadonly())->toBeFalse()
        ->and(array_map(strtolower(...), $Choices->methods()))->toEqualCanonicalizing(['required', 'base', 'own'])
        ->and(array_map(strtolower(...), $Choices->publicMethods()))->toEqualCanonicalizing(['required', 'base', 'own'])
        ->and($Choices->returnTypes())->toBe(['required' => 'Acme\Choices', 'base' => 'void', 'own' => 'int']);
});

it('reads shape metadata in editor code, and not onto the disk subject', function () {
    $root = folderOf(['src/One.php' => '<?php namespace Acme; class One {}']);
    $Subjects = subjectsOf($root, ['src']);
    $Subjects->all();
    [$One] = $Subjects->in('src/One.php', '<?php namespace Acme; final readonly class One { public function run(): int { return 1; } private function secret(): void {} public function untyped() {} }');

    expect($One->isFinal())->toBeTrue()
        ->and($One->isReadonly())->toBeTrue()
        ->and($One->methods())->toEqualCanonicalizing(['run', 'secret', 'untyped'])
        ->and($One->publicMethods())->toEqualCanonicalizing(['run', 'untyped'])
        ->and($One->returnTypes())->toBe(['run' => 'int', 'secret' => 'void'])
        ->and($Subjects->of('Acme\One')?->isFinal())->toBeFalse()
        ->and($Subjects->of('Acme\One')?->methods())->toBe([]);
});

it('refuses shape metadata that a subject does not say, and keeps it in another place', function () {
    $Subject = new Subject('src/One.php', 'Acme\One', Kind::Class_);

    foreach ([
        ['isFinal', 'final'],
        ['isReadonly', 'readonly'],
        ['methods', 'methods'],
        ['publicMethods', 'publicMethods'],
        ['returnTypes', 'returnTypes'],
    ] as [$method, $what]) {
        expect(fn () => $Subject->{$method}())->toThrow(IncompleteSubject::class, "without its $what");
    }

    $Complete = new Subject(
        'src/One.php', 'Acme\One', Kind::Class_, final: true, readonly: true,
        methods: ['run'], publicMethods: ['run'], returnTypes: ['run' => 'int'],
    );
    $Moved = $Complete->at('src/Two.php');

    expect($Moved->path)->toBe('src/Two.php')
        ->and($Moved->isFinal())->toBeTrue()
        ->and($Moved->isReadonly())->toBeTrue()
        ->and($Moved->methods())->toBe(['run'])
        ->and($Moved->publicMethods())->toBe(['run'])
        ->and($Moved->returnTypes())->toBe(['run' => 'int']);
});

it('reads shape metadata of internal PHP declarations', function () {
    $root = folderOf(['One.php' => '<?php class One {}']);
    $Subjects = subjectsOf($root);
    $DateTime = $Subjects->of(DateTime::class);
    $RoundingMode = $Subjects->of(RoundingMode::class);
    $Failure = subjectsOf(dirname(__DIR__), ['tests/Fixtures/Subjects'])->of(Failure::class);

    expect($DateTime?->methods())->toContain('format')
        ->and($DateTime?->publicMethods())->toContain('format')
        ->and($DateTime?->returnTypes())->toHaveKey('__serialize', 'array')
        ->and($RoundingMode?->kind)->toBe(Kind::Enum)
        ->and(array_map(strtolower(...), $RoundingMode?->methods() ?? []))->not->toContain('cases')
        ->and($RoundingMode?->returnTypes())->toBe([])
        ->and(array_map(strtolower(...), $Failure?->methods() ?? []))->toContain('__clone')
        ->and(array_map(strtolower(...), $Failure?->publicMethods() ?? []))->not->toContain('__clone');
});
