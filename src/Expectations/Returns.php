<?php

namespace Zerotoprod\Ratify\Expectations;

use BackedEnum;
use UnitEnum;
use Zerotoprod\Ratify\Expectation;
use Zerotoprod\Ratify\Kind;
use Zerotoprod\Ratify\Name;

/**
 * Each of the methods is written in it, and says that it returns this type. One that is not there does not keep it.
 *
 * A type is what it means, and not how it is written: `?int` is `int|null`, and the order and the case of the names say nothing.
 */
final readonly class Returns implements Expectation
{
    use HoldsValue;

    public string $value;

    /** @var list<string> */
    public array $of;

    /**
     * @param  BackedEnum|string  $value  the type as it is written, with names in full
     * @param  BackedEnum|string|list<BackedEnum|string>  $of  the methods. Their case does not matter
     */
    public function __construct(UnitEnum|string $value, UnitEnum|string|array $of)
    {
        $this->value = Name::of($value);
        $this->of = Name::all($of);
    }

    public static function kinds(): array
    {
        return Kind::cases();
    }

    public function contradicts(Expectation $Other): bool
    {
        return $Other instanceof self
            && ! $this->is($Other->value)
            && array_intersect(array_map(strtolower(...), $Other->of), array_map(strtolower(...), $this->of)) !== [];
    }

    /** Whether a type, as it is written with names in full, means the same. So that every tool takes the same type for the same thing. */
    public function is(string $type): bool
    {
        return self::parts($type) === self::parts($this->value);
    }

    /** @return list<string> */
    private static function parts(string $type): array
    {
        $type = strtolower(str_replace(' ', '', $type));
        $union = str_starts_with($type, '?') ? 'null|'.substr($type, 1) : $type;
        // Those of an intersection say nothing by their order either.
        $parts = array_map(function (string $part): string {
            $names = array_map(fn (string $name): string => ltrim($name, '\\'), explode('&', trim($part, '()')));
            sort($names, SORT_STRING);

            return implode('&', $names);
        }, explode('|', $union));
        sort($parts, SORT_STRING);

        return $parts;
    }
}
