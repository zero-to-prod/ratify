<?php

namespace Zerotoprod\Ratify;

use BackedEnum;
use InvalidArgumentException;
use Symfony\Component\Finder\Finder;

/**
 * What each folder is held to, and which shape holds for a class. It knows no tool, so that every tool can use it.
 *
 * A shape is written with `<Name>` for one segment of its namespace, and the same in its options for what that stands for.
 * Here they are `*` and `$1`, which the constructor makes of them. A name may be given as a case of any enum that holds it.
 *
 * @phpstan-type Shape array{
 *     final?: bool, readonly?: bool, traits?: list<class-string>, attributes?: list<class-string>,
 *     parameters?: array{inject?: array<string, class-string>, order?: list<class-string>},
 *     except?: array<int|string, string|list<string>>, fix?: bool, kind?: string, suffix?: string, withoutSuffix?: string,
 *     extends?: string|false|null, implements?: string, withoutAttributes?: list<string>, invokable?: bool, constructor?: bool,
 *     methods?: list<string>, publicMethods?: list<string>, returns?: string, mayUse?: list<string>, mayNotUse?: list<string>,
 *     usedOnlyBy?: list<string>, onlyHere?: list<string>, classes?: array<string, array<string, mixed>>, coversBelow?: bool,
 *     withoutClass?: list<string>, optional?: bool,
 * }
 */
final readonly class Shapes
{
    /** The options that say how the others are held, and hold nothing themselves. */
    public const array modifiers = ['except', 'fix', 'optional', 'coversBelow', 'withoutClass'];

    /** The options by what they hold. The others have a check of their own in isValid(). */
    private const array flags = ['final', 'readonly', 'fix', 'invokable', 'constructor', 'coversBelow', 'optional'];

    private const array names = ['suffix', 'withoutSuffix', 'implements', 'returns'];

    private const array lists = [
        'traits', 'attributes', 'withoutAttributes', 'methods', 'publicMethods', 'mayUse', 'mayNotUse', 'usedOnlyBy', 'withoutClass',
    ];

    private const array options = [...self::flags, ...self::names, ...self::lists, 'kind', 'onlyHere', 'extends', 'parameters', 'except', 'classes'];

    private const array kinds = ['class', 'enum', 'string enum', 'trait', 'interface'];

    /** @var array<string, Shape> by namespace, in which `*` is one segment */
    public array $shapes;

    /** @var array<string, array<array-key, mixed>> as they were given, by namespace with its `<Name>`s, but with each case as its value */
    public array $written;

    /** @var array<string, Shape> by namespace on disk, the least specific first, with `except` by option */
    public array $all;

    /** @var list<string> what each PHP file is named for, whether or not it declares a class */
    public array $classes;

    /**
     * @param  array<array-key, mixed>  $shapes  by namespace, in which `<Name>` is one segment
     *
     * @throws InvalidArgumentException when a namespace is outside this one, or an option is unknown or holds the wrong thing
     */
    public function __construct(public string $root, public string $namespace, public string $path, array $shapes, public bool $complete = true)
    {
        $checked = [];
        $written = [];

        foreach ($shapes as $pattern => $shape) {
            $pattern = (string) $pattern;
            $pattern === $namespace || str_starts_with($pattern, "$namespace\\") || throw new InvalidArgumentException("$pattern is not in $namespace.");
            [$converted, $names] = self::converted($pattern);
            isset($checked[$converted]) && throw new InvalidArgumentException("$pattern stands for the same folders as another shape.");
            $checked[$converted] = self::checked($converted, is_array($shape) ? self::named($shape, $names, $pattern) : $shape);
            $written[$pattern] = self::fill($checked[$converted], array_flip($names));
        }

        $this->shapes = $checked;
        $this->written = $written;
        $classes = [];

        foreach (Finder::create()->files()->name('*.php')->in("$root/$path")->sortByName() as $file) {
            $classes[] = $this->namespaceOf("$root/$path/".$file->getRelativePathname());
        }

        $this->classes = $classes;
        $this->all = $this->resolve();
    }

    /** @throws InvalidArgumentException when the file does not return what the constructor takes */
    public static function load(string $file): self
    {
        $architecture = require $file;

        if ($architecture instanceof Architecture) {
            return $architecture->Shapes;
        }

        is_array($architecture) || throw new InvalidArgumentException("$file does not return an Architecture or an array.");
        $unknown = array_diff(array_keys($architecture), ['namespace', 'path', 'shapes', 'complete']);
        $unknown === [] || throw new InvalidArgumentException("$file has unknown keys: ".implode(', ', $unknown).'.');

        $namespace = $architecture['namespace'] ?? null;
        $path = $architecture['path'] ?? null;
        $shapes = $architecture['shapes'] ?? [];
        $complete = $architecture['complete'] ?? $shapes !== [];

        if (! is_string($namespace) || ! is_string($path) || ! is_array($shapes) || ! is_bool($complete)) {
            throw new InvalidArgumentException("$file needs a string as `namespace` and `path`, an array as `shapes`, and true or false as `complete`.");
        }

        return new self(dirname($file), $namespace, $path, $shapes, $complete);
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
     * @return Shape
     *
     * @throws InvalidArgumentException when it is not one
     */
    private static function checked(string $namespace, mixed $shape): array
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

        /** @var Shape $shape */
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
     * The namespaces on disk that a pattern stands for, with `$1` in its options as what the first `*` stood for.
     * A pattern without `*` stands for itself, whether or not it is there.
     *
     * @return array<string, Shape>
     */
    public function matching(string $pattern): array
    {
        if (! str_contains($pattern, '*')) {
            return [$pattern => $this->shapes[$pattern]];
        }

        $regex = '#^'.str_replace('\*', '([^\\\\]*)', preg_quote($pattern, '#')).'$#';
        $matching = [];

        foreach (glob($this->directory($pattern), GLOB_ONLYDIR) ?: [] as $directory) {
            $namespace = $this->namespaceOf($directory);
            preg_match($regex, $namespace, $names);
            $replace = [];

            foreach (array_slice($names, 1) as $index => $name) {
                $replace['$'.($index + 1)] = $name;
            }

            $matching[$namespace] = self::checked($namespace, self::fill($this->shapes[$pattern], $replace));
        }

        return $matching;
    }

    /**
     * The classes that this namespace, rather than a deeper one, holds to the option.
     *
     * @return list<string>
     */
    public function held(string $namespace, string $option): array
    {
        return array_values(array_filter($this->below($namespace), function (string $class) use ($namespace, $option): bool {
            foreach (array_reverse($this->all) as $above => $shape) {
                if (str_starts_with($class, "$above\\") && array_key_exists($option, $shape) && ! $this->isExempt($shape, $option, $class)) {
                    return $above === $namespace;
                }
            }

            return false;
        }));
    }

    /** @return list<string> */
    public function below(string $namespace): array
    {
        return array_values(array_filter($this->classes, fn (string $class): bool => str_starts_with($class, "$namespace\\")));
    }

    /** @return Shape what `classes` asks of one class */
    public function shapeOf(string $namespace, string $class): array
    {
        return self::checked("$namespace\\$class", $this->all[$namespace]['classes'][$class] ?? []);
    }

    /** The deepest namespace with a shape that covers the class. */
    public function nearest(string $class): ?string
    {
        return array_find(array_reverse(array_keys($this->all)), fn (string $above): bool => str_starts_with($class, "$above\\"));
    }

    public function directory(string $namespace): string
    {
        return "$this->root/$this->path".str_replace('\\', '/', substr($namespace, strlen($this->namespace)));
    }

    /** The namespace of a directory, or the class of a file. */
    public function namespaceOf(string $path): string
    {
        return $this->namespace.str_replace('/', '\\', (string) preg_replace('/\.php$/', '', substr($path, strlen("$this->root/$this->path"))));
    }

    /**
     * Several patterns may stand for one namespace. The most specific wins, option by option.
     *
     * @return array<string, Shape>
     */
    private function resolve(): array
    {
        $patterns = array_keys($this->shapes);
        usort($patterns, fn (string $first, string $second): int => [substr_count($first, '\\'), ! str_contains($first, '*')] <=> [substr_count($second, '\\'), ! str_contains($second, '*')]);
        $all = [];

        foreach ($patterns as $pattern) {
            foreach ($this->matching($pattern) as $namespace => $shape) {
                $everywhere = array_filter($shape['except'] ?? [], is_int(...), ARRAY_FILTER_USE_KEY);
                $except = $all[$namespace]['except'] ?? [];

                foreach (array_diff(array_keys($shape), ['except']) as $option) {
                    $except[$option] = [...$everywhere, ...(array) ($shape['except'][$option] ?? [])];
                }

                $all[$namespace] = self::checked($namespace, [...$all[$namespace] ?? [], ...$shape, 'except' => array_filter($except)]);
            }
        }

        return $all;
    }

    /** @param  Shape  $shape */
    private function isExempt(array $shape, string $option, string $class): bool
    {
        return array_any((array) ($shape['except'][$option] ?? []), fn (string $name): bool => $class === $name || str_starts_with($class, "$name\\"));
    }

    /**
     * @param  array<array-key, mixed>  $values
     * @param  array<string, string>  $replace
     * @return array<array-key, mixed>
     */
    private static function fill(array $values, array $replace): array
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
