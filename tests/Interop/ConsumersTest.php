<?php

use Tests\Interop\Project;
use Zerotoprod\Ratify\Expectations\BeFinal;
use Zerotoprod\Ratify\Expectations\HaveSuffix;

/** @return array{int, string, string} */
function command(Project $Project, string ...$arguments): array
{
    return $Project->run(Project::repository().'/bin/ratify', array_values($arguments));
}

it('tells CI by its exit code that a definition has problems, or is weaker', function () {
    $tool = "new ExternalTool('checker', \\Tests\\Interop\\Code::checks, ['src'])";
    $Project = new Project($tool, '[\\'.BeFinal::class.'::class, \\'.HaveSuffix::class.'::class]');
    [$code, $before] = command($Project, '--show');
    $Project->write('before.json', $before);

    expect($code)->toBe(0)
        ->and(command($Project, '--test')[0])->toBe(0)
        ->and(command($Project, '--compare-to=before.json')[0])->toBe(0);

    $Project->write('ratify.php', Project::definition($tool, '[\\'.BeFinal::class.'::class]'));
    [$code, $said] = command($Project, '--compare-to=before.json');

    expect($code)->toBe(1)
        ->and($said)->toContain('Interop\HaveSuffix\One > haveSuffix in src/HaveSuffix/One.php is gone');

    // The tool no longer looks where it is asked.
    $Project->write('ratify.php', Project::definition(str_replace("['src']", "['lib']", $tool), '[\\'.BeFinal::class.'::class]'));

    expect(command($Project, '--test'))->toBe([1, "  unchecked: Interop\\BeFinal.beFinal is asked where no tool that checks it looks, such as src/BeFinal/Open.php.\n\n  FAIL  1 problem\n", '']);
});

it('tells an agent or an editor what the file at hand is asked, why, and who checks and fixes it', function () {
    $Project = new Project("new ExternalTool('checker', \\Tests\\Interop\\Code::checks, ['src']), new Fixes('fixer', [\\".BeFinal::class.'::class])', '[\\'.BeFinal::class.'::class]');
    /** @var array{checks: array<string, array<string, mixed>>} $json */
    $json = json_decode(command($Project, '--show')[1], true);

    expect($json['checks']['src/BeFinal/Open.php'])->toBe(['Interop\BeFinal\Open' => [
        ['rule' => 'Interop\BeFinal.beFinal', 'must' => ['beFinal' => true], 'because' => 'BeFinal.', 'message' => 'Interop\BeFinal\Open must be final, because: BeFinal. [Interop\BeFinal.beFinal]', 'line' => 5, 'mayAutoFix' => true, 'tools' => ['checker'], 'fixers' => ['fixer']],
    ]]);
});
