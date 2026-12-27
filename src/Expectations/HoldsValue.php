<?php

namespace Zerotoprod\Ratify\Expectations;

use Zerotoprod\Ratify\Expectation;
use Zerotoprod\Ratify\HoldsData;

/**
 * An expectation that is its properties, which have to be what its constructor was given. It leaves appliesTo() to say, and for one from outside
 * the package name(), which begins with its vendor or tool, and describe() when the rest of that name does not follow "must".
 */
trait HoldsValue
{
    use HoldsData;

    /** That of its class. */
    public static function name(): string
    {
        return lcfirst(substr((string) strrchr('\\'.static::class, '\\'), 1));
    }

    public static function slot(): string
    {
        return static::name();
    }

    /** The words of its name, without the vendor or tool, and then what it was given. */
    public function describe(): string
    {
        $words = strtolower((string) preg_replace('/(?<=[a-z0-9])(?=[A-Z])/', ' ', substr((string) strrchr('.'.static::name(), '.'), 1)));
        $value = array_values((array) json_decode(json_encode($this, JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR))[0] ?? true;

        return match (true) {
            $value === true => $words,
            // To use neither is to not use the one or the other.
            is_array($value) && array_is_list($value) => rtrim("$words ".self::joined($value, str_starts_with($words, 'not ') ? 'or' : 'and')),
            is_array($value) => "$words ".implode(', ', array_map(fn (int|string $name, mixed $its): string => "$name ".self::written($its), array_keys($value), $value)),
            default => "$words ".self::written($value),
        };
    }

    /** @param  array<mixed>  $values */
    private static function joined(array $values, string $by = 'and'): string
    {
        $written = array_map(self::written(...), array_values($values));
        $last = array_pop($written);

        return $written === [] ? (string) $last : implode(', ', $written)." $by $last";
    }

    private static function written(mixed $value): string
    {
        return is_string($value) ? $value : json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    public function contradicts(Expectation $Other): bool
    {
        return false;
    }
}
