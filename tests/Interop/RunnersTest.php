<?php

use Composer\Autoload\ClassLoader;
use Pest\Arch\Repositories\ObjectsRepository;
use PHPUnit\Framework\AssertionFailedError;
use Tests\Interop\Cases;
use Tests\Interop\Code;
use Tests\Interop\Pest\Expects;
use Tests\Interop\Project;
use Zerotoprod\Ratify\Expectations\BeUsedOnlyBy;
use Zerotoprod\Ratify\ExternalTool;
use Zerotoprod\Ratify\Ratify;

/** Pest keeps the namespaces that it has first seen, for all the tests of a process. */
function forgetClasses(): void
{
    new ReflectionProperty(ObjectsRepository::class, 'instance')->setValue(null, null);
}

it('fails in PHPUnit a test for each row that is broken, and no other', function () {
    $all = '[...\Tests\Interop\Code::checks, \\'.BeUsedOnlyBy::class.'::class]';
    $Project = new Project("new ExternalTool('phpunit', $all, ['src'])", $all, Cases::lost, ', [Cases::undecided(new \Zerotoprod\Ratify\Expectations\BeFinal)]');
    [$code, $out, $err] = $Project->run('phpunit', [
        '--no-configuration', '--bootstrap='.Project::repository().'/vendor/autoload.php', '--log-junit=junit.xml', '--do-not-cache-result', Project::repository().'/tests/Interop/PhpUnit/AskedRows.php',
    ], ['RATIFY_DEFINITION' => "$Project->root/ratify.php"]);
    $xml = simplexml_load_string($Project->read('junit.xml'));
    assert($xml !== false, $out.$err);
    $failed = [];

    foreach ($xml->xpath('//testcase[failure]') ?: [] as $case) {
        // What is asked of one class may be broken in another, and the message has where.
        preg_match_all('#\'(src/[^\']+)\'#', (string) $case->failure, $matches);
        array_push($failed, ...$matches[1]);
    }

    $Ratify = Ratify::load("$Project->root/ratify.php");

    expect($code)->toBe(1)
        ->and($xml->xpath('//testcase[error]'))->toBe([])
        ->and($Project->paths($failed))->toBe(Cases::withLost(Cases::broken([...Code::checks, BeUsedOnlyBy::class])))
        // Every row was run, and the one that all is decided.
        ->and($xml->xpath('//testcase'))->toHaveCount(count($Ratify->allChecksFor($Ratify->tool(ExternalTool::class))->requirements) + 1);
});

it('says each row in the words of Pest, which fail for what is broken and for nothing else', function () {
    $Project = new Project("new ExternalTool('pest', \\Tests\\Interop\\Pest\\Expects::checks, ['src'])", Expects::class.'::checks', [
        // A class beside a folder of its name, which Pest takes for one.
        'src/BeFinal/Sealed.php' => Cases::php('Interop\BeFinal', 'final class Sealed {}'),
        'src/BeFinal/Sealed/Below.php' => Cases::php('Interop\BeFinal\Sealed', 'class Below {}'),
    ]);
    // Pest takes the classes from what Composer loads. A tool that ran before may have a loader of its own.
    $Loader = ClassLoader::getRegisteredLoaders()[Project::repository().'/vendor'];
    $Loader->setPsr4('Interop\\', "$Project->root/src");
    forgetClasses();
    $Ratify = Ratify::load("$Project->root/ratify.php");
    $failed = [];

    foreach ($Ratify->allChecksFor($Ratify->tool(ExternalTool::class))->requirements as $Requirement) {
        try {
            Expects::that($Ratify, $Requirement);
        } catch (AssertionFailedError) {
            $failed[] = $Requirement->Subject->path;
        }
    }

    $Loader->setPsr4('Interop\\', []);
    forgetClasses();
    $expected = [...Cases::broken(Expects::checks), 'src/BeFinal/Sealed/Below.php'];
    sort($expected);

    expect($Project->paths($failed))->toBe($expected);
});

it('does not take a class that Pest has not found for one that passes', function () {
    $Project = new Project("new ExternalTool('pest', \\Tests\\Interop\\Pest\\Expects::checks, ['src'])", Expects::class.'::checks');
    $Ratify = Ratify::load("$Project->root/ratify.php");

    // Composer does not know of the project here.
    expect(fn () => Expects::that($Ratify, $Ratify->allChecksFor($Ratify->tool(ExternalTool::class))->requirements[0]))->toThrow(LogicException::class, 'is not found by Pest');
});
