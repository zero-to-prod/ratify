<?php

use PhpParser\Node\Expr\Clone_;
use Tests\Fixtures\Anything;
use Zerotoprod\Ratify\FilePath;
use Zerotoprod\Ratify\Ratify;
use Zerotoprod\Ratify\UnreadableFile;
use Zerotoprod\Ratify\UseSite;

it('indexes uses of the configured namespaces and extra folders outside the root', function () {
    $base = sys_get_temp_dir().'/UseIndex'.bin2hex(random_bytes(6));
    mkdir("$base/project/src", 0777, true);
    mkdir("$base/other/src", 0777, true);
    file_put_contents("$base/project/src/One.php", '<?php namespace Acme; class One { public function run(): void { new \\DateTime(); } }');
    file_put_contents("$base/project/src/helpers.php", "<?php function helper(): void { strlen('one'); }");
    file_put_contents("$base/other/src/Extra.php", '<?php namespace Other; class Extra { public function go(): void { new \\DateTimeImmutable(); clone $this; } }');
    $root = (string) realpath("$base/project");
    $extra = (string) realpath("$base/other/src");
    $Ratify = new Ratify($root, [new Anything], ['Acme' => 'src']);
    $Index = $Ratify->useIndex([$extra]);
    $one = $Index->usesInFile('src/One.php');

    expect($Index->uses())->not->toBeEmpty()
        ->and(array_column($Index->uses(), 'name'))->toContain('DateTime', 'DateTimeImmutable')
        ->and($Index->paths())->toContain('src/One.php', 'src/helpers.php', "$extra/Extra.php")
        ->and($Index->paths())->toHaveCount(3)
        ->and($Index->usesInFile("$root/src/One.php"))->toEqual($one)
        ->and($Index->usesInFile('src/One.php'))->toEqual($Ratify->useIndex([$extra])->usesInFile('src/One.php'))
        ->and($Ratify->useIndex([$extra]))->toBe($Index)
        ->and($Index->usesInFile('src/Missing.php'))->toBeEmpty();

    $thisOne = array_values(array_filter($one, fn (UseSite $Use): bool => $Use->name === 'DateTime'))[0] ?? null;

    expect($thisOne)->not->toBeNull()
        ->and($thisOne?->path)->toBe('src/One.php')
        ->and($thisOne?->line)->toBe(1)
        ->and($thisOne?->endLine)->toBe(1)
        ->and($thisOne?->owner)->toBe('Acme\One')
        ->and($thisOne?->namespace)->toBe('Acme')
        ->and($thisOne?->node)->toBeNull();

    $helper = $Index->usesInFile('src/helpers.php');
    $extraUses = $Index->usesInFile("$extra/Extra.php");

    expect(array_column($helper, 'owner'))->toContain('helper')
        ->and(array_column($helper, 'namespace'))->toContain(null)
        ->and(array_column($extraUses, 'owner'))->toContain('Other\Extra')
        ->and(array_column($extraUses, 'namespace'))->toContain('Other')
        ->and(array_column($extraUses, 'name'))->toContain('DateTimeImmutable');

    $cloneSite = array_values(array_filter($extraUses, fn (UseSite $Use): bool => $Use->node === Clone_::class))[0] ?? null;

    expect($cloneSite?->name)->toBe('clone')
        ->and($cloneSite?->owner)->toBe('Other\Extra')
        ->and($cloneSite?->line)->toBe(1)
        ->and($cloneSite?->endLine)->toBe(1);
});

it('indexes relative extra folders, single files, and files that declare no class', function () {
    $base = sys_get_temp_dir().'/UseIndexRel'.bin2hex(random_bytes(6));
    mkdir("$base/project/src", 0777, true);
    mkdir("$base/other/src", 0777, true);
    file_put_contents("$base/project/src/One.php", '<?php namespace Acme; class One { public function run(): void { self::class; } }');
    file_put_contents("$base/other/src/Extra.php", '<?php namespace Other; function extra(): void { new \\DateTimeImmutable(); }');
    $root = (string) realpath("$base/project");
    $extra = (string) realpath("$base/other/src");
    $Ratify = new Ratify($root, [new Anything], ['Acme' => 'src']);

    expect($Ratify->useIndex(['../other/src'])->paths())->toContain("$extra/Extra.php", 'src/One.php')
        ->and($Ratify->useIndex(['../other/src'])->usesInFile('../other/src/Extra.php'))->not->toBeEmpty()
        ->and($Ratify->useIndex(["$extra/Extra.php"])->usesInFile("$extra/Extra.php"))->not->toBeEmpty()
        ->and($Ratify->useIndex([$extra])->usesInFile("$extra/Extra.php"))->not->toBeEmpty();
});

it('keeps one snapshot for a scope and a new definition sees what changed', function () {
    $root = folderWith(['src/One.php' => '<?php namespace Acme; class One {}']);
    $extra = folderWith(['Extra.php' => '<?php namespace Other; class Extra {}']);
    $Ratify = new Ratify($root, [new Anything], ['Acme' => 'src']);
    $first = $Ratify->useIndex([$extra]);

    file_put_contents("$extra/New.php", '<?php namespace Other; class NewOne { public function go(): void { new \\DateTime(); } }');
    $again = $Ratify->useIndex([$extra]);

    expect($again)->toBe($first)
        ->and($again->paths())->not->toContain("$extra/New.php")
        ->and((new Ratify($root, [new Anything], ['Acme' => 'src']))->useIndex([$extra])->paths())->toContain("$extra/New.php");

    file_put_contents("$root/src/Two.php", '<?php namespace Acme; class Two {}');
    $snapshot = $Ratify->useIndex();

    expect($snapshot->paths())->toBe(['src/One.php'])
        ->and($Ratify->useIndex()->paths())->toBe(['src/One.php'])
        ->and((new Ratify($root, [new Anything], ['Acme' => 'src']))->useIndex()->paths())->toBe(['src/One.php', 'src/Two.php']);
});

it('shares one parse between the subjects and the index, even after the file moves', function () {
    $root = folderWith(['src/One.php' => '<?php namespace Acme; class One { public function run(): void { new \\DateTime(); } }']);
    $Ratify = new Ratify($root, [new Anything], ['Acme' => 'src']);

    expect($Ratify->Subjects->all()[0]->class)->toBe('Acme\One');
    unlink("$root/src/One.php");

    expect($Ratify->useIndex()->paths())->toBe(['src/One.php'])
        ->and(array_column($Ratify->useIndex()->usesInFile('src/One.php'), 'name'))->toContain('DateTime');

    $other = folderWith(['src/One.php' => '<?php namespace Acme; class One {}']);
    $Other = new Ratify($other, [new Anything], ['Acme' => 'src']);
    $Other->useIndex();
    unlink("$other/src/One.php");

    expect($Other->Subjects->all()[0]->class)->toBe('Acme\One');
});

it('refuses extra paths that are not there, and handles source roots that are files or missing', function () {
    $root = folderWith(['src/One.php' => '<?php namespace Acme; class One {}']);
    $Ratify = new Ratify($root, [new Anything], ['Acme' => 'src']);

    expect(fn () => $Ratify->useIndex(['/nowhere.php']))->toThrow(UnreadableFile::class, '/nowhere.php cannot be read.');

    $FileRoot = new Ratify($root, [new Anything], ['Acme' => 'src/One.php']);

    expect($FileRoot->useIndex()->paths())->toBe(['src/One.php']);

    $MissingRoot = new Ratify($root, [new Anything], ['Acme' => 'src', 'Gone' => 'missing']);

    expect($MissingRoot->useIndex()->paths())->toBe(['src/One.php']);
});

it('normalizes file paths', function () {
    expect(FilePath::absolute('/a/./b/../c//d.php'))->toBe('/a/c/d.php')
        ->and(FilePath::absolute('C:\\a\\..\\b\\c.php'))->toBe('C:/b/c.php')
        ->and(FilePath::absolute('src/../lib/One.php', '/tmp/root'))->toBe('/tmp/root/lib/One.php')
        ->and(FilePath::absolute('../up/file.php', '/tmp/root'))->toBe('/tmp/up/file.php')
        ->and(FilePath::absolute('a/../../b', '/tmp/root'))->toBe('/tmp/b')
        ->and(FilePath::absolute('.', '/tmp/root'))->toBe('/tmp/root')
        ->and(FilePath::absolute('x/../y'))->toEndWith('/y')
        ->and(FilePath::fromRoot('./src/One.php', '/tmp/root'))->toBe('src/One.php')
        ->and(FilePath::fromRoot('/tmp/root/src/One.php', '/tmp/root'))->toBe('src/One.php')
        ->and(FilePath::fromRoot('/tmp/elsewhere/One.php', '/tmp/root'))->toBe('/tmp/elsewhere/One.php');
});
