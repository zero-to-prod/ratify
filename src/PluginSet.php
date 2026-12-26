<?php

namespace Zerotoprod\Ratify;

use Closure;
use InvalidArgumentException;
use UnitEnum;

/** All that the plugins of a definition bring, with one contribution for each class and key. The order they are given in decides nothing. */
final readonly class PluginSet
{
    /** @var list<Contribution> */
    private array $contributions;

    /**
     * @param  list<Plugin>  $plugins
     *
     * @throws InvalidArgumentException when a plugin brings itself, two that have one key cannot be one, two tools have one name, or no tool reads a contribution
     */
    public function __construct(array $plugins)
    {
        $given = [];
        $sources = [];

        foreach (self::contributionsOf($plugins) as [$Contribution, $source]) {
            $name = $Contribution::class.' '.$Contribution->key();
            $given[$name][] = $Contribution;
            $sources[$name][$source] = $source;
        }

        $contributions = [];

        foreach ($given as $name => $all) {
            try {
                $contributions[$name] = $all[0]::combine($all);
            } catch (InvalidArgumentException $InvalidArgumentException) {
                throw new InvalidArgumentException("$name is given by ".implode(' and by ', $sources[$name]).". {$InvalidArgumentException->getMessage()}", previous: $InvalidArgumentException);
            }
        }

        $this->contributions = array_values($contributions);
        $tools = [];

        foreach ($this->read(Tool::class) as $Tool) {
            isset($tools[$Tool->key()]) && throw new InvalidArgumentException($Tool::class.' and '.$tools[$Tool->key()]::class." are both named {$Tool->key()}.");
            $tools[$Tool->key()] = $Tool;
        }

        $read = array_merge([], ...array_map(fn (Tool $Tool): array => $Tool->reads(), array_values($tools)));

        foreach ($contributions as $name => $Contribution) {
            $Contribution instanceof Tool || array_any($read, fn (string $type): bool => $Contribution instanceof $type)
                || throw new InvalidArgumentException("$name, given by ".implode(' and by ', $sources[$name]).', is read by none of the tools: '.implode(', ', array_keys($tools)).'.');
        }
    }

    /**
     * What was given of a type, which may be an interface.
     *
     * @template T of Contribution
     *
     * @param  class-string<T>  $type
     * @return list<T>
     */
    public function read(string $type): array
    {
        return array_values(array_filter($this->contributions, fn (Contribution $Contribution): bool => $Contribution instanceof $type));
    }

    /** Whether two values say the same. It is strict, as `==` calls true and 'no' equal, but the order of named keys says nothing. */
    public static function agree(mixed $first, mixed $second): bool
    {
        if (is_array($first) && is_array($second)) {
            return count($first) === count($second) && array_is_list($first) === array_is_list($second)
                && array_all($first, fn (mixed $value, int|string $key): bool => array_key_exists($key, $second) && self::agree($value, $second[$key]));
        }

        // Of these, each is only itself.
        if (! is_object($first) || ! is_object($second) || $first instanceof UnitEnum || $first instanceof Closure) {
            return $first === $second;
        }

        return $first === $second || ($first::class === $second::class && self::agree((array) $first, (array) $second));
    }

    /**
     * @param  list<Plugin>  $plugins
     * @param  list<Plugin>  $above  what brought them, the outermost first
     * @return list<array{Contribution, string}> each with who brought it
     */
    private static function contributionsOf(array $plugins, array $above = []): array
    {
        $source = $above === [] ? 'the definition' : implode(' > ', array_map(fn (Plugin $Plugin): string => $Plugin::class, $above));
        $contributions = [];

        foreach ($plugins as $Plugin) {
            // By value, as a preset may bring another of its class.
            array_any($above, fn (Plugin $Above): bool => self::agree($Above, $Plugin)) && throw new InvalidArgumentException($Plugin::class." brings itself, by $source.");

            if ($Plugin instanceof Contribution) {
                $contributions[] = [$Plugin, $source];
            }

            array_push($contributions, ...self::contributionsOf($Plugin->plugins(), [...$above, $Plugin]));
        }

        return $contributions;
    }
}
