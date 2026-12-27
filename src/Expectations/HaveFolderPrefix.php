<?php

namespace Zerotoprod\Ratify\Expectations;

use BackedEnum;
use UnitEnum;
use Zerotoprod\Ratify\Expectation;
use Zerotoprod\Ratify\Kind;
use Zerotoprod\Ratify\Name;

/**
 * The name of each folder that it is in, below the one that is given, begins with this. The given folder and those above it are not asked,
 * and nor is what is not below it. It says nothing of the name of the class, which HavePrefix does.
 */
final readonly class HaveFolderPrefix implements Expectation
{
    use HoldsValue;

    public string $value;

    public string $below;

    /**
     * @param  BackedEnum|string  $value
     * @param  BackedEnum|string  $below  the namespace whose folders are asked
     */
    public function __construct(UnitEnum|string $value, UnitEnum|string $below)
    {
        $this->value = Name::of($value);
        $this->below = Name::of($below);
    }

    public static function appliesTo(): array
    {
        return Kind::cases();
    }

    /** Whether each folder of a class, given by its full name, keeps it. So that every tool takes the same folders. */
    public function matches(string $class): bool
    {
        $class = ltrim($class, '\\');

        if (! str_starts_with($class, "$this->below\\")) {
            return true;
        }

        $folders = array_slice(explode('\\', substr($class, strlen($this->below) + 1)), 0, -1);

        return array_all($folders, fn (string $folder): bool => str_starts_with($folder, $this->value));
    }

    public function describe(): string
    {
        return "have folder prefix $this->value below $this->below";
    }
}
