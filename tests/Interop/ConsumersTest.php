<?php

use Tests\Interop\Project;
use Zerotoprod\Ratify\Expectations\HasSuffix;
use Zerotoprod\Ratify\Expectations\IsFinal;

/** @return array{int, string, string} */
function command(Project $Project, string ...$arguments): array
{
    return $Project->run(Project::repository().'/bin/ratify', array_values($arguments));
}

it('tells CI by its exit code that a definition has problems, or is weaker', function () {
    $tool = "new ExternalTool('checker', \\Tests\\Interop\\Code::checks, ['src'])";
    $Project = new Project($tool, '[\\'.IsFinal::class.'::class, \\'.HasSuffix::class.'::class]');
    [$code, $before] = command($Project, '--show');
    $Project->write('before.json', $before);

    expect($code)->toBe(0)
        ->and(command($Project, '--test')[0])->toBe(0)
        ->and(command($Project, '--baseline=before.json')[0])->toBe(0);

    $Project->write('ratify.php', Project::definition($tool, '[\\'.IsFinal::class.'::class]'));
    [$code, $said] = command($Project, '--baseline=before.json');

    expect($code)->toBe(1)
        ->and($said)->toContain('Interop\HasSuffix\One > hasSuffix in src/HasSuffix/One.php is gone');

    // The tool no longer looks where it is asked.
    $Project->write('ratify.php', Project::definition(str_replace("['src']", "['lib']", $tool), '[\\'.IsFinal::class.'::class]'));

    expect(command($Project, '--test'))->toBe([1, "  unreached: Interop\\IsFinal.isFinal is asked where no tool that checks it looks, such as src/IsFinal/Open.php.\n\n  FAIL  1 problem\n", '']);
});

it('tells an agent or an editor what the file at hand is asked, why, and who checks and fixes it', function () {
    $Project = new Project("new ExternalTool('checker', \\Tests\\Interop\\Code::checks, ['src']), new Fixes('fixer', [\\".IsFinal::class.'::class])', '[\\'.IsFinal::class.'::class]');
    /** @var array{asked: array<string, array<string, mixed>>} $json */
    $json = json_decode(command($Project, '--show')[1], true);

    expect($json['asked']['src/IsFinal/Open.php'])->toBe(['Interop\IsFinal\Open' => [
        ['rule' => 'Interop\IsFinal.isFinal', 'expect' => ['isFinal' => true], 'because' => 'IsFinal.', 'message' => 'Interop\IsFinal.isFinal: IsFinal.', 'line' => 5, 'fix' => true, 'tools' => ['checker'], 'fixers' => ['fixer']],
    ]]);
});
