<?php

namespace Zerotoprod\Ratify;

use Closure;
use UnitEnum;

/** @internal */
final class Values
{
    /**
     * Those of a type, and what the others are.
     *
     * @template T of object
     *
     * @param  array<mixed>  $values
     * @param  class-string<T>  $type
     * @return array{list<T>, list<string>}
     */
    public static function sorted(array $values, string $type): array
    {
        $of = [];
        $others = [];

        foreach ($values as $value) {
            if ($value instanceof $type) {
                $of[] = $value;
            } else {
                $others[] = is_string($value) ? $value : get_debug_type($value);
            }
        }

        return [$of, $others];
    }

    /** Whether two values say the same. It is strict, as `==` calls true and 'no' equal, but the order of named keys says nothing. */
    public static function agree(mixed $first, mixed $second): bool
    {
        if (is_array($first) && is_array($second)) {
            return count($first) === count($second) && array_is_list($first) === array_is_list($second)
                && array_all($first, fn (mixed $value, int|string $key): bool => array_key_exists($key, $second) && self::agree($value, $second[$key]));
        }

        // Of these, each is only itself.
        if (! is_object($first) || ! is_object($second) || $first instanceof UnitEnum || $first instanceof Closure) {
            return $first === $second;
        }

        return $first === $second || ($first::class === $second::class && self::agree((array) $first, (array) $second));
    }
}
