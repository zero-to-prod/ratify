<?php

namespace Zerotoprod\Ratify;

use BackedEnum;
use InvalidArgumentException;

/**
 * What the classes of a folder are held to. Each entry of `shapes` becomes one, and a plugin may bring one too.
 *
 * Its folder is a namespace with `<Name>` for one segment, and its options have the same for what that stands for. A name may
 * be given as a case of any enum that holds it. Two for one folder become one, option by option.
 *
 * @phpstan-type Options array{
 *     final?: bool, readonly?: bool, traits?: list<class-string>, attributes?: list<class-string>,
 *     parameters?: array{inject?: array<string, class-string>, order?: list<class-string>},
 *     except?: array<int|string, string|list<string>>, fix?: bool, kind?: string, suffix?: string, withoutSuffix?: string,
 *     extends?: string|false|null, implements?: string, withoutAttributes?: list<string>, invokable?: bool, constructor?: bool,
 *     methods?: list<string>, publicMethods?: list<string>, returns?: string, mayUse?: list<string>, mayNotUse?: list<string>,
 *     usedOnlyBy?: list<string>, onlyHere?: list<string>, classes?: array<string, array<string, mixed>>, coversBelow?: bool,
 *     withoutClass?: list<string>, optional?: bool,
 * }
 */
final readonly class Shape implements Contribution
{
    /** The options by what they hold. The others have a check of their own in isValid(). */
    private const array flags = ['final', 'readonly', 'fix', 'invokable', 'constructor', 'coversBelow', 'optional'];

    private const array names = ['suffix', 'withoutSuffix', 'implements', 'returns'];

    private const array lists = [
        'traits', 'attributes', 'withoutAttributes', 'methods', 'publicMethods', 'mayUse', 'mayNotUse', 'usedOnlyBy', 'withoutClass',
    ];

    private const array options = [...self::flags, ...self::names, ...self::lists, 'kind', 'onlyHere', 'extends', 'parameters', 'except', 'classes'];

    private const array kinds = ['class', 'enum', 'string enum', 'trait', 'interface'];

    /** Its namespace, with its `<Name>`s. */
    public string $folder;

    /** Its namespace with `*` for each `<Name>`, which is the same for all that stand for the same folders. */
    public string $pattern;

    /** @var array<array-key, mixed> as they were given, but with each case as its value */
    public array $options;

    /** @var Options with `$1` for the first `<Name>` */
    public array $numbered;

    /**
     * @param  array<array-key, mixed>  $options
     * @param  bool  $isOfDefinition  whether it is one of `shapes`, which alone may loosen. Architecture says so, and a plugin may not
     *
     * @throws InvalidArgumentException when an option is unknown, holds the wrong thing, or loosens and is not of the definition
     */
    public function __construct(BackedEnum|string $folder, array $options, public bool $isOfDefinition = false)
    {
        $this->folder = $folder instanceof BackedEnum ? (string) $folder->value : $folder;
        [$this->pattern, $names] = self::converted($this->folder);
        $this->numbered = self::checked($this->pattern, self::named($options, $names, $this->folder));
        $this->options = self::fill($this->numbered, array_flip($names));

        // Whoever brings one cannot know which folders there are, so that one is allowed.
        $loosens = $isOfDefinition ? [] : array_intersect(array_diff(Shapes::modifiers, ['optional']), array_keys($options));
        $loosens === [] || throw new InvalidArgumentException("The shape of $this->folder has ".implode(', ', $loosens).', which only `shapes` of the definition may have.');
    }

    public function plugins(): array
    {
        return [];
    }

    public function key(): string
    {
        return $this->pattern;
    }

    /**
     * Each option that any of them has. A folder is `optional` only when all of them say so.
     *
     * @throws InvalidArgumentException when two differ on an option, or two are of the definition
     */
    public static function combine(array $given): static
    {
        if (count($given) === 1) {
            return $given[0];
        }

        $ofDefinition = array_values(array_filter($given, fn (self $Shape): bool => $Shape->isOfDefinition));
        count($ofDefinition) < 2 || throw new InvalidArgumentException('Two of `shapes` stand for the same folders. Write them as one.');
        $merged = [];

        foreach ($given as $Shape) {
            $merged = self::merged($merged, array_diff_key($Shape->numbered, ['optional' => true]));
        }

        if (array_all($given, fn (self $Shape): bool => $Shape->numbered['optional'] ?? false)) {
            $merged['optional'] = true;
        }

        // The names that the definition has, or else the first by the alphabet, as the order of them says nothing.
        $folder = $ofDefinition[0]->folder ?? min(array_map(fn (self $Shape): string => $Shape->folder, $given));
        [, $names] = self::converted($folder);

        return new self($folder, self::fill($merged, array_flip($names)), $ofDefinition !== []);
    }

    /**
     * @param  array<array-key, mixed>  $options
     * @param  array<array-key, mixed>  $others
     * @return array<array-key, mixed>
     *
     * @throws InvalidArgumentException when they differ on one
     */
    private static function merged(array $options, array $others, string $of = ''): array
    {
        foreach ($others as $option => $value) {
            if (array_key_exists($option, $options)) {
                $has = $options[$option];

                // `inject` and `order` are held apart from one another.
                if ($option === 'parameters' && is_array($has) && is_array($value)) {
                    $value = self::merged($has, $value, 'parameters > ');
                } elseif (! PluginSet::agree($has, $value)) {
                    throw new InvalidArgumentException("They differ on $of$option, and must agree.");
                }
            }

            $options[$option] = $value;
        }

        return $options;
    }

    /**
     * The key of a shape with `*` for each `<Name>`, and the `$1` that stands for each in the options.
     *
     * @return array{string, array<string, string>}
     *
     * @throws InvalidArgumentException when it has a `*` or `$1` of its own, or a name twice
     */
    private static function converted(string $pattern): array
    {
        preg_match('/\*|\$\d/', $pattern) === 1 && throw new InvalidArgumentException("$pattern has a * or \$1. Write <Name> for one segment.");
        preg_match_all('/<\w+>/', $pattern, $matches);
        $names = [];

        foreach ($matches[0] as $index => $name) {
            isset($names[$name]) && throw new InvalidArgumentException("$pattern has $name twice.");
            $names[$name] = '$'.($index + 1);
        }

        return [(string) preg_replace('/<\w+>/', '*', $pattern), $names];
    }

    /**
     * The options with each case as its value, and each `<Name>` as its `$1`.
     *
     * @param  array<array-key, mixed>  $values
     * @param  array<string, string>  $names
     * @return array<array-key, mixed>
     *
     * @throws InvalidArgumentException when there is a `$1`, or a name that the pattern does not have
     */
    private static function named(array $values, array $names, string $pattern): array
    {
        $name = function (string $value) use ($names, $pattern): string {
            preg_match('/\$\d/', $value) === 1 && throw new InvalidArgumentException("$pattern has $value. Write the <Name> it stands for.");
            $named = strtr($value, $names);
            preg_match('/<\w+>/', $named, $unknown) === 1 && throw new InvalidArgumentException("$pattern has no $unknown[0], which its options name in $value.");

            return $named;
        };
        $converted = [];

        foreach ($values as $key => $value) {
            $value = $value instanceof BackedEnum ? $value->value : $value;

            if (is_string($value)) {
                $value = $name($value);
            } elseif (is_array($value)) {
                $value = self::named($value, $names, $pattern);
            }

            $converted[is_string($key) ? $name($key) : $key] = $value;
        }

        return $converted;
    }

    /**
     * @internal
     *
     * @return Options
     *
     * @throws InvalidArgumentException when it is not one
     */
    public static function checked(string $namespace, mixed $shape): array
    {
        is_array($shape) || throw new InvalidArgumentException("The shape of $namespace is not an array.");
        $unknown = array_diff(array_keys($shape), self::options);
        $unknown === [] || throw new InvalidArgumentException("$namespace has unknown options: ".implode(', ', $unknown).'.');

        foreach ($shape as $option => $value) {
            self::isValid((string) $option, $value) || throw new InvalidArgumentException("$namespace has the wrong kind of value for $option.");
        }

        foreach (is_array($shape['classes'] ?? null) ? $shape['classes'] : [] as $class => $its) {
            self::checked("$namespace\\$class", $its);
        }

        /** @var Options $shape */
        return $shape;
    }

    private static function isValid(string $option, mixed $value): bool
    {
        if (in_array($option, self::flags, true)) {
            return is_bool($value);
        }

        if ($option === 'kind') {
            return in_array($value, self::kinds, true);
        }

        if ($option === 'onlyHere') {
            return self::isListOfNames($value) && array_diff($value, ['kind', 'suffix', 'extends', 'implements']) === [];
        }

        if (in_array($option, self::names, true)) {
            return is_string($value);
        }

        if ($option === 'extends') {
            return is_string($value) || $value === false || $value === null;
        }

        if (in_array($option, self::lists, true)) {
            return self::isListOfNames($value);
        }

        if (! is_array($value)) {
            return false;
        }

        if ($option === 'parameters') {
            $inject = $value['inject'] ?? [];

            return array_diff(array_keys($value), ['inject', 'order']) === []
                && is_array($inject) && array_all($inject, fn (mixed $attribute, int|string $namespace): bool => is_string($namespace) && is_string($attribute))
                && self::isListOfNames($value['order'] ?? []);
        }

        // A class for every option, or the classes for one.
        return $option !== 'except' || array_all($value, fn (mixed $names, int|string $of): bool => is_int($of)
            ? is_string($names)
            : in_array($of, self::options, true) && (is_string($names) || self::isListOfNames($names)));
    }

    /** @phpstan-assert-if-true list<string> $value */
    private static function isListOfNames(mixed $value): bool
    {
        return is_array($value) && array_is_list($value) && array_all($value, fn (mixed $name): bool => is_string($name));
    }

    /**
     * @internal
     *
     * @param  array<array-key, mixed>  $values
     * @param  array<string, string>  $replace
     * @return array<array-key, mixed>
     */
    public static function fill(array $values, array $replace): array
    {
        $filled = [];

        foreach ($values as $key => $value) {
            if (is_string($value)) {
                $value = strtr($value, $replace);
            } elseif (is_array($value)) {
                $value = self::fill($value, $replace);
            }

            $filled[is_string($key) ? strtr($key, $replace) : $key] = $value;
        }

        return $filled;
    }
}
