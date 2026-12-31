<?php

namespace Zerotoprod\Ratify\Selectors;

use InvalidArgumentException;

/**
 * A name in which `<Name>` is one or more characters within a segment, the same each time it is repeated, and `*` is anything
 * within one. Case is ignored.
 *
 * @internal
 */
final class Pattern
{
    /** @return list<string> the names in them, each once */
    public static function mentions(string ...$patterns): array
    {
        preg_match_all('/<(\w+)>/', implode(' ', $patterns), $matches);
        $names = array_values(array_unique($matches[1]));
        sort($names, SORT_STRING);

        return $names;
    }

    /** @return array<string, string>|null what each name stands for, or null when it does not match */
    public static function match(string $pattern, string $name, bool $isBelow = false): ?array
    {
        if ($pattern !== '' && ! str_contains($pattern, '<') && ! str_contains($pattern, '*')
            && ! str_ends_with($pattern, '\\')) {
            if ($isBelow) {
                $length = strlen($pattern) + 1;

                return strlen($name) > $length && strncasecmp($name, $pattern.'\\', $length) === 0 ? [] : null;
            }

            return strcasecmp($name, $pattern) === 0 ? [] : null;
        }

        [$regex, $groups] = self::compiled($pattern, $isBelow);

        if (preg_match($regex, $name, $matches) !== 1) {
            return null;
        }

        return array_map(fn (int $group): string => $matches[$group], $groups);
    }

    /** @return array{string, array<string, int>} */
    private static function compiled(string $pattern, bool $isBelow): array
    {
        static $compiled = [];
        $key = $isBelow ? "$pattern\0below" : "$pattern\0exact";

        if (isset($compiled[$key])) {
            return $compiled[$key];
        }

        $regex = '';
        $groups = [];

        foreach (preg_split('/(<\w+>|\*)/', $pattern, flags: PREG_SPLIT_DELIM_CAPTURE) ?: [] as $index => $part) {
            // The delimiters are at the odd places.
            if ($index % 2 === 0) {
                $regex .= preg_quote($part, '/');
            } elseif ($part === '*') {
                $regex .= '[^\\\\]*';
            } elseif (isset($groups[$part = substr($part, 1, -1)])) {
                $regex .= "\\g{{$groups[$part]}}";
            } else {
                $groups[$part] = count($groups) + 1;
                $regex .= '([^\\\\]+)';
            }
        }

        return $compiled[$key] = ["/^$regex".($isBelow ? '\\\\.' : '$').'/iD', $groups];
    }

    /**
     * The one answer of all that matched, with only the names that each of them gives.
     *
     * @param  list<array<string, string>>  $matched
     * @param  list<string>  $names
     * @return array<string, string>|null null when none matched
     *
     * @throws InvalidArgumentException when they differ on one
     */
    public static function one(array $matched, array $names): ?array
    {
        return self::oneAgainst($matched, array_fill_keys($names, true));
    }

    /**
     * The one answer of all that matched, with only the names in the set that each of them gives.
     *
     * @param  list<array<string, string>>  $matched
     * @param  array<string, true>  $names
     * @return array<string, string>|null null when none matched
     *
     * @throws InvalidArgumentException when they differ on one
     */
    public static function oneAgainst(array $matched, array $names): ?array
    {
        $one = null;

        foreach ($matched as $captures) {
            $captures = array_intersect_key($captures, $names);
            ksort($captures, SORT_STRING);
            $one ??= $captures;

            foreach ($captures as $name => $value) {
                strcasecmp($one[$name], $value) === 0 || throw new InvalidArgumentException("<$name> is both $one[$name] and $value.");
            }
        }

        return $one;
    }
}
