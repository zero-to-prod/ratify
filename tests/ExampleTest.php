<?php

use Symfony\Component\Finder\Finder;
use Tests\Fixtures\ChecksClasses;

it('has no problems', function () {
    expect(problemsOf(example()))->toBeEmpty();
});

it('is what the README shows', function () {
    // There, the tools and the preset are those of the project.
    $example = str_replace('Tests\Fixtures', 'Acme\Architecture', (string) file_get_contents(__DIR__.'/Fixtures/example/ratify.php'));

    expect((string) file_get_contents(dirname(__DIR__).'/README.md'))->toContain($example);
});

it('is checked by a real analyser, which parses the classes itself', function () {
    $files = ['src/Rules/LooseRule.php' => "<?php\n\nnamespace Acme\\Rules;\n\nclass LooseRule {}\n", 'src/Handlers/Orders.php' => "<?php\n\nnamespace Acme\\Handlers;\n\nfinal class Orders implements Handler {}\n"];

    foreach (Finder::create()->files()->in(__DIR__.'/Fixtures/example') as $File) {
        $files[$File->getRelativePathname()] = $File->getContents();
    }

    $root = folderWith($files);
    $class = ChecksClasses::class;
    file_put_contents("$root/analyser.neon", "parameters:\n    level: 0\n    tmpDir: $root/cache\n    paths: [src, tests]\nservices:\n    -\n        class: $class\n        arguments: [definition: $root/ratify.php]\n        tags: [phpstan.rules.rule]\n");
    $vendor = dirname(__DIR__).'/vendor';
    exec('cd '.escapeshellarg($root).' && '.escapeshellarg(PHP_BINARY).' '.escapeshellarg("$vendor/bin/phpstan").' analyse --no-progress --debug --error-format=json --configuration=analyser.neon --autoload-file='.escapeshellarg("$vendor/autoload.php").' 2>/dev/null', $lines);
    $json = json_decode((string) array_find($lines, fn (string $line): bool => str_starts_with($line, '{"totals"')), true);
    assert(is_array($json) && is_array($json['files']));
    $found = [];

    foreach ($json['files'] as $file => $its) {
        assert(is_array($its) && is_array($its['messages']));
        $found[substr((string) $file, strlen("$root/"))] = array_column($its['messages'], 'message');
    }

    ksort($found);

    expect($found)->toBe([
        'src/Handlers/Orders.php' => ['Acme\Handlers\Orders must have suffix Handler, because: The router finds them by name. [handlers.suffix]'],
        'src/Rules/LooseRule.php' => [
            'Acme\Rules\LooseRule must be final, because: A rule is a value. [Acme\Rules.beFinal]',
            'Acme\Rules\LooseRule must be readonly, because: A rule is a value. [Acme\Rules.beReadonly]',
        ],
    ]);
});
