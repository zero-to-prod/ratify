<?php

use Deptrac\Deptrac\Contract\Config\DeptracConfig;
use Tests\Interop\Cases;
use Tests\Interop\Deptrac\Layers;
use Tests\Interop\Project;
use Zerotoprod\Ratify\Expectations\MayNotUse;
use Zerotoprod\Ratify\ExternalTool;

it('has Deptrac refuse all that breaks what is asked, and nothing else', function () {
    $Project = new Project("new ExternalTool('deptrac', \\Tests\\Interop\\Deptrac\\Layers::checks, ['src'])", Layers::class.'::checks');
    // In PHP, so that it is made on each run and cannot be out of date.
    $Project->write('deptrac.php', "<?php\n\nreturn static function (\\Deptrac\\Deptrac\\Contract\\Config\\DeptracConfig \$Config, \\Symfony\\Component\\DependencyInjection\\Loader\\Configurator\\ContainerConfigurator \$Container): void {\n    \$Container->services()->set(\\Tests\\Interop\\Deptrac\\OnlyUses::class)->tag('kernel.event_subscriber');\n    \\Tests\\Interop\\Deptrac\\Layers::configure(\$Config, \\Zerotoprod\\Ratify\\Ratify::load(__DIR__.'/ratify.php'), __DIR__.'/deptrac.cache');\n};\n");
    [, $out, $err] = $Project->run('deptrac', ['analyse', '--config-file=deptrac.php', '--formatter=json', '--no-progress', '--no-cache']);
    $json = json_decode($out, true);
    assert(is_array($json) && is_array($json['files']), $out.$err);

    // That a class is in several layers is a warning, and is meant.
    $refused = array_filter($json['files'], fn (mixed $its): bool => is_array($its) && is_array($its['messages']) && in_array('error', array_column($its['messages'], 'type'), true));

    expect($Project->paths(array_map(strval(...), array_keys($refused))))->toBe(Cases::broken(Layers::checks));
});

it('does not make a configuration of what cannot be said', function () {
    $tool = new ExternalTool('deptrac', Layers::checks, ['src']);
    $Ratify = Cases::ratify(folderWith(Cases::lost), [$tool], [], [Cases::undecided(new MayNotUse('Interop\Support'))]);

    expect(fn () => Layers::configure(new DeptracConfig, $Ratify, 'deptrac.cache'))->toThrow(LogicException::class, 'src/Undecided/Lost.php: undecided: ');
});
