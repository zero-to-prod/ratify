<?php

use Tests\Interop\Cases;
use Tests\Interop\Code;
use Tests\Interop\Project;
use Tests\Interop\Rector\Fix;
use Zerotoprod\Ratify\Expectations\IsFinal;
use Zerotoprod\Ratify\ExternalTool;
use Zerotoprod\Ratify\Ratify;
use Zerotoprod\Ratify\Subject;

const rectorTools = "new Fixes('rector', \\Tests\\Interop\\Rector\\Fix::fixes), new ExternalTool('checker', \\Tests\\Interop\\Code::checks, ['src'])";

/** @return list<string> the files that Rector changes */
function rector(Project $Project): array
{
    // Without workers, as Rector loses them now and then, whatever it is run on.
    $Project->write('rector.php', "<?php\n\nreturn \\Rector\\Config\\RectorConfig::configure()->withPaths([__DIR__.'/src'])->withoutParallel()->withCache(__DIR__.'/cache', \\Rector\\Caching\\ValueObject\\Storage\\FileCacheStorage::class)\n    ->withConfiguredRule(\\Tests\\Interop\\Rector\\Fix::class, \\Tests\\Interop\\Rector\\Fix::configurationOf(__DIR__.'/ratify.php'));\n");
    [, $out, $err] = $Project->run('rector', ['process', '--config=rector.php', '--output-format=json', '--no-progress-bar']);
    $json = json_decode($out, true);
    assert(is_array($json) && is_array($json['totals']), $out.$err);
    expect($json['errors'] ?? [])->toBe([]);

    return $Project->paths(is_array($json['changed_files'] ?? null) ? array_filter($json['changed_files'], is_string(...)) : []);
}

it('has Rector change all that breaks what is asked to what keeps it, and nothing else', function () {
    $Project = new Project(rectorTools, Fix::class.'::fixes');

    expect(rector($Project))->toBe(Cases::broken(Fix::fixes));

    $Ratify = Ratify::load("$Project->root/ratify.php");
    $broken = [];

    foreach ($Ratify->checks($Ratify->tool(ExternalTool::class))->bounds as $Bound) {
        foreach (Code::parse($Project->read($Bound->Subject->path)) as $Node) {
            $Bound->Subject->class === (string) $Node->namespacedName && Code::isBroken($Bound, $Node) && $broken[] = $Bound->Subject->path;
        }
    }

    expect($broken)->toBeEmpty();
});

it('has Rector leave what may not be fixed, or not safely, for a tool that checks', function () {
    $final = '[\\'.IsFinal::class.'::class]';
    $files = [
        'src/IsFinal/Parent_.php' => Cases::php('Interop\IsFinal', 'class Parent_ {}'),
        'src/IsFinal/Child.php' => Cases::php('Interop\IsFinal', 'final class Child extends Parent_ {}'),
        'src/IsFinal/Idea.php' => Cases::php('Interop\IsFinal', 'abstract class Idea {}'),
    ];
    $Project = new Project(rectorTools, $final, $files, more: ', fix: false');

    expect(rector($Project))->toBeEmpty();

    // Another definition, on files that Rector has kept its results of.
    $Project->write('ratify.php', Project::definition(rectorTools, $final));

    expect(rector($Project))->toBe(['src/IsFinal/Open.php']);

    $Ratify = Ratify::load("$Project->root/ratify.php");
    $Parent = new Subject('src/IsFinal/Parent_.php', 'Interop\IsFinal\Parent_', $Ratify->Subjects->of('Interop\IsFinal\Parent_')?->kind);

    // It is still asked, and still broken.
    expect($Ratify->checksFor($Ratify->tool(ExternalTool::class), $Parent)->bounds)->toHaveCount(1);
});
