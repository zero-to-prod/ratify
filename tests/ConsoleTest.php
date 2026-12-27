<?php

use Zerotoprod\Ratify\Console;

/**
 * @param  list<string>  $arguments
 * @return array{int, string, string} what it returns, prints and complains of
 */
function ratify(array $arguments, string $directory): array
{
    [$out, $err] = [fopen('php://memory', 'w+'), fopen('php://memory', 'w+')];
    assert($out !== false && $err !== false);
    $code = new Console($directory, $out, $err)->run($arguments);
    rewind($out);
    rewind($err);

    return [$code, (string) stream_get_contents($out), (string) stream_get_contents($err)];
}

/** A project whose definition holds its one class to be final, and has more when told to. */
function consoleProject(string $more = ''): string
{
    $define = fn (string $define): string => "<?php\n\nnamespace Zerotoprod\\Ratify;\n\nuse Tests\\Fixtures\\Anything;\nuse Tests\\Fixtures\\Formatter;\n\nreturn new Ratify(__DIR__, [$define], ['Acme' => 'src']);\n";

    return folderWith([
        'src/One.php' => "<?php\n\nnamespace Acme;\n\nclass One {}\n",
        'src/helpers.php' => "<?php\n",
        'lib/Two.php' => "<?php\n",
        'ratify.php' => $define("new Anything, new ClassesIn('Acme', must: new Expectations\\BeFinal), $more"),
        'loose.php' => $define('new Anything'),
        'none.php' => $define(''),
    ]);
}

const missing = "new ClassesIn('Acme\\Later', must: new Expectations\\BeFinal)";

/** @param  list<string>  $arguments */
function gitIn(string $root, array $arguments): void
{
    exec('git -C '.escapeshellarg($root).' -c user.name=a -c user.email=a@example.com -c commit.gpgsign=false '.implode(' ', array_map(escapeshellarg(...), $arguments)).' 2>&1', $lines, $code);
    $code === 0 || throw new RuntimeException(implode("\n", $lines));
}

it('writes what the tools want written, and says that no code was checked', function () {
    $root = consoleProject('new Formatter');

    expect(ratify([], $root))->toBe([0, "  wrote formatter.json\n\n  PASS  The definition has no problems. Code is checked by: anything\n", ''])
        ->and(file_get_contents("$root/formatter.json"))->toBe('[]')
        // It is up to date now.
        ->and(ratify([], $root))->toBe([0, "  PASS  The definition has no problems. Code is checked by: anything\n", ''])
        ->and(ratify(['--config=none.php'], $root)[1])->toBe("  PASS  The definition has no problems. Nothing checks the code.\n");
});

it('lists the problems, and fails', function () {
    $root = consoleProject('new Formatter(path: "deep/formatter.json"), '.missing);

    expect(ratify([], $root))->toBe([1, "  wrote deep/formatter.json\n  missingFolder: There is no folder Acme\\Later, which has a ClassesIn.\n\n  FAIL  1 problem, 1 file written\n", ''])
        ->and("$root/deep/formatter.json")->toBeFile();
});

it('writes nothing in a test, and fails when a file is not up to date', function () {
    $root = consoleProject('new Formatter');

    expect(ratify(['--test'], $root))->toBe([1, "  not up to date formatter.json\n\n  FAIL  1 file not up to date\n", ''])
        ->and("$root/formatter.json")->not->toBeFile()
        // To repair writes it, and fails for that.
        ->and(ratify(['--repair'], $root))->toBe([1, "  wrote formatter.json\n\n  FAIL  1 file written\n", ''])
        ->and(ratify(['--repair'], $root)[0])->toBe(0)
        ->and(ratify(['--test'], $root)[0])->toBe(0);
});

it('lists what is asked of a path, and still all the problems', function () {
    $root = consoleProject("new Formatter, new EveryClass(new Selectors\\Not(new Selectors\\In('Acme')), must: new Expectations\\UseOnly, because: 'So.', name: 'files.free'), new EveryClass(new Selectors\\Implementing('Acme\\H'), must: new Expectations\\BeFinal, because: 'So.', name: 'handlers', mayMatchNothing: true)");
    file_put_contents("$root/src/Three.php", '<?php namespace Acme; class Three extends \Gone {} return new class {};');

    expect(ratify(['src/One.php'], $root))->toBe([1, "src/One.php  Acme\\One\n  beFinal  Acme.beFinal  anything\n\n  undecided: Whether handlers is asked of Acme\\Three cannot be said. Acme\\Three in src/Three.php has ancestors that were not found: Gone.\n\n  FAIL  1 problem\n", ''])
        ->and(ratify(["$root/src"], $root)[1])->toContain(
            "src/Three.php  Acme\\Three\n  beFinal    Acme.beFinal  anything\n  undecided  handlers      Acme\\Three in src/Three.php has ancestors that were not found: Gone.\nsrc/Three.php  @1\n  useOnly  files.free  anything\n",
            "src/helpers.php\n  useOnly  files.free  anything\n",
        )
        ->and(ratify(['.'], $root)[1])->toContain('src/One.php')->not->toContain('lib/Two.php')
        // It is in no source.
        ->and(ratify(['lib/Two.php'], $root)[1])->toStartWith("lib/Two.php\n  asked nothing\n")
        ->and(ratify([__FILE__], $root)[1])->toStartWith(__FILE__."\n  asked nothing\n")
        // It only lists.
        ->and("$root/formatter.json")->not->toBeFile();
});

it('lists what is asked of the files that have changed', function () {
    $root = consoleProject(missing);
    file_put_contents("$root/src/Gone.php", '<?php');
    gitIn($root, ['init', '-q', '-b', 'main']);
    gitIn($root, ['add', '.']);
    gitIn($root, ['commit', '-q', '-m', 'one']);

    // Nothing has changed, and the definition has a problem all the same.
    expect(ratify(['--dirty'], $root))->toBe([1, "  missingFolder: There is no folder Acme\\Later, which has a ClassesIn.\n\n  FAIL  1 problem\n", '']);

    gitIn($root, ['checkout', '-q', '-b', 'other']);
    file_put_contents("$root/src/Two.php", '<?php namespace Acme; class Two {}');
    gitIn($root, ['add', '.']);
    gitIn($root, ['commit', '-q', '-m', 'two']);
    file_put_contents("$root/src/One.php", '<?php namespace Acme; class One { }');
    file_put_contents("$root/src/Three é.php", '<?php namespace Acme; class Three {}');
    file_put_contents("$root/notes.md", '');
    unlink("$root/src/Gone.php");
    $listed = function (array $arguments) use ($root): array {
        // @phpstan-ignore argument.type (which are strings)
        preg_match_all('#^src/\S+#m', ratify($arguments, $root)[1], $matches);

        return $matches[0];
    };

    expect($listed(['--dirty']))->toBe(['src/One.php', 'src/Three'])
        ->and($listed(['--diff=main']))->toBe(['src/One.php', 'src/Three', 'src/Two.php'])
        ->and($listed(['--diff=main', 'src/Two.php']))->toBe(['src/Two.php'])
        ->and(ratify(['--diff=gone'], $root)[0])->toBe(2)
        ->and(ratify(['--diff=gone'], $root)[2])->toContain('Git cannot say what has changed: ')
        ->and(ratify(['--diff=--output=a'], $root)[2])->toContain('"--output=a" is not a branch.');
});

it('says when git cannot be asked', function () {
    $path = (string) getenv('PATH');
    $root = consoleProject();

    try {
        putenv('PATH=/nowhere');
        expect(ratify(['--dirty'], $root)[0])->toBe(2);
    } finally {
        putenv("PATH=$path");
    }
});

it('shows the definition', function () {
    [$code, $out] = ratify(['--show'], consoleProject());
    [, $without] = ratify(['--show', '--definition-only'], consoleProject());

    expect($code)->toBe(0)
        ->and(json_decode($out, true))->toHaveKey('checks')
        ->and($out)->toContain('"src/One.php"')
        ->and($without)->not->toContain('src/One.php')->toContain('"checks": null');
});

it('fails when something is weaker', function () {
    $root = consoleProject('new Formatter');
    file_put_contents("$root/before.json", ratify(['--show'], $root)[1]);
    file_put_contents("$root/loose.json", ratify(['--show', '--config=loose.php'], $root)[1]);

    expect(ratify(['--compare-to=before.json'], $root))->toBe([0, '', ''])
        ->and("$root/formatter.json")->not->toBeFile()
        ->and(ratify(["--compare-to=$root/before.json", "--config=$root/loose.php"], $root)[0])->toBe(1)
        ->and(ratify(['--compare-to=before.json', '--config=loose.php'], $root)[1])->toContain('Weaker:', 'Acme\One > beFinal in src/One.php is gone')
        // What is stronger is listed, and is no failure.
        ->and(ratify(['--compare-to=loose.json'], $root)[0])->toBe(0)
        ->and(ratify(['--compare-to=loose.json'], $root)[1])->toStartWith('Stronger:')
        ->and(json_decode(ratify(['--compare-to=loose.json', '--format=json'], $root)[1], true))->toMatchArray(['result' => 'pass']);
});

it('is told what has moved', function () {
    $root = consoleProject();
    file_put_contents("$root/before.json", ratify(['--show'], $root)[1]);
    mkdir("$root/other");
    rename("$root/src/One.php", "$root/src/Moved.php");
    file_put_contents("$root/src/Moved.php", "<?php\n\nnamespace Acme;\n\ninterface Moved {}\n");
    file_put_contents("$root/renames.txt", "M\tratify.php\nR090\tsrc/One.php\tsrc/Moved.php\n");

    expect(ratify(['--compare-to=before.json'], $root))->toBe([0, '', ''])
        ->and(ratify(['--compare-to=before.json', '--renames=renames.txt'], $root))->toBe([1, "Weaker:\n- Acme\\Moved > beFinal in src/Moved.php is gone, and was true\n", '']);
    exec('cd '.escapeshellarg($root).' && '.escapeshellarg(PHP_BINARY).' '.escapeshellarg(dirname(__DIR__).'/bin/ratify').' --compare-to=before.json --renames=- < renames.txt', $lines, $code);
    expect($code)->toBe(1)->and($lines[0])->toBe('Weaker:');
});

it('gives the result as JSON, and in a file', function () {
    $root = consoleProject('new Formatter, '.missing);
    $problems = [['kind' => 'missingFolder', 'about' => 'Acme\Later', 'message' => 'There is no folder Acme\Later, which has a ClassesIn.']];

    expect(json_decode(ratify(['--test', '--format=json'], $root)[1], true))->toBe(['result' => 'fail', 'notUpToDate' => ['formatter.json'], 'problems' => $problems, 'checkedBy' => ['anything']])
        ->and(ratify(['--ansi', '--output-to-file=out/result.txt'], $root)[1])->toContain("\e[")
        ->and((string) file_get_contents("$root/out/result.txt"))->toContain('  FAIL  1 problem, 1 file written')->not->toContain("\e[");

    ratify(['src/One.php', '--output-to-file=result.json', '--output-format=json'], $root);

    expect(json_decode((string) file_get_contents("$root/result.json"), true))->toBe(['result' => 'fail', 'files' => ['src/One.php' => [
        ['class' => 'Acme\One', 'line' => 5, 'checks' => [['must' => 'beFinal', 'rule' => 'Acme.beFinal', 'tools' => ['anything']]], 'undecided' => []],
    ]], 'problems' => $problems, 'checkedBy' => ['anything']]);
});

it('says when it cannot look', function (array $arguments, string $says) {
    $root = consoleProject('new Formatter');
    file_put_contents("$root/one.json", '1');
    file_put_contents("$root/before.json", '{}');
    // @phpstan-ignore argument.type (a data set has lists)
    [$code, $out, $err] = ratify($arguments, $root);

    expect([$code, $out])->toBe([2, ''])->and($err)->toContain($says)
        ->and("$root/formatter.json")->not->toBeFile();
})->with([
    'a path that is not there' => [['shwo'], 'shwo is not there.'],
    'an option that it does not have' => [['--bail'], 'The "--bail" option does not exist.'],
    'no definition' => [['--config=gone.php'], 'gone.php is not there.'],
    'nothing to compare with' => [['--compare-to=gone.json'], 'gone.json is not there.'],
    'what is no definition' => [['--compare-to=one.json'], 'one.json is not a definition.'],
    'no renames' => [['--compare-to=before.json', '--renames=gone.txt'], 'gone.txt is not there.'],
    'two at a time' => [['--test', '--repair'], 'Give one at a time: --test, --repair.'],
    'a test of a path' => [['--test', 'src'], 'Give one at a time: --test, and paths, --dirty or --diff.'],
    'renames of nothing' => [['--renames=a.txt'], '--renames says something of --compare-to, which is not given.'],
    'a format that there is not' => [['--format=xml'], '--format may be txt or json, and not "xml".'],
    'a format of what has one' => [['--show', '--format=json'], 'has no result to format'],
    'a file that cannot be written' => [['--config=loose.php', '--output-to-file=one.json/a.txt', '-q'], 'one.json/a.txt cannot be written.'],
]);

it('says nothing when it is told to', function () {
    expect(ratify(['gone', '--silent'], consoleProject()))->toBe([2, '', ''])
        ->and(ratify(['-q'], consoleProject()))->toBe([0, '', '']);
});

it('helps, and says its version', function () {
    [$code, $out] = ratify(['--help'], __DIR__);

    expect($code)->toBe(0)->and($out)->toContain('--compare-to=COMPARE-TO', '--dirty', 'It checks no code')
        ->and(ratify(['--version'], __DIR__)[1])->toStartWith('Ratify ');
});

it('is a script', function () {
    exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(dirname(__DIR__).'/bin/ratify').' --help', $lines, $code);

    expect($code)->toBe(0)->and(implode("\n", $lines))->toContain('--show');
});
