<?php

use Tests\Interop\Cases;
use Tests\Interop\Code;
use Tests\Interop\Project;
use Tests\Interop\Rector\Fix;
use Zerotoprod\Ratify\Expectations\BeFinal;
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

    foreach ($Ratify->allChecksFor($Ratify->tool(ExternalTool::class))->requirements as $Requirement) {
        foreach (Code::parse($Project->read($Requirement->Subject->path)) as $Node) {
            $Requirement->Subject->class === (string) $Node->namespacedName && Code::isBroken($Requirement, $Node) && $broken[] = $Requirement->Subject->path;
        }
    }

    expect($broken)->toBeEmpty();
});

it('has Rector leave what may not be fixed, or not safely, for a tool that checks', function () {
    $final = '[\\'.BeFinal::class.'::class]';
    $files = [
        'src/BeFinal/Parent_.php' => Cases::php('Interop\BeFinal', 'class Parent_ {}'),
        'src/BeFinal/Child.php' => Cases::php('Interop\BeFinal', 'final class Child extends Parent_ {}'),
        'src/BeFinal/Idea.php' => Cases::php('Interop\BeFinal', 'abstract class Idea {}'),
    ];
    $Project = new Project(rectorTools, $final, $files, more: ', fix: false');

    expect(rector($Project))->toBeEmpty();

    // Another definition, on files that Rector has kept its results of.
    $Project->write('ratify.php', Project::definition(rectorTools, $final));

    expect(rector($Project))->toBe(['src/BeFinal/Open.php']);

    $Ratify = Ratify::load("$Project->root/ratify.php");
    $Parent = new Subject('src/BeFinal/Parent_.php', 'Interop\BeFinal\Parent_', $Ratify->Subjects->of('Interop\BeFinal\Parent_')?->kind);

    // It is still asked, and still broken.
    expect($Ratify->checksFor($Ratify->tool(ExternalTool::class), on: $Parent)->requirements)->toHaveCount(1);
});
