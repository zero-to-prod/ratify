<?php

use Tests\Interop\Cases;
use Tests\Interop\Code;
use Tests\Interop\Mago\Guard;
use Tests\Interop\Project;
use Zerotoprod\Ratify\Expectations\BeFinal;
use Zerotoprod\Ratify\ExternalTool;

/**
 * @param  list<string>  $arguments
 * @return array<string, list<string>> the messages, by file
 */
function mago(Project $Project, array $arguments, string $code = ''): array
{
    [, $out, $err] = $Project->run('mago', [...$arguments, '--reporting-format=json']);
    $json = json_decode($out, true);
    assert(is_array($json) && is_array($json['issues']), $out.$err);
    $found = [];

    foreach ($json['issues'] as $issue) {
        assert(is_array($issue) && is_array($issue['annotations']));

        if (str_contains((string) json_encode($issue['code'] ?? ''), $code)) {
            /** @var array{span: array{file_id: array{name: string}}} $annotation */
            $annotation = $issue['annotations'][0];
            $message = $issue['message'];
            $found[$Project->paths([$annotation['span']['file_id']['name']])[0]][] = is_string($message) ? $message : '';
        }
    }

    ksort($found);

    return $found;
}

it('has Mago guard refuse all that breaks what is asked, by the JSON alone', function () {
    $Project = new Project("new ExternalTool('mago', \\Tests\\Interop\\Mago\\Guard::checks, ['src'])", Guard::class.'::checks');
    [$code, $out, $err] = $Project->run(Project::repository().'/bin/ratify', ['--show']);
    expect([$code, $err])->toBe([0, '']);
    /** @var array{checks: array<string, array<string, list<array{rule: string, must: array<string, mixed>, message: string, tools: list<string>}>>>, undecided: array<string, array<string, list<array{rule: string, message: string, tools: list<string>}>>>} $json */
    $json = json_decode($out, true);
    $Project->write('mago.toml', Guard::toml($json, 'mago'));

    expect(array_keys(mago($Project, ['guard'])))->toBe(Cases::broken(Guard::checks));
});

it('reports in the analyzer of Mago all that breaks what is asked, and nothing else', function () {
    $Project = new Project("new ExternalTool('mago', \\Tests\\Interop\\Code::checks, ['src'])", Code::class.'::checks', Cases::lost, ', [Cases::undecided(new \Zerotoprod\Ratify\Expectations\BeFinal)]');
    $command = json_encode([PHP_BINARY, Project::repository().'/tests/Interop/Mago/worker.php', "$Project->root/ratify.php"], JSON_UNESCAPED_SLASHES);
    $Project->write('mago.toml', "php-version = \"8.4.0\"\n\n[source]\npaths = [\"src\"]\n\n[extension-hosts.ratify]\ncommand = $command\nworkers = 1\n");

    expect(array_keys(mago($Project, ['analyze'], 'ratify')))->toBe(Cases::withLost(Cases::broken(Code::checks)));
});

it('cannot tell Mago guard what one class may use, so that is not said to be checked', function (string $from, array $found) {
    $Project = new Project("new ExternalTool('mago', \\Tests\\Interop\\Mago\\Guard::checks, ['src'])", '[]');
    $Project->write('mago.toml', "php-version = \"8.4.0\"\n\n[source]\npaths = [\"src\"]\n\n[[guard.perimeter.restrictions]]\ndependency = \"Interop\\\\Support\\\\Bound\"\ndeny-from = [".json_encode($from)."]\n");

    expect(array_keys(mago($Project, ['guard'])))->toBe($found);
})->with([
    // Not refused, although it is broken there. Should Mago take a class one day, this fails, and the guard can do more.
    'a class' => ['Interop\UseOnly\Reaches', []],
    'a namespace' => ['Interop\UseOnly', ['src/UseOnly/Reaches.php', 'src/UseOnly/ReachesContract.php', 'src/UseOnly/ReachesEnum.php', 'src/UseOnly/ReachesTrait.php']],
]);

it('does not make a configuration for Mago guard of what cannot be said', function () {
    $Ratify = Cases::ratify(folderWith(Cases::lost), [new ExternalTool('mago', Guard::checks, ['src'])], [], [Cases::undecided(new BeFinal)]);
    /** @var array{checks: array<string, array<string, list<array{rule: string, must: array<string, mixed>, message: string, tools: list<string>}>>>, undecided: array<string, array<string, list<array{rule: string, message: string, tools: list<string>}>>>} $json */
    $json = json_decode((string) json_encode($Ratify), true);

    expect(fn () => Guard::toml($json, 'mago'))->toThrow(LogicException::class, 'src/Undecided/Lost.php: undecided: ')
        ->and(Guard::toml($json, 'other'))->not->toContain('guard.structural');
});
