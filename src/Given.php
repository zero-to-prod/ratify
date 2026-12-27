<?php

namespace Zerotoprod\Ratify;

use UnitEnum;

/**
 * A contribution, and who gave it.
 *
 * @internal
 */
final readonly class Given
{
    /**
     * @param  non-empty-list<list<Preset>>  $paths  the presets that brought it, the outermost first. An empty one is the definition
     * @param  bool  $isReplacement  whether the definition has it in a Replace, when it is the definition's
     * @param  list<string>  $took  the slots that a ClassesIn in a Replace took from those that say something of them
     */
    public function __construct(public Contribution $Contribution, public array $paths, public bool $isReplacement = false, public array $took = []) {}

    /** The same value, given twice. */
    public function and(self $Other): self
    {
        return new self(
            $this->Contribution,
            [...$this->paths, ...$Other->paths],
            array_all([$this, $Other], fn (self $Given): bool => $Given->isReplacement || ! in_array([], $Given->paths, true)),
            [...$this->took, ...$Other->took],
        );
    }

    /** The class of a value. That of an anonymous one has the path of its file after a NUL. */
    public static function classOf(object $value): string
    {
        return explode("\0", $value::class)[0];
    }

    /**
     * @param  list<Preset>  $path
     * @param  bool  $isDetailed  with what each preset was given, to tell two of a class apart
     */
    public static function nameOf(array $path, bool $isDetailed = false): string
    {
        return $path === [] ? 'the definition' : implode(' > ', array_map(fn (Preset $Preset): string => self::classOf($Preset).($isDetailed ? self::argumentsOf($Preset) : ''), $path));
    }

    private static function argumentsOf(Preset $Preset): string
    {
        $arguments = array_map(fn (mixed $value): string => match (true) {
            is_scalar($value) => json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
            $value instanceof UnitEnum => $value::class."::$value->name",
            default => get_debug_type($value),
        }, array_values((array) $Preset));

        return '('.str_replace('\\\\', '\\', implode(', ', $arguments)).')';
    }

    /**
     * As the JSON has it.
     *
     * @param  list<Preset>  $path
     */
    public static function labelOf(array $path): string
    {
        return $path === [] ? 'definition' : self::nameOf($path);
    }

    /** @param  list<list<Preset>>  $paths */
    public static function namesOf(array $paths): string
    {
        $names = array_unique(array_map(fn (array $path): string => self::nameOf($path), $paths));

        if (self::isOfOneClass($paths)) {
            $names = array_unique(array_map(fn (array $path): string => self::nameOf($path, isDetailed: true), $paths));
        }

        sort($names, SORT_STRING);

        return implode(' and by ', $names);
    }

    /**
     * Whether two of one class, which differ in what they were given, are among them.
     *
     * @param  list<list<Preset>>  $paths
     */
    public static function isOfOneClass(array $paths): bool
    {
        return array_any($paths, fn (array $path): bool => array_any($paths, fn (array $other): bool => self::nameOf($path) === self::nameOf($other) && ! Values::agree($path, $other)));
    }

    /**
     * Whether what comes by the first path decides over what comes by the second: the first is the second, or what brought it.
     *
     * @param  list<Preset>  $first
     * @param  list<Preset>  $second
     */
    public static function isAbove(array $first, array $second): bool
    {
        if ($first === array_slice($second, 0, count($first))) {
            return true;
        }

        // One preset brought by two others says the same in both.
        return $second !== [] && Values::agree(end($first), end($second));
    }
}
