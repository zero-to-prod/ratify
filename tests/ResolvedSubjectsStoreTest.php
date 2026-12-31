<?php

use Tests\Fixtures\Anything;
use Zerotoprod\Ratify\EmptyLocator;
use Zerotoprod\Ratify\Kind;
use Zerotoprod\Ratify\ParsedFile;
use Zerotoprod\Ratify\ParsedFileCache;
use Zerotoprod\Ratify\ParsedFileStore;
use Zerotoprod\Ratify\ParserReader;
use Zerotoprod\Ratify\Ratify;
use Zerotoprod\Ratify\Reader;
use Zerotoprod\Ratify\ResolvedSubjectsStore;
use Zerotoprod\Ratify\ScannedSubjects;
use Zerotoprod\Ratify\Subject;

/**
 * Runs with the variable of the cache as this, and then as it was.
 *
 * @template T
 *
 * @param  Closure(): T  $run
 * @return T
 */
function withSubjectCacheIn(string $folder, Closure $run): mixed
{
    $was = getenv(ParsedFileStore::variable);
    putenv(ParsedFileStore::variable."=$folder");

    try {
        return $run();
    } finally {
        gc_collect_cycles();
        putenv(ParsedFileStore::variable.($was === false ? '' : "=$was"));
    }
}

/** @return array{Reader, Closure(): int} */
function countingReader(): array
{
    $reader = new class implements Reader
    {
        public int $parsed = 0;

        private readonly ParserReader $inner;

        public function __construct()
        {
            $this->inner = new ParserReader;
        }

        public function read(string $file): array
        {
            return $this->inner->read($file);
        }

        public function parse(string $code, string $path): array
        {
            return $this->inner->parse($code, $path);
        }

        public function readFile(string $file): ParsedFile
        {
            return $this->inner->readFile($file);
        }

        public function parseCode(string $code, string $path, bool $isWhole = true): ParsedFile
        {
            $this->parsed++;

            return $this->inner->parseCode($code, $path, $isWhole);
        }
    };

    return [$reader, fn (): int => $reader->parsed];
}

it('answers resolved subjects from the cache without parsing again', function () {
    $root = folderWith([
        'src/Base.php' => '<?php namespace Acme; class Base { public function base(): void {} }',
        'src/One.php' => '<?php namespace Acme; class One extends Base { public function own(): int { return 1; } }',
    ]);
    $cache = "$root/subjects.cache";
    [$firstReader, $firstParsed] = countingReader();
    $first = new ScannedSubjects(
        $root,
        ['src'],
        new EmptyLocator,
        parsed: new ParsedFileCache($firstReader),
        resolved: new ResolvedSubjectsStore($cache),
    );
    $subjects = $first->all();

    expect($firstParsed())->toBe(2)
        ->and($subjects)->toHaveCount(2);

    [$secondReader, $secondParsed] = countingReader();
    $second = new ScannedSubjects(
        $root,
        ['src'],
        new EmptyLocator,
        parsed: new ParsedFileCache($secondReader),
        resolved: new ResolvedSubjectsStore($cache),
    );

    expect($second->all())->toEqual($subjects)
        ->and($secondParsed())->toBe(0)
        ->and($second->of('Acme\One')?->class)->toBe('Acme\One');
});

it('invalidates resolved subjects when files change, appear or disappear', function () {
    $root = folderWith([
        'src/Base.php' => '<?php namespace Acme; class Base { public function foo(): void {} }',
        'src/Child.php' => '<?php namespace Acme; class Child extends Base { public function own(): void {} }',
    ]);
    $cache = folderWith(['keep' => '']);

    withSubjectCacheIn($cache, function () use ($root, $cache): void {
        $run = fn (): array => new Ratify($root, [new Anything], ['Acme' => 'src'])->Subjects->all();
        $initial = $run();

        expect($initial)->toHaveCount(2)
            ->and($run())->toEqual($initial)
            ->and(glob("$cache/ratify-subjects-*.cache"))->toHaveCount(1);

        // Same length and, on a coarse clock, the same time: only the content hash says it changed.
        file_put_contents("$root/src/Base.php", '<?php namespace Acme; class Base { public function bar(): void {} }');
        $renamed = $run();

        expect($renamed[1]->methods())->toContain('bar')
            ->and($renamed[1]->methods())->not->toContain('foo');

        file_put_contents("$root/src/Child.php", '<?php namespace Acme; class Child extends Base { public function own(): void {} public function extra(): void {} }');
        expect($run()[1]->methods())->toContain('extra');

        file_put_contents("$root/src/Added.php", '<?php namespace Acme; class Added {}');
        expect(array_map(fn (Subject $Subject): ?string => $Subject->class, $run()))->toContain('Acme\Added');

        unlink("$root/src/Added.php");
        expect(array_map(fn (Subject $Subject): ?string => $Subject->class, $run()))->not->toContain('Acme\Added');
    });

    // Changing a parent, interface or trait invalidates through the parent's file.
    withSubjectCacheIn($cache, function () use ($root): void {
        file_put_contents("$root/src/Base.php", '<?php namespace Acme; interface Marker {} class Base implements Marker { public function bar(): void {} }');
        $subject = new Ratify($root, [new Anything], ['Acme' => 'src'])->Subjects->of('Acme\Child');

        expect($subject?->interfaces())->toContain('Acme\Marker');
    });
});

it('invalidates resolved subjects when the maps of Composer change', function () {
    $root = folderWith([
        'src/One.php' => '<?php namespace Acme; class One extends \Lib\Base {}',
        'vendor/one/Base.php' => '<?php namespace Lib; class Base { public function one(): void {} }',
        'vendor/two/Base.php' => '<?php namespace Lib; class Base { public function two(): void {} }',
        'vendor/composer/autoload_psr4.php' => '<?php return [];',
    ]);
    $cache = folderWith(['keep' => '']);
    $map = fn (string $file): string => '<?php return '.var_export(['Lib\Base' => "$root/vendor/$file/Base.php"], true).';';
    file_put_contents("$root/vendor/composer/autoload_classmap.php", $map('one'));

    withSubjectCacheIn($cache, function () use ($root, $map): void {
        $subject = fn (): ?Subject => new Ratify($root, [new Anything], ['Acme' => 'src'])->Subjects->of('Acme\One');

        expect($subject()?->methods())->toContain('one')->not->toContain('two');

        file_put_contents("$root/vendor/composer/autoload_classmap.php", $map('two'));

        expect($subject()?->methods())->toContain('two')->not->toContain('one');
    });
});

it('keeps no resolved cache when the variable is off', function () {
    $root = folderWith(['src/One.php' => '<?php namespace Acme; class One {}']);
    $expected = sys_get_temp_dir().'/ratify-subjects-'.hash('xxh128', $root).'.cache';
    @unlink($expected);

    withSubjectCacheIn('OFF', function () use ($root): void {
        expect(new Ratify($root, [new Anything], ['Acme' => 'src'])->Subjects->all())->toHaveCount(1)
            ->and(ResolvedSubjectsStore::for($root))->toBeNull();
    });

    expect($expected)->not->toBeFile();
});

it('keeps scopes apart and still finds classes and code after a cache hit', function () {
    $root = folderWith([
        'src/Base.php' => '<?php namespace Acme; class Base { public function base(): int { return 1; } }',
        'src/TraitT.php' => '<?php namespace Acme; trait TraitT { protected function hidden(): void {} protected function other(): void {} }',
        'src/Other.php' => '<?php namespace Acme; class Other {}',
        'src/One.php' => '<?php namespace Acme; class One extends Base { use TraitT { hidden as shown; } }',
    ]);
    $cache = folderWith(['keep' => '']);

    withSubjectCacheIn($cache, function () use ($root): void {
        $scoped = new Ratify($root, [new Anything], ['Acme' => 'src']);
        $one = $scoped->subjectsInPaths(['src/One.php'])->all();
        $full = new Ratify($root, [new Anything], ['Acme' => 'src'])->Subjects->all();

        expect($one)->toHaveCount(1)
            ->and($full)->toHaveCount(4);

        $again = new Ratify($root, [new Anything], ['Acme' => 'src']);
        expect($again->subjectsInPaths(['src/One.php'])->all())->toEqual($one)
            ->and($again->Subjects->all())->toHaveCount(4)
            ->and($again->Subjects->of('Acme\Base')?->class)->toBe('Acme\Base');

        $subjects = $again->Subjects->all();
        [$in] = $again->subjectsIn('src/New.php', '<?php namespace Acme; class NewOne extends Base { use TraitT { other as visible; missingMethod as missingAlias; } }');

        expect($subjects)->toHaveCount(4)
            ->and($in->parents())->toBe(['Acme\Base'])
            ->and($in->traits())->toContain('Acme\TraitT')
            ->and($in->methods())->toContain('base', 'hidden', 'other', 'visible', 'missingAlias')
            ->and($in->publicMethods())->toContain('base', 'missingAlias')
            ->and($in->publicMethods())->not->toContain('hidden', 'other', 'visible');
    });
});

it('resolves a trait adaptation through a dependency after a cache hit', function () {
    $root = folderWith([
        'src/TraitT.php' => '<?php namespace Acme; trait TraitT { protected function hidden(): void {} }',
        'vendor/lib/VendorTrait.php' => '<?php namespace Vendor; trait VendorTrait { use \\Acme\\TraitT; }',
        'vendor/composer/autoload_psr4.php' => '<?php return [];',
    ]);
    file_put_contents(
        "$root/vendor/composer/autoload_classmap.php",
        '<?php return '.var_export(['Vendor\VendorTrait' => "$root/vendor/lib/VendorTrait.php"], true).';',
    );
    $cache = folderWith(['keep' => '']);

    withSubjectCacheIn($cache, function () use ($root): void {
        new Ratify($root, [new Anything], ['Acme' => 'src'])->Subjects->all();
        $Ratify = new Ratify($root, [new Anything], ['Acme' => 'src']);
        $Ratify->Subjects->all();
        [$in] = $Ratify->subjectsIn('src/New.php', '<?php namespace Acme; class NewOne { use \\Vendor\\VendorTrait { hidden as exposed; } }');

        expect($in->publicMethods())->not->toContain('exposed');
    });
});

it('leaves a file that cannot be recorded out of the manifest', function () {
    $root = folderWith(['src/One.php' => '<?php namespace Acme; class One {}']);
    $cache = "$root/subjects.cache";
    $reader = new readonly class implements Reader
    {
        private ParserReader $inner;

        public function __construct()
        {
            $this->inner = new ParserReader;
        }

        public function read(string $file): array
        {
            return $this->inner->read($file);
        }

        public function parse(string $code, string $path): array
        {
            return $this->inner->parse($code, $path);
        }

        public function readFile(string $file): ParsedFile
        {
            return $this->inner->readFile($file);
        }

        public function parseCode(string $code, string $path, bool $isWhole = true): ParsedFile
        {
            $parsed = $this->inner->parseCode($code, $path, $isWhole);
            @unlink($path);

            return $parsed;
        }
    };

    $Subjects = new ScannedSubjects(
        $root,
        ['src'],
        new EmptyLocator,
        parsed: new ParsedFileCache($reader),
        resolved: new ResolvedSubjectsStore($cache),
    );

    expect($Subjects->all())->toHaveCount(1);
});

it('goes on without a subject cache that it cannot write', function () {
    $root = folderWith(['src/One.php' => '<?php namespace Acme; class One {}', 'file' => '', 'taken.cache/in' => '']);

    foreach (["$root/file/one.cache", "$root/taken.cache"] as $file) {
        expect(new ScannedSubjects($root, ['src'], new EmptyLocator, resolved: new ResolvedSubjectsStore($file))->all())->toHaveCount(1);
    }

    expect(glob("$root/taken.cache.*"))->toBeEmpty();
});

it('takes a subject cache that it cannot use as empty', function () {
    $root = folderWith(['src/One.php' => '<?php namespace Acme; class One {}']);
    $cache = "$root/broken.cache";
    file_put_contents($cache, 'not a cache');
    $corrupt = str_replace(
        's:4:"kind";E:29:"Zerotoprod\\Ratify\\Kind:Class_";',
        's:4:"kind";s:3:"bad";',
        serialize(new Subject('One.php', 'One', Kind::Class_)),
    );
    file_put_contents("$root/corrupt.cache", $corrupt);

    expect(new ScannedSubjects($root, ['src'], new EmptyLocator, resolved: new ResolvedSubjectsStore($cache))->all())->toHaveCount(1)
        ->and(new ScannedSubjects($root, ['src'], new EmptyLocator, resolved: new ResolvedSubjectsStore("$root/corrupt.cache"))->all())->toHaveCount(1)
        ->and(fn () => new ScannedSubjects($root, ['src'], new EmptyLocator, resolved: new ResolvedSubjectsStore("$root/gone/one.cache"))->all())->not->toThrow(Throwable::class);
});

it('takes a malformed subject cache entry as a miss', function (Closure $mutate) {
    $root = folderWith(['src/One.php' => '<?php namespace Acme; class One {}']);
    $cache = "$root/subjects.cache";
    $scope = subjectScope($root, ['src']);
    new ScannedSubjects($root, ['src'], new EmptyLocator, resolved: new ResolvedSubjectsStore($cache))->all();
    $store = new ResolvedSubjectsStore($cache);
    $entry = $store->find($scope);
    $entry = $mutate($entry);
    $store->keep($scope, $entry);
    $store->save();
    [$reader, $parsed] = countingReader();

    expect(new ScannedSubjects($root, ['src'], new EmptyLocator, parsed: new ParsedFileCache($reader), resolved: new ResolvedSubjectsStore($cache))->all())->toHaveCount(1)
        ->and($parsed())->toBe(1);
})->with([
    'bad file metadata' => [function (array $entry): array {
        $entry['files'][array_key_first($entry['files'])]['size'] = 'bad';
        $entry['signature'] = ResolvedSubjectsStore::signature($entry['files'], $entry['composer']);

        return $entry;
    }],
    'not a subject' => [function (array $entry): array {
        $entry['subjects'][] = 'not a subject';

        return $entry;
    }],
    'adaptations not an array' => [function (array $entry): array {
        $entry['traitAdaptations'] = 'bad';

        return $entry;
    }],
    'adaptation class not a string' => [function (array $entry): array {
        $entry['traitAdaptations'] = [0 => []];

        return $entry;
    }],
    'adaptation list not an array' => [function (array $entry): array {
        $entry['traitAdaptations'] = ['Acme\One' => 'bad'];

        return $entry;
    }],
    'adaptation item not an array' => [function (array $entry): array {
        $entry['traitAdaptations'] = ['Acme\One' => ['bad']];

        return $entry;
    }],
    'adaptation item bad name' => [function (array $entry): array {
        $entry['traitAdaptations'] = ['Acme\One' => [[1, 'method' => 'x', 'trait' => null, 'visibility' => null]]];

        return $entry;
    }],
    'adaptation item bad method' => [function (array $entry): array {
        $entry['traitAdaptations'] = ['Acme\One' => [['name' => 'x', 'method' => 1, 'trait' => null, 'visibility' => null]]];

        return $entry;
    }],
    'adaptation item bad trait' => [function (array $entry): array {
        $entry['traitAdaptations'] = ['Acme\One' => [['name' => 'x', 'method' => 'x', 'trait' => 1, 'visibility' => null]]];

        return $entry;
    }],
    'adaptation item bad visibility' => [function (array $entry): array {
        $entry['traitAdaptations'] = ['Acme\One' => [['name' => 'x', 'method' => 'x', 'trait' => null, 'visibility' => 'bad']]];

        return $entry;
    }],
]);

/**
 * @param  list<string>  $paths
 * @param  list<string>  $without
 */
function subjectScope(string $root, array $paths = ['.'], array $without = []): string
{
    $normalized = fn (string $path): string => trim(str_replace('\\', '/', $path), '/');
    $paths = array_values(array_unique(array_map($normalized, $paths)));
    sort($paths, SORT_STRING);
    $without = array_values(array_unique(array_map($normalized, $without)));
    sort($without, SORT_STRING);

    return hash('xxh128', json_encode([$root, $paths, $without], JSON_THROW_ON_ERROR));
}
