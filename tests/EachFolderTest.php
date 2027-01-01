<?php

use Zerotoprod\Ratify\ClassesIn;
use Zerotoprod\Ratify\EveryClass;
use Zerotoprod\Ratify\Except;
use Zerotoprod\Ratify\Expectations\BeFinal;
use Zerotoprod\Ratify\Expectations\HaveSuffix;
use Zerotoprod\Ratify\Selectors\Named;

/** The rule that asks of each provider of the folders of Acme\Integrations, except Assets. */
function providersRule(): EveryClass
{
    return new EveryClass(
        new Named('Acme\Providers\<System>ServiceProvider'),
        must: new BeFinal,
        because: 'So.',
        name: 'providers',
        eachFolder: 'Acme\Integrations\<System>',
        exceptFolders: 'Acme\Integrations\Assets',
    );
}

/**
 * The project of the cases: a folder with its provider, an excepted folder, and a provider that has no folder.
 *
 * @param  array<string, string>  $more  the files that a case adds
 */
function providersProject(array $more = []): string
{
    return folderWith([
        'src/Integrations/Fusion/Client.php' => '<?php namespace Acme\Integrations\Fusion; final class Client {}',
        'src/Integrations/Assets/Layout.php' => '<?php namespace Acme\Integrations\Assets; final class Layout {}',
        'src/Providers/FusionServiceProvider.php' => '<?php namespace Acme\Providers; final class FusionServiceProvider {}',
        'src/Providers/AppServiceProvider.php' => '<?php namespace Acme\Providers; class AppServiceProvider {}',
        'src/Providers/AssetsServiceProvider.php' => '<?php namespace Acme\Providers; class AssetsServiceProvider {}',
        ...$more,
    ]);
}

it('asks of the provider whose folder is there', function () {
    expect(askedOf(anything([providersRule()], providersProject()), 'Acme\Providers\FusionServiceProvider'))->toHaveKey('providers');
});

it('does not ask of a provider that has no folder', function () {
    expect(askedOf(anything([providersRule()], providersProject()), 'Acme\Providers\AppServiceProvider'))->toBeEmpty();
});

it('does not ask of a provider in an excepted folder, though its folder is there', function () {
    expect(askedOf(anything([providersRule()], providersProject()), 'Acme\Providers\AssetsServiceProvider'))->toBeEmpty();
});

it('still reports a folder that is there without its class', function () {
    $root = providersProject(['src/Integrations/Mail/Client.php' => '<?php namespace Acme\Integrations\Mail; final class Client {}']);

    expect(problemsOf(anything([providersRule()], $root)))->toBe([
        'missingClass: Acme\Providers\MailServiceProvider is not there, which providers asks of Acme\Integrations\Mail.',
    ]);
});

it('asks of the classes of every folder that is there, and of no others', function () {
    $Ratify = anything([providersRule()], providersProject([
        'src/Integrations/Mail/Client.php' => '<?php namespace Acme\Integrations\Mail; final class Client {}',
        'src/Providers/MailServiceProvider.php' => '<?php namespace Acme\Providers; final class MailServiceProvider {}',
        'src/Providers/GoneServiceProvider.php' => '<?php namespace Acme\Providers; final class GoneServiceProvider {}',
    ]));

    expect(askedOf($Ratify, 'Acme\Providers\FusionServiceProvider'))->toHaveKey('providers')
        ->and(askedOf($Ratify, 'Acme\Providers\MailServiceProvider'))->toHaveKey('providers')
        ->and(askedOf($Ratify, 'Acme\Providers\GoneServiceProvider'))->toBeEmpty();
});

it('keeps an except of a class that no eachFolder asks of as used', function () {
    $ClassesIn = new ClassesIn('Acme\Providers', must: new BeFinal, except: new Except('Acme\Providers\AppServiceProvider', because: 'So.'));
    $unused = array_filter(problemsOf(anything([providersRule(), $ClassesIn], providersProject())), fn (string $problem): bool => str_starts_with($problem, 'unusedExcept:'));

    expect($unused)->toBeEmpty();
});

it('does not take a class file in the folder of the pattern for a folder', function () {
    $root = providersProject([
        'src/Integrations/Stray.php' => '<?php namespace Acme\Integrations; final class Stray {}',
        'src/Providers/StrayServiceProvider.php' => '<?php namespace Acme\Providers; class StrayServiceProvider {}',
    ]);

    expect(askedOf(anything([providersRule()], $root), 'Acme\Providers\StrayServiceProvider'))->toBeEmpty();
});

it('asks of a class whose name differs in case from its folder, as a Named matches without regard to case', function () {
    $root = folderWith([
        'src/Integrations/fusion/Client.php' => '<?php namespace Acme\Integrations\fusion; final class Client {}',
        'src/Providers/FusionServiceProvider.php' => '<?php namespace Acme\Providers; final class FusionServiceProvider {}',
    ]);

    expect(askedOf(anything([providersRule()], $root), 'Acme\Providers\FusionServiceProvider'))->toHaveKey('providers');
});

it('reports an except that changes nothing, for a class that no eachFolder asks of', function () {
    // An interface: the ClassesIn asks nothing of it, since BeFinal is for classes. The eachFolder would ask of it, if it were not restricted.
    $root = folderWith(['src/Providers/GoneServiceProvider.php' => '<?php namespace Acme\Providers; interface GoneServiceProvider {}']);
    $providers = new EveryClass(new Named('Acme\Providers\<System>ServiceProvider'), must: new HaveSuffix('ServiceProvider'), because: 'So.', name: 'providers', eachFolder: 'Acme\Integrations\<System>');
    $ClassesIn = new ClassesIn('Acme\Providers', must: new BeFinal, except: new Except('Acme\Providers\GoneServiceProvider', because: 'So.'));

    expect(problemsOf(anything([$providers, $ClassesIn], $root)))->toContain(
        'unusedExcept: The ClassesIn of Acme\Providers excepts Acme\Providers\GoneServiceProvider, which changes nothing: what is there is asked the same without it.',
    );
});
