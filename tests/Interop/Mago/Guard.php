<?php

namespace Tests\Interop\Mago;

use Zerotoprod\Ratify\Expectations\BeFinal;
use Zerotoprod\Ratify\Expectations\BeReadonly;
use Zerotoprod\Ratify\Expectations\HaveAttributes;
use Zerotoprod\Ratify\Expectations\HaveSuffix;

/**
 * Turns the JSON of `ratify --show` into a mago.toml, as a tool that is not in PHP would. It uses nothing of Ratify but the names of what it checks.
 *
 * It has a word for more than it is given here, and means less by it: `must-extend` and `must-implement` are only of what is written on the
 * class, `only-public-methods` only of classes, and `must-use-trait` not of enums. What a class may use it takes for a namespace alone.
 */
final class Guard
{
    public const array checks = [HaveAttributes::class, HaveSuffix::class, BeFinal::class, BeReadonly::class];

    /** @param  array{checks: array<string, array<string, list<array{rule: string, must: array<string, mixed>, message: string, tools: list<string>}>>>, undecided: array<string, array<string, list<array{rule: string, message: string, tools: list<string>}>>>}  $json */
    public static function toml(array $json, string $tool): string
    {
        foreach ($json['undecided'] as $path => $classes) {
            foreach (array_merge([], ...array_values($classes)) as $row) {
                // A configuration has no word for it, and to leave it out would be a pass.
                in_array($tool, $row['tools'], true) && throw new \LogicException("$path: $row[rule]: $row[message]");
            }
        }

        $toml = "php-version = \"8.4.0\"\n\n[source]\npaths = [\"src\"]\n";

        foreach ($json['checks'] as $classes) {
            foreach ($classes as $class => $rows) {
                foreach ($rows as $row) {
                    if (in_array($tool, $row['tools'], true)) {
                        $toml .= self::rule($class, array_key_first($row['must']), array_values($row['must'])[0], $row['message']);
                    }
                }
            }
        }

        return $toml;
    }

    private static function rule(string $class, ?string $name, mixed $value, string $reason): string
    {
        $rule = match ($name) {
            'beFinal' => ['must-be-final' => true],
            'beReadonly' => ['must-be-readonly' => true],
            'haveSuffix' => ['must-be-named' => '*'.(is_string($value) ? $value : '')],
            'haveAttributes' => ['must-use-attribute' => $value],
            // Not a pass.
            default => throw new \LogicException("$name is not checked."),
        };

        return self::table('guard.structural.rules', ['on' => $class, ...$rule, 'reason' => $reason]);
    }

    /** @param  array<string, mixed>  $values */
    private static function table(string $name, array $values): string
    {
        $toml = "\n[[$name]]\n";

        foreach ($values as $key => $value) {
            $toml .= "$key = ".json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n";
        }

        return $toml;
    }
}
