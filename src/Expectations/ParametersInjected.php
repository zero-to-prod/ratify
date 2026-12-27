<?php

namespace Zerotoprod\Ratify\Expectations;

use Zerotoprod\Ratify\Expectation;
use Zerotoprod\Ratify\InvalidDefinition;
use Zerotoprod\Ratify\Kind;

/**
 * A parameter of a class from one of the namespaces has its attribute, in each public method that is written in it. The constructor is
 * one of them. What is not public is not called by a container, so nothing is asked of it.
 */
final readonly class ParametersInjected implements Expectation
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
                ($all[$namespace] ??= $attribute) === $attribute || throw new InvalidDefinition(["ParametersInjected has both $all[$namespace] and $attribute for $namespace."]);
            }
        }

        $this->values = $all;
    }

    public static function kinds(): array
    {
        return [Kind::Class_, Kind::Enum, Kind::Trait_];
    }
}
