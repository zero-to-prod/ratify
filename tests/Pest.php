<?php

use Tests\Fixtures\Anything;
use Tests\TestCase;
use Zerotoprod\Ratify\Checks;
use Zerotoprod\Ratify\CodeLivesIn;
use Zerotoprod\Ratify\Contribution;
use Zerotoprod\Ratify\Exempt;
use Zerotoprod\Ratify\InvalidDefinition;
use Zerotoprod\Ratify\Omit;
use Zerotoprod\Ratify\Preset;
use Zerotoprod\Ratify\Problem;
use Zerotoprod\Ratify\Ratify;
use Zerotoprod\Ratify\Replace;

pest()->extend(TestCase::class)->in(__DIR__);

function project(): string
{
    return __DIR__.'/Fixtures/project';
}

function example(): Ratify
{
    return Ratify::load(__DIR__.'/Fixtures/example/ratify.php');
}

/**
 * A definition of project/, with a tool that checks anything unless told otherwise.
 *
 * @param  list<Contribution|Preset|Replace|Omit|CodeLivesIn|Exempt>  $define
 * @param  list<BackedEnum|string>  $planted
 */
function definition(array $define, array $planted = [], ?string $root = null): Ratify
{
    return new Ratify($root ?? project(), $define, ['Acme' => 'src'], $planted);
}

/**
 * @param  list<Contribution|Preset|Replace|Omit|CodeLivesIn|Exempt>  $define
 */
function anything(array $define, ?string $root = null): Ratify
{
    return definition([new Anything, ...$define], root: $root);
}

function asked(Ratify $Ratify): Checks
{
    return $Ratify->allChecksFor($Ratify->all(Anything::class)[0]);
}

/** @return array<string, array<string, mixed>> what a class is asked, with the rule that asks it as the key */
function askedOf(Ratify $Ratify, string $class): array
{
    $asked = [];

    foreach (asked($Ratify)->requirements as $Requirement) {
        if ($Requirement->Subject->class === $class) {
            /** @var array<string, mixed> $printed */
            $printed = $Requirement->Expectation->jsonSerialize();
            $asked[$Requirement->rule] = $printed;
        }
    }

    ksort($asked);

    return $asked;
}

/** @return list<string> */
function mistakesOf(Closure $make): array
{
    try {
        $make();
    } catch (InvalidDefinition $InvalidDefinition) {
        return $InvalidDefinition->mistakes;
    }

    return [];
}

/** @return list<string> */
function problemsOf(Ratify $Ratify): array
{
    return array_map(fn (Problem $Problem): string => "{$Problem->kind->value}: $Problem->message", $Ratify->problems());
}

/**
 * A folder of its own with these files.
 *
 * @param  array<string, string>  $files
 */
function folderWith(array $files): string
{
    $root = sys_get_temp_dir().'/Ratify'.bin2hex(random_bytes(6));

    foreach ($files as $path => $contents) {
        is_dir(dirname("$root/$path")) || mkdir(dirname("$root/$path"), recursive: true);
        file_put_contents("$root/$path", $contents);
    }

    return (string) realpath($root);
}
