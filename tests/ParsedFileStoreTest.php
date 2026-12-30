<?php

use Tests\Fixtures\Anything;
use Zerotoprod\Ratify\Declaration;
use Zerotoprod\Ratify\ParsedFile;
use Zerotoprod\Ratify\ParsedFileCache;
use Zerotoprod\Ratify\ParsedFileStore;
use Zerotoprod\Ratify\ParserReader;
use Zerotoprod\Ratify\Ratify;
use Zerotoprod\Ratify\Subject;
use Zerotoprod\Ratify\UnreadableFile;

/**
 * Runs with the variable of the store as this, and then as it was.
 *
 * @template T
 *
 * @param  Closure(): T  $run
 * @return T
 */
function withCacheIn(string $folder, Closure $run): mixed
{
    $was = getenv(ParsedFileStore::variable);
    putenv(ParsedFileStore::variable."=$folder");

    try {
        return $run();
    } finally {
        // A definition is part of a cycle, and would otherwise write only when the process ends.
        gc_collect_cycles();
        putenv(ParsedFileStore::variable.($was === false ? '' : "=$was"));
    }
}

/** @return list<string|null> */
function classesDeclaredIn(ParsedFile $ParsedFile): array
{
    return array_map(fn (Declaration $Declaration): ?string => $Declaration->class, $ParsedFile->declarations);
}

it('answers in the next run what it has parsed, the same as a parse does', function () {
    $file = dirname(__DIR__).'/src/ParserReader.php';
    $root = folderWith(['keep' => '']);
    $Store = new ParsedFileStore("$root/deep/one.cache");
    new ParsedFileCache(Store: $Store)->read($file);
    $Store->save();
    $hash = ParsedFileStore::hash((string) file_get_contents($file));
    $Next = new ParsedFileStore("$root/deep/one.cache");

    expect($Next->find($file, $hash))->toEqual(new ParserReader()->readFile($file))
        ->and($Next->find($file, 'another'))->toBeNull()
        ->and($Next->find('/another.php', $hash))->toBeNull()
        ->and(new ParsedFileCache(Store: $Next)->read($file))->toBe($Next->find($file, $hash))
        ->and(scandir("$root/deep"))->toBe(['.', '..', 'one.cache']);
});

it('parses again what has changed, and forgets what is gone', function () {
    $root = folderWith(['One.php' => '<?php class One {}', 'Two.php' => '<?php class Two {}']);
    $read = function (string ...$names) use ($root): array {
        $Cache = new ParsedFileCache(Store: new ParsedFileStore("$root/one.cache"));

        return array_map(fn (string $name): array => classesDeclaredIn($Cache->read("$root/$name")), $names);
    };

    expect($read('One.php', 'Two.php'))->toBe([['One'], ['Two']]);

    // Of the same length, as the time and size of a file do not say that it is the same.
    file_put_contents("$root/One.php", '<?php class Six {}');
    unlink("$root/Two.php");

    expect($read('One.php'))->toBe([['Six']])
        ->and((string) file_get_contents("$root/one.cache"))->toContain('One.php')->not->toContain('Two.php')
        ->and(fn () => $read('Two.php'))->toThrow(UnreadableFile::class);
});

it('takes a store that it cannot use as empty', function (string $contents) {
    $root = folderWith(['One.php' => '<?php class One {}', 'one.cache' => $contents]);

    expect(classesDeclaredIn(new ParsedFileCache(Store: new ParsedFileStore("$root/one.cache"))->read("$root/One.php")))->toBe(['One']);
})->with([
    'cut short' => ['a:2:{i:0;s:3:"on'],
    'of another version' => [serialize(['another', []])],
    'of another kind' => [serialize('text')],
    'of a shape that the class refuses' => ['O:28:"Zerotoprod\Ratify\ParsedFile":1:{s:12:"declarations";i:1;}'],
]);

it('makes no object but its own', function () {
    $root = folderWith(['one.cache' => serialize([new ArrayObject, []])]);

    expect(new ParsedFileStore("$root/one.cache")->find('/one.php', 'hash'))->toBeNull();
});

it('goes on without a store that it cannot write', function () {
    $root = folderWith(['One.php' => '<?php class One {}', 'file' => '', 'taken.cache/in' => '']);

    foreach (["$root/file/one.cache", "$root/taken.cache"] as $file) {
        $Store = new ParsedFileStore($file);

        expect(classesDeclaredIn(new ParsedFileCache(Store: $Store)->read("$root/One.php")))->toBe(['One']);
        $Store->save();
    }

    expect(glob("$root/taken.cache.*"))->toBeEmpty();
});

it('is where the variable says, or off', function () {
    $folder = folderWith(['keep' => '']);
    $root = folderWith(['src/One.php' => '<?php namespace Acme; class One {}']);
    $classes = fn (): array => array_map(fn (Subject $Subject): ?string => $Subject->class, new Ratify($root, [new Anything], ['Acme' => 'src'])->Subjects->all());

    expect(withCacheIn($folder, $classes))->toBe(['Acme\One'])
        ->and(glob("$folder/ratify-parsed-*.cache"))->toHaveCount(1)
        ->and(withCacheIn($folder, $classes))->toBe(['Acme\One'])
        ->and(withCacheIn('OFF', fn (): ?ParsedFileStore => ParsedFileStore::for($root)))->toBeNull()
        ->and(withCacheIn('', fn (): ?ParsedFileStore => ParsedFileStore::for($root)))->toEqual(new ParsedFileStore(sys_get_temp_dir().'/ratify-parsed-'.hash('xxh128', $root).'.cache'));
});

it('reads of a dependency only what it declares, and the whole when that is asked', function () {
    $code = '<?php namespace Acme; class One extends Base { public function run(?Two $Two): Two|null { return new class extends Three {}; } } function help() {}';
    $file = folderWith(['One.php' => $code]).'/One.php';
    $Store = new ParsedFileStore("$file.cache");
    $Cache = new ParsedFileCache(Store: $Store);
    $Declared = $Cache->declarations($file);
    $Whole = new ParserReader()->readFile($file);

    expect($Declared->isWhole)->toBeFalse()
        ->and($Declared->uses)->toBeEmpty()
        ->and($Declared->functions)->toBe(['Acme\help'])
        ->and($Declared->declarations)->toEqual([$Whole->declarations[0]])
        ->and($Cache->declarations($file))->toBe($Declared)
        ->and(new ParsedFileCache(Store: $Store)->declarations($file))->toBe($Declared)
        ->and(new ParsedFileCache(Store: $Store)->read($file))->toEqual($Whole)
        ->and($Cache->read($file))->toEqual($Whole)
        ->and($Cache->declarations($file)->isWhole)->toBeTrue();
});

it('finds a parent that a method of a dependency declares', function () {
    $root = folderWith([
        'src/One.php' => '<?php namespace Acme; class One extends \Hidden {}',
        'vendor/lib/Hidden.php' => '<?php class Library { public function declare(): void { class Hidden extends Library {} } }',
        'vendor/composer/autoload_psr4.php' => '<?php return [];',
    ]);
    file_put_contents("$root/vendor/composer/autoload_classmap.php", '<?php return '.var_export(['Hidden' => "$root/vendor/lib/Hidden.php", 'Library' => "$root/vendor/lib/Hidden.php"], true).';');

    expect(new Ratify($root, [new Anything], ['Acme' => 'src'])->Subjects->of('Acme\One')?->parents())->toBe(['Hidden', 'Library']);
});
