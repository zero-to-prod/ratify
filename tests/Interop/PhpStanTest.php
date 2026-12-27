<?php

use Tests\Interop\Cases;
use Tests\Interop\Code;
use Tests\Interop\PhpStan\Asked;
use Tests\Interop\PhpStan\Fingerprint;
use Tests\Interop\PhpStan\UsedElsewhere;
use Tests\Interop\PhpStan\Uses;
use Tests\Interop\Project;
use Zerotoprod\Ratify\Expectations\BeFinal;
use Zerotoprod\Ratify\Expectations\BeUsedOnlyBy;

/** @return list<string> the files that PHPStan reports */
function stan(Project $Project): array
{
    $services = '';

    foreach ([Asked::class => 'phpstan.rules.rule', UsedElsewhere::class => 'phpstan.rules.rule', Uses::class => 'phpstan.collector', Fingerprint::class => 'phpstan.resultCacheValueExtension'] as $class => $tag) {
        $arguments = in_array($class, [Asked::class, UsedElsewhere::class], true) ? "\n        arguments: [definition: $Project->root/ratify.php]" : '';
        $services .= "    -\n        class: $class$arguments\n        tags: [$tag]\n";
    }

    $Project->write('phpstan.neon', "parameters:\n    customRulesetUsed: true\n    tmpDir: $Project->root/cache\n    paths: [src]\nservices:\n$services");
    [, $out, $err] = $Project->run('phpstan', ['analyse', '--no-progress', '--error-format=json', '--memory-limit=1G', '--configuration=phpstan.neon', '--autoload-file='.Project::repository().'/vendor/autoload.php']);
    $json = json_decode($out, true);
    assert(is_array($json) && is_array($json['files']), $out.$err);
    expect($json['errors'])->toBe([]);

    return $Project->paths(array_map(strval(...), array_keys($json['files'])));
}

it('reports in PHPStan all that breaks what is asked, and nothing else', function () {
    $Project = new Project("new ExternalTool('phpstan', [...\\Tests\\Interop\\Code::checks, \\".BeUsedOnlyBy::class."::class], ['src'])", '[...\Tests\Interop\Code::checks, \\'.BeUsedOnlyBy::class.'::class]', Cases::lost, ', [Cases::undecided(new \Zerotoprod\Ratify\Expectations\BeFinal)]');

    expect(stan($Project))->toBe(Cases::withLost(Cases::broken([...Code::checks, BeUsedOnlyBy::class])));
});

it('has PHPStan look again when the definition is another, and keep its results when it is not', function () {
    $final = '[\\'.BeFinal::class.'::class]';
    $tool = "new ExternalTool('phpstan', \\Tests\\Interop\\Code::checks, ['src'])";
    $Project = new Project($tool, '[]');

    expect(stan($Project))->toBeEmpty();

    $Project->write('ratify.php', Project::definition($tool, $final));

    expect(stan($Project))->toBe(['src/BeFinal/Open.php'])
        ->and(stan($Project))->toBe(['src/BeFinal/Open.php']);

    $Project->write('ratify.php', Project::definition($tool, '[]'));

    expect(stan($Project))->toBeEmpty();
});
