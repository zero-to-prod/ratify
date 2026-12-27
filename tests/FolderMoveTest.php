<?php

use Symfony\Component\Finder\Finder;
use Zerotoprod\Ratify\FolderMove;
use Zerotoprod\Ratify\Ratify;

/**
 * A small project in a folder of its own, with an enum that has a name of its own, as PHP cannot load one twice.
 *
 * @return array{Ratify, class-string<BackedEnum>}
 */
function projectToMove(): array
{
    $id = 'Move'.bin2hex(random_bytes(6));
    $root = sys_get_temp_dir()."/$id";
    $files = [
        'Layers.php' => "<?php\n\nnamespace $id;\n\nenum Layers: string\n{\n    case app = 'Acme';\n    case rules = 'Acme\\Rules';\n    case database = 'Acme\\Storage\\DB';\n"
            ."    case databaseRead = 'Acme\\Storage\\DB\\<Connection>\\Read';\n    case calls = 'Acme\\Integrations\\<System>\\Read';\n}\n",
        'composer.json' => '{"files": ["src/Rules/_register.php", "src/RulesOld/_register.php"]}',
        'src/Rules/OneRule.php' => "<?php\n\nnamespace Acme\\Rules;\n\nclass OneRule {}\n",
        'src/Rules/Deep/TwoRule.php' => "<?php\n\nnamespace Acme\\Rules\\Deep;\n\nclass TwoRule {}\n",
        'src/Rules/_register.php' => "<?php\n",
        'src/RulesOld/Three.php' => "<?php\n\nnamespace Acme\\RulesOld;\n\nclass Three {}\n",
        'src/Storage/DB/Pgsql/Read/FindQuery.php' => "<?php\n\nnamespace Acme\\Storage\\DB\\Pgsql\\Read;\n\nclass FindQuery {}\n",
        'src/Integrations/Google/Read/ListCall.php' => "<?php\n\nnamespace Acme\\Integrations\\Google\\Read;\n\nclass ListCall {}\n",
        'src/Integrations/Google/GoogleClient.php' => "<?php\n\nnamespace Acme\\Integrations\\Google;\n\nclass GoogleClient {}\n",
        'src/Integrations/Mail/Read/FetchCall.php' => "<?php\n\nnamespace Acme\\Integrations\\Mail\\Read;\n\nclass FetchCall {}\n",
    ];

    foreach ($files as $path => $contents) {
        is_dir(dirname("$root/$path")) || mkdir(dirname("$root/$path"), recursive: true);
        file_put_contents("$root/$path", $contents);
    }

    require_once "$root/Layers.php";
    $layers = "$id\\Layers";
    assert(is_subclass_of($layers, BackedEnum::class));

    return [new Ratify((string) realpath($root), [], ['Acme' => 'src']), $layers];
}

/** @param  class-string<BackedEnum>  $layers  of a project of its own, so that its cases cannot be written out */
function caseOf(string $layers, string $name): BackedEnum
{
    return array_column($layers::cases(), null, 'name')[$name];
}

enum Numbered: int
{
    case one = 1;
}

/** Empties the folder first, as PHP removes no other. */
function removeFolder(string $folder): void
{
    foreach (array_diff(scandir($folder) ?: [], ['.', '..']) as $name) {
        is_dir("$folder/$name") ? removeFolder("$folder/$name") : unlink("$folder/$name");
    }

    rmdir($folder);
}

/** @return list<string> the files of src/ */
function movedFiles(Ratify $Ratify): array
{
    return array_values(array_map(fn (SplFileInfo $File): string => substr($File->getPathname(), strlen("$Ratify->root/src/")), iterator_to_array(Finder::create()->files()->in("$Ratify->root/src")->sortByName())));
}

beforeEach(function () {
    [$this->Ratify, $this->layers] = projectToMove();
});

afterEach(function () {
    removeFolder($this->Ratify->root);
});

it('moves a folder with what is in it', function () {
    $root = $this->Ratify->root;
    $FolderMove = new FolderMove(caseOf($this->layers, 'rules'), to: 'Acme\Checks\Decisions', in: $this->Ratify);
    $FolderMove->move();

    expect($FolderMove->movedFolders)->toBe(['src/Rules' => 'src/Checks/Decisions'])
        ->and($FolderMove->renamedClasses)->toEqual(['Acme\Rules\OneRule' => 'Acme\Checks\Decisions\OneRule', 'Acme\Rules\Deep\TwoRule' => 'Acme\Checks\Decisions\Deep\TwoRule'])
        ->and(movedFiles($this->Ratify))->toContain('Checks/Decisions/OneRule.php', 'Checks/Decisions/Deep/TwoRule.php', 'Checks/Decisions/_register.php', 'RulesOld/Three.php')
        ->and(file_exists("$root/src/Rules"))->toBeFalse()
        ->and(file_get_contents("$root/src/Checks/Decisions/OneRule.php"))->toContain('namespace Acme\Checks\Decisions;')
        ->and(file_get_contents("$root/src/Checks/Decisions/Deep/TwoRule.php"))->toContain('namespace Acme\Checks\Decisions\Deep;')
        ->and(file_get_contents("$root/src/RulesOld/Three.php"))->toContain('namespace Acme\RulesOld;')
        ->and(file_get_contents("$root/Layers.php"))->toContain("case rules = 'Acme\Checks\Decisions';")
        ->and(file_get_contents("$root/composer.json"))->toBe('{"files": ["src/Checks/Decisions/_register.php", "src/RulesOld/_register.php"]}');
});

it('moves each folder that a name stands for, and leaves no empty one', function () {
    $root = $this->Ratify->root;
    $FolderMove = new FolderMove(caseOf($this->layers, 'calls'), to: 'Acme\Remote\<System>\Fetch', in: $this->Ratify);
    $FolderMove->move();

    expect($FolderMove->movedFolders)->toBe(['src/Integrations/Google/Read' => 'src/Remote/Google/Fetch', 'src/Integrations/Mail/Read' => 'src/Remote/Mail/Fetch'])
        ->and(file_get_contents("$root/src/Remote/Mail/Fetch/FetchCall.php"))->toContain('namespace Acme\Remote\Mail\Fetch;')
        ->and(file_get_contents("$root/Layers.php"))->toContain("case calls = 'Acme\Remote\<System>\Fetch';")
        ->and(file_exists("$root/src/Integrations/Google/GoogleClient.php"))->toBeTrue()
        ->and(file_exists("$root/src/Integrations/Mail"))->toBeFalse();
});

it('changes the cases below the folder', function () {
    $FolderMove = new FolderMove(caseOf($this->layers, 'database'), to: 'Acme\Database', in: $this->Ratify);
    $FolderMove->move();

    expect($FolderMove->renamedClasses)->toBe(['Acme\Storage\DB\Pgsql\Read\FindQuery' => 'Acme\Database\Pgsql\Read\FindQuery'])
        ->and(file_get_contents($this->Ratify->root.'/Layers.php'))
        ->toContain("case database = 'Acme\Database';", "case databaseRead = 'Acme\Database\<Connection>\Read';", "case rules = 'Acme\Rules';");
});

it('refuses what it cannot move', function (string $case, string $to, string $message) {
    expect(fn () => new FolderMove(caseOf($this->layers, $case), to: $to, in: $this->Ratify))->toThrow(InvalidArgumentException::class, $message);
})->with([
    'the whole project' => ['app', 'Acme\Decisions', 'app is all of Acme'],
    'a namespace outside the project' => ['rules', 'Apple\Decisions', 'Apple\Decisions is not in Acme'],
    'what is not a namespace' => ['rules', 'Acme\decisions', 'Acme\decisions is not a namespace'],
    'a folder that is there' => ['rules', 'Acme\RulesOld', 'src/RulesOld is there already'],
    'a folder within itself' => ['rules', 'Acme\Rules\Old', 'Acme\Rules\Old is Acme\Rules, or in it'],
    'a name that is gone' => ['calls', 'Acme\Calls', 'does not have the same <Name>s'],
    'another name' => ['calls', 'Acme\Remote\<Sytsem>\Read', 'does not have the same <Name>s'],
]);

it('finds what still has the old name', function (string $case, string $to, string $line, bool $isFound) {
    $root = $this->Ratify->root;
    file_put_contents("$root/README.md", "$line\n");

    expect(new FolderMove(caseOf($this->layers, $case), to: $to, in: $this->Ratify)->linesLeft(['README.md']))->toBe($isFound ? ["README.md:1: $line"] : []);
})->with([
    'a namespace' => ['rules', 'Acme\Decisions', 'namespace Acme\Rules\Fixtures;', true],
    'an escaped one' => ['rules', 'Acme\Decisions', '"Acme\\\\Rules"', true],
    'a path' => ['rules', 'Acme\Decisions', 'see src/Rules/OneRule.php', true],
    'a path from the folder of the project' => ['rules', 'Acme\Decisions', '- `Rules/`: Decides', true],
    'a string with one' => ['rules', 'Acme\Decisions', "'rule' => ['Rules', 'Rule']", true],
    'a string with a path that is added to another' => ['rules', 'Acme\Decisions', "require dirname(__DIR__).'/Rules/OneRule.php';", true],
    'TypeScript' => ['rules', 'Acme\Decisions', 'type A = Acme.Rules.One', true],
    'a longer name' => ['rules', 'Acme\Decisions', 'Acme\RulesOld and src/RulesOld', false],
    'another project' => ['rules', 'Acme\Decisions', 'MyAcme\Rules', false],
    'one system' => ['calls', 'Acme\Remote\<System>\Read', 'Acme\Integrations\Google\Read', true],
    'any system' => ['calls', 'Acme\Remote\<System>\Read', '`Integrations/<System>/Read/`', true],
    'a folder beside another' => ['calls', 'Acme\Remote\<System>\Read', '`Integrations/<System>/Write/`, `Read/`', true],
    'another folder of a system' => ['calls', 'Acme\Remote\<System>\Read', 'Acme\Integrations\Google\Write', false],
]);

it('finds the folder of its tests', function () {
    expect(new FolderMove(caseOf($this->layers, 'rules'), to: 'Acme\Decisions', in: $this->Ratify)->linesLeft(['tests/Unit/Rules/OneTest.php', 'tests/Unit/Rules/TwoTest.php', 'tests/Unit/OldRules/One.php']))
        ->toBe(['tests/Unit/Rules/ is named for it']);
});

it('finds only the files that name the folder', function () {
    $root = $this->Ratify->root;
    file_put_contents("$root/uses.php", "<?php\n\nuse Acme\\Rules\\OneRule;\n");
    file_put_contents("$root/other.php", "<?php\n\nuse Acme\\RulesOld\\Three;\n");
    file_put_contents("$root/README.md", 'Acme\Rules');

    expect(new FolderMove(caseOf($this->layers, 'rules'), to: 'Acme\Decisions', in: $this->Ratify)->filesToUpdate(['uses.php', 'other.php', 'README.md', 'gone.php']))->toBe(['uses.php']);
});

it('keeps a folder that still has a hidden file', function () {
    $root = $this->Ratify->root;
    touch("$root/src/Integrations/Mail/.keep");
    new FolderMove(caseOf($this->layers, 'calls'), to: 'Acme\Remote\<System>\Fetch', in: $this->Ratify)->move();

    expect(file_exists("$root/src/Integrations/Mail/.keep"))->toBeTrue();
});

it('moves the folder and not a class of the same name', function () {
    $root = $this->Ratify->root;
    file_put_contents("$root/src/Rules.php", "<?php\n\nnamespace Acme;\n\nclass Rules {}\n");

    expect(new FolderMove(caseOf($this->layers, 'rules'), to: 'Acme\Decisions', in: $this->Ratify)->movedFolders)->toBe(['src/Rules' => 'src/Decisions']);
});

it('refuses a folder that is in no source', function () {
    $Ratify = new Ratify($this->Ratify->root, [], ['Other' => 'src']);

    expect(fn () => new FolderMove(caseOf($this->layers, 'rules'), to: 'Other\Rules', in: $Ratify))->toThrow(InvalidArgumentException::class, 'Acme\Rules is in none of `namespaces`.');
});

it('refuses a case that is a number', function () {
    expect(fn () => new FolderMove(Numbered::one, to: 'Acme\Decisions', in: $this->Ratify))->toThrow(InvalidArgumentException::class, 'Numbered::one is 1, which is not a namespace.');
});
