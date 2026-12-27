<?php

use Tests\Interop\Cases;
use Tests\Interop\Code;
use Tests\Interop\Project;
use Tests\Interop\Psalm\Plugin;

it('reports in Psalm all that breaks what is asked, and nothing else', function () {
    $Project = new Project("new ExternalTool('psalm', \\Tests\\Interop\\Code::checks, ['src'])", Code::class.'::checks', Cases::lost, ', [Cases::undecided(new \Zerotoprod\Ratify\Expectations\IsFinal)]');
    $Project->write('psalm.xml', '<?xml version="1.0"?><psalm errorLevel="8" autoloader="'.Project::repository().'/vendor/autoload.php" cacheDirectory="cache" xmlns="https://getpsalm.org/schema/config">'
        .'<projectFiles><directory name="src"/></projectFiles><plugins><pluginClass class="'.Plugin::class."\"><definition>$Project->root/ratify.php</definition></pluginClass></plugins></psalm>");
    [, $out, $err] = $Project->run('psalm', ['--no-cache', '--output-format=json', '--no-progress', '--config=psalm.xml']);
    $json = json_decode($out, true);
    assert(is_array($json), $out.$err);
    $found = array_filter($json, fn (mixed $issue): bool => is_array($issue) && $issue['type'] === 'Broken');

    /** @var list<string> $paths */
    $paths = array_column($found, 'file_path');

    expect($Project->paths($paths))->toBe(Cases::withLost(Cases::broken(Code::checks)));
});
