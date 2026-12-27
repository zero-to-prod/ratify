<?php

namespace Zerotoprod\Ratify;

use Zerotoprod\Ratify\Selectors\Pattern;

/**
 * Questions of a namespace in which `<Name>` is one segment.
 *
 * @internal
 */
final class Folder
{
    /** With `*` for each `<Name>`. */
    public static function pattern(string $folder): string
    {
        return (string) preg_replace('/<\w+>/', '*', $folder);
    }

    /** @return array{int, bool} the higher, the nearer to a class that is in both */
    public static function rank(string $folder): array
    {
        return [substr_count($folder, '\\'), self::isWrittenOut($folder)];
    }

    public static function isWrittenOut(string $folder): bool
    {
        return ! str_contains($folder, '<') && ! str_contains($folder, '*');
    }

    /** The folders that hold what may be in both, with `*` where neither says more. null when nothing can be. */
    public static function both(string $one, string $other): ?string
    {
        $segments = explode('\\', self::pattern($one));
        $others = explode('\\', self::pattern($other));
        $both = [];

        for ($index = 0; $index < max(count($segments), count($others)); $index++) {
            $first = $segments[$index] ?? '*';
            $second = $others[$index] ?? '*';
            [$wide, $narrow] = str_contains($first, '*') ? [$first, $second] : [$second, $first];

            // Whether two that each have a `*` of their own can meet is not worth finding out, so it is taken that they can.
            if (! str_contains($narrow, '*') && Pattern::match($wide, $narrow) === null) {
                return null;
            }

            $both[] = $wide === '*' ? $narrow : (str_contains($narrow, '*') ? $wide : $narrow);
        }

        return implode('\\', $both);
    }

    /** Whether all that the second stands for is what the first does, segment by segment. */
    public static function stands(string $for, string $folder): bool
    {
        return substr_count($for, '\\') === substr_count($folder, '\\') && Pattern::match(self::pattern($for), self::pattern($folder)) !== null;
    }

    /** What is asked, with each `<Name>` as the place it has in the folder, so that two folders compare. */
    public static function placed(string $folder, Expectation $Expectation): Expectation
    {
        $captures = [];

        foreach (self::places($folder) as $name => $place) {
            $captures[trim($name, '<>')] = $place;
        }

        return $Expectation->bind($captures);
    }

    /** @return array<string, string> the place that each `<Name>` has in a folder, in its stead */
    public static function places(string $folder): array
    {
        $places = [];

        foreach (explode('\\', $folder) as $index => $segment) {
            foreach (Pattern::mentions($segment) as $name) {
                $places["<$name>"] = "<$index>";
            }
        }

        return $places;
    }
}
