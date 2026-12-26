<?php

namespace Zerotoprod\Ratify\Expectations;

use ReflectionClass;
use Zerotoprod\Ratify\Selectors\Pattern;
use Zerotoprod\Ratify\Shape;

/**
 * An expectation that is its public properties, which its constructor takes by the same names.
 *
 * @internal
 */
trait HoldsValue
{
    public function mentions(): array
    {
        return Pattern::mentions(json_encode($this->jsonSerialize(), JSON_THROW_ON_ERROR));
    }

    public function bind(array $captures): static
    {
        $replace = [];

        foreach ($captures as $name => $value) {
            $replace["<$name>"] = $value;
        }

        return new ReflectionClass(self::class)->newInstanceArgs(Shape::fill(get_object_vars($this), $replace));
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return ['expectation' => self::class, ...get_object_vars($this)];
    }
}
