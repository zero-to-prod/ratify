<?php

use PhpCsFixer\Fixer\ArrayNotation\ArraySyntaxFixer;
use Tests\Interop\Cases;
use Tests\Interop\Format\Style;
use Tests\Interop\Project;
use Zerotoprod\Ratify\Exemption;
use Zerotoprod\Ratify\Ratify;

it('has a formatter leave what is exempt, and format the rest', function (string $name, string $arguments, string $rule) {
    $old = 'final class %s { public function run(): array { return array(1); } }';
    $files = [
        'src/Style/Current.php' => Cases::php('Interop\Style', sprintf($old, 'Current')),
        'src/Style/Legacy.php' => Cases::php('Interop\Style', sprintf($old, 'Legacy')),
        'src/Generated/Map.php' => Cases::php('Interop\Generated', sprintf($old, 'Map')),
    ];
    $Project = new Project("new \\Tests\\Interop\\Format\\Style('$name')", '[]', $files, more: ", [new \\Zerotoprod\\Ratify\\Exemption('$rule', in: ['Interop\\Style\\Legacy', 'src/Generated'], because: 'It is old.')]");

    foreach (Ratify::load("$Project->root/ratify.php")->files() as $path => $contents) {
        $Project->write($path, $contents);
    }

    $Project->run($name, explode(' ', $arguments));

    expect(array_keys(array_filter($files, fn (string $contents, string $path): bool => $Project->read($path) !== $contents, ARRAY_FILTER_USE_BOTH)))->toBe(['src/Style/Current.php']);
})->with([
    'pint' => ['pint', '--no-cache', 'pint'],
    'mago' => ['mago', 'format', 'mago'],
    'ecs' => ['ecs', 'check --fix --no-progress-bar', ArraySyntaxFixer::class],
]);

it('refuses to have one rule off of a formatter that can only pass over a file', function (string $name) {
    expect(mistakesOf(fn () => Cases::ratify(project(), [new Style($name)], [], [new Exemption('array_syntax', in: 'src/Rules', because: 'It is old.')])))
        ->toHaveCount(1);
})->with(['pint', 'mago']);
