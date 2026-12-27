<?php

namespace Zerotoprod\Ratify;

use BackedEnum;
use UnitEnum;

/** A name as it may be written: a case or a string, with or without a leading `\`. For an expectation or selector of one's own. */
final class Name
{
    /**
     * @param  UnitEnum|string  $name  a case has to have a value
     *
     * @throws InvalidDefinition when a case has no value
     */
    public static function of(UnitEnum|string $name): string
    {
        return trim(match (true) {
            is_string($name) => $name,
            $name instanceof BackedEnum => (string) $name->value,
            default => throw new InvalidDefinition([$name::class."::$name->name is where a name is, and has no value. Back the enum with strings."]),
        }, '\\');
    }

    /**
     * @param  BackedEnum|string|array<BackedEnum|string|array<BackedEnum|string>>  $names  lists in it are taken as if they were written out
     * @return list<string>
     */
    public static function all(UnitEnum|string|array $names): array
    {
        $all = [];

        foreach (is_array($names) ? $names : [$names] as $name) {
            array_push($all, ...is_array($name) ? self::all($name) : [self::of($name)]);
        }

        return $all;
    }
}
