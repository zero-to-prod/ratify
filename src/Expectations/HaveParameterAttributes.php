<?php

namespace Zerotoprod\Ratify\Expectations;

use Zerotoprod\Ratify\Expectation;
use Zerotoprod\Ratify\InvalidDefinition;
use Zerotoprod\Ratify\Kind;

/**
 * A parameter of a class from one of the namespaces has its attribute, in each public method that is written in it. The constructor is
 * one of them. What is not public is not called by a container, so nothing is asked of it.
 */
final readonly class HaveParameterAttributes implements Expectation
{
    use HoldsValue;

    /** @var array<string, string> */
    public array $values;

    /**
     * @param  array<string, string>  ...$values  the attribute that injects it, by the namespace of the parameter's class. Several are taken as one
     *
     * @throws InvalidDefinition when two of them differ on a namespace
     */
    public function __construct(array ...$values)
    {
        $all = [];

        foreach ($values as $attributes) {
            foreach ($attributes as $namespace => $attribute) {
                ($all[$namespace] ??= $attribute) === $attribute || throw new InvalidDefinition(["HaveParameterAttributes has both $all[$namespace] and $attribute for $namespace."]);
            }
        }

        $this->values = $all;
    }

    public static function appliesTo(): array
    {
        return [Kind::Class_, Kind::Enum, Kind::Trait_];
    }

    public function describe(): string
    {
        return 'have '.self::joined(array_map(fn (string $attribute, string $namespace): string => "attribute $attribute on parameters from $namespace", $this->values, array_keys($this->values)));
    }
}
