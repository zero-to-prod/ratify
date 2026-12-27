<?php

use Tests\Interop\Cases;
use Tests\Interop\Code;
use Tests\Interop\Project;
use Zerotoprod\Ratify\Expectations\IsFinal;

/** @return array<string, list<string>> the rules that PHP_CodeSniffer reports, by file */
function sniffed(Project $Project): array
{
    $standard = Project::repository().'/tests/Interop/Standard';
    $Project->write('phpcs.xml', '<?xml version="1.0"?><ruleset name="Project"><file>src</file><autoload>'.Project::repository()."/vendor/autoload.php</autoload><rule ref=\"$standard\"/>"
        ."<rule ref=\"Standard.Classes.Asked\"><properties><property name=\"definition\" value=\"$Project->root/ratify.php\"/></properties></rule></ruleset>");
    [, $out, $err] = $Project->run('phpcs', ['--standard=phpcs.xml', '--report=json', '--parallel=4', '-q'], first: "$standard/parser.php");
    $json = json_decode($out, true);
    assert(is_array($json) && is_array($json['files']), $out.$err);
    $found = [];

    foreach ($json['files'] as $file => $its) {
        assert(is_array($its) && is_array($its['messages']));

        if ($its['messages'] !== []) {
            $found[$Project->paths([(string) $file])[0]] = array_column($its['messages'], 'message');
        }
    }

    ksort($found);

    /** @var array<string, list<string>> */
    return $found;
}

/** @return list<string> the files that PHP-CS-Fixer changes */
function csFixed(Project $Project): array
{
    $Project->write('cs.php', "<?php\n\n\$definition = __DIR__.'/ratify.php';\n\nreturn new PhpCsFixer\\Config()->setRiskyAllowed(true)->setCacheFile(__DIR__.'/cs.cache')->registerCustomFixers([new Tests\\Interop\\CsFixer\\AskedFixer])\n"
        ."    ->setRules(['Ratify/asked' => ['definition' => \$definition, 'fingerprint' => Zerotoprod\\Ratify\\Ratify::load(\$definition)->fingerprint()]])->setFinder(PhpCsFixer\\Finder::create()->in(__DIR__.'/src'));\n");
    [, $out, $err] = $Project->run('php-cs-fixer', ['fix', '--config=cs.php', '--format=json', '--show-progress=none'], ['PHP_CS_FIXER_IGNORE_ENV' => '1']);
    $json = json_decode($out, true);
    assert(is_array($json) && is_array($json['files']), $out.$err);
    /** @var list<string> $names */
    $names = array_column($json['files'], 'name');

    return $Project->paths($names);
}

it('reports in PHP_CodeSniffer all that one file shows to be broken, and nothing else', function () {
    $Project = new Project("new ExternalTool('phpcs', \\Tests\\Interop\\Code::lints, ['src'])", Code::class.'::lints');

    expect(array_keys(sniffed($Project)))->toBe(Cases::broken(Code::lints));
});

it('reports what one file cannot decide, and still checks the rest', function () {
    $rules = ', [new \Zerotoprod\Ratify\Rule("contracts.suffix", new \Zerotoprod\Ratify\Selectors\Implementing("Interop\\Support\\Contract"), new \Zerotoprod\Ratify\Expectations\HasSuffix("Contract"), "So.")]';
    $Project = new Project("new ExternalTool('phpcs', \\Tests\\Interop\\Code::lints, ['src'])", '[\\'.IsFinal::class.'::class]', more: $rules);
    $found = sniffed($Project);

    // It is written there.
    expect($found['src/MustImplement/Bound.php'])->toBe(['contracts.suffix: So.'])
        // It is written above, in another file.
        ->and($found['src/MustImplement/BoundAbove.php'][0])->toStartWith('contracts.suffix: ')->not->toBe('contracts.suffix: So.')
        // One that is undecided takes nothing from what is not.
        ->and($found['src/IsFinal/Open.php'])->toBe(['Interop\IsFinal.isFinal: IsFinal.'])
        ->and($found)->not->toHaveKey('src/IsFinal/Sealed.php');
});

it('reports a file without a class, which a rule may ask something of', function () {
    $rule = ', [new \Zerotoprod\Ratify\Rule("no-loose-code", new \Zerotoprod\Ratify\Selectors\Not(new \Zerotoprod\Ratify\Selectors\In("Interop")), new \Zerotoprod\Ratify\Expectations\IsKind(\Zerotoprod\Ratify\Kind::Class_), "So.")]';
    $Project = new Project("new ExternalTool('phpcs', \\Tests\\Interop\\Code::lints, ['src'])", '[]', more: $rule);

    expect(array_keys(sniffed($Project)))->toBe(['src/Files/counts.php', 'src/Files/makes.php', 'src/Support/help.php', 'src/Support/limits.php', 'src/UsedOnlyBy/Other/intrudes.php']);
});

it('has PHP-CS-Fixer make final what is asked to be, and look again when the definition is another', function () {
    $tools = "new Fixes('cs', [\\".IsFinal::class."::class]), new ExternalTool('checker', \\Tests\\Interop\\Code::checks, ['src'])";
    $final = '[\\'.IsFinal::class.'::class]';
    $Project = new Project($tools, $final, more: ', fix: false');

    expect(csFixed($Project))->toBeEmpty();

    $Project->write('ratify.php', Project::definition($tools, $final));

    expect(csFixed($Project))->toBe(['src/IsFinal/Open.php'])
        ->and($Project->read('src/IsFinal/Open.php'))->toContain("\nfinal class Open {}");
});
