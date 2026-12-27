<?php

namespace Zerotoprod\Ratify;

use ReflectionClass;
use ReflectionProperty;
use Zerotoprod\Ratify\Selectors\Pattern;

/**
 * What is its properties, such as an expectation or a selector of one's own: all of them are printed, and compared, and have their
 * `<Name>`s filled in. Each has to be what the constructor was given. One that is worked out from another is copied as it is, and not worked
 * out again.
 */
trait HoldsData
{
    public function mentions(): array
    {
        return Pattern::mentions(json_encode($this->jsonSerialize(), JSON_THROW_ON_ERROR));
    }

    /** A copy that the constructor is not called for, as what it takes may be named otherwise than the properties. */
    public function bind(array $captures): static
    {
        if (array_intersect(array_keys($captures), $this->mentions()) === []) {
            return $this;
        }

        $replace = [];

        foreach ($captures as $name => $value) {
            $replace["<$name>"] = $value;
        }

        $Copy = new ReflectionClass($this)->newInstanceWithoutConstructor();

        foreach ($this->properties() as $Property) {
            $Property->setValue($Copy, self::filled([$Property->getValue($this)], $replace)[0]);
        }

        return $Copy;
    }

    /**
     * @return array<string, mixed> its name, with true, the value of its first property, or else its values by name. So that one that has only
     *                              its second is told from one that has only its first
     */
    public function jsonSerialize(): array
    {
        $values = [];

        foreach ($this->properties() as $Property) {
            $values[$Property->getName()] = $Property->getValue($this);
        }

        $set = array_filter($values, fn (mixed $value): bool => $value !== null);

        return [static::name() => match (true) {
            $set === [] => true,
            count($set) === 1 && array_key_first($set) === array_key_first($values) => reset($set),
            default => $set,
        }];
    }

    /** @return list<ReflectionProperty> those of the classes above first, with what is private to them */
    private function properties(): array
    {
        $properties = [];

        for ($Class = new ReflectionClass($this); $Class !== false; $Class = $Class->getParentClass()) {
            $properties = [
                ...array_filter($Class->getProperties(), fn (ReflectionProperty $Property): bool => $Property->class === $Class->name
                    && ! $Property->isStatic() && ! $Property->isVirtual() && $Property->isInitialized($this)),
                ...$properties,
            ];
        }

        return $properties;
    }

    /**
     * @template TKey of array-key
     *
     * @param  array<TKey, mixed>  $values
     * @param  array<string, string>  $replace
     * @return array<TKey, mixed>
     */
    private static function filled(array $values, array $replace): array
    {
        $filled = [];

        foreach ($values as $key => $value) {
            $filled[is_string($key) ? strtr($key, $replace) : $key] = match (true) {
                is_string($value) => strtr($value, $replace),
                is_array($value) => self::filled($value, $replace),
                default => $value,
            };
        }

        /** @var array<TKey, mixed> */
        return $filled;
    }
}
