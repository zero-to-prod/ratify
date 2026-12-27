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
final readonly class HaveReturnType implements Expectation
{
    use HoldsValue;

    public string $value;

    /** @var list<string> */
    public array $on;

    /**
     * @param  BackedEnum|string  $value  the type as it is written, with names in full
     * @param  BackedEnum|string|list<BackedEnum|string>  $on  the methods. Their case does not matter
     */
    public function __construct(UnitEnum|string $value, UnitEnum|string|array $on)
    {
        $this->value = Name::of($value);
        $this->on = Name::all($on);
    }

    public static function appliesTo(): array
    {
        return Kind::cases();
    }

    public function contradicts(Expectation $Other): bool
    {
        return $Other instanceof self
            && ! $this->matches($Other->value)
            && array_intersect(array_map(strtolower(...), $Other->on), array_map(strtolower(...), $this->on)) !== [];
    }

    /** Whether a type, as it is written with names in full, means the same. So that every tool takes the same type for the same thing. */
    public function matches(string $type): bool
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

    public function describe(): string
    {
        return "have return type $this->value on ".self::joined($this->on);
    }
}
