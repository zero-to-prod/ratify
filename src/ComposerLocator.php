<?php

namespace Zerotoprod\Ratify;

use InvalidArgumentException;

/**
 * Looks in the maps that Composer writes.
 *
 * @internal
 */
final class ComposerLocator implements Locator
{
    /** @var array<string, string> by the class in lower case */
    private array $classes = [];

    /** @var list<array{string, list<string>, bool}> each prefix, its directories, and whether it is PSR-0 */
    private array $prefixes = [];

    /**
     * @param  array<string, list<string>>  $psr4  extra places, by namespace prefix, for classes that Composer's maps do not have
     *
     * @throws InvalidArgumentException when the vendor directory has no maps
     */
    public function __construct(string $vendorDirectory, array $psr4 = [])
    {
        foreach (self::map($vendorDirectory, 'classmap') as $class => $file) {
            is_string($file) && $this->classes[strtolower((string) $class)] = $file;
        }

        $this->add(self::map($vendorDirectory, 'psr4'), isPsr0: false);
        $this->add(is_file("$vendorDirectory/composer/autoload_namespaces.php") ? self::map($vendorDirectory, 'namespaces') : [], isPsr0: true);
        // After those of Composer, which answer first.
        $this->add($psr4, isPsr0: false);
    }

    public function locate(string $class): ?string
    {
        $class = ltrim($class, '\\');
        $file = $this->classes[strtolower($class)] ?? null;

        if ($file !== null && is_file($file)) {
            return $file;
        }

        foreach ($this->prefixes as [$prefix, $directories, $isPsr0]) {
            if (! str_starts_with($class, $prefix)) {
                continue;
            }

            if ($isPsr0) {
                $last = (int) strrpos("\\$class", '\\');
                $relative = str_replace('\\', '/', substr($class, 0, $last)).str_replace('_', '/', substr($class, $last));
            } else {
                $relative = str_replace('\\', '/', substr($class, strlen($prefix)));
            }

            foreach ($directories as $directory) {
                if (is_file($file = "$directory/$relative.php")) {
                    return $file;
                }
            }
        }

        return null;
    }

    /** @param  array<array-key, mixed>  $map */
    private function add(array $map, bool $isPsr0): void
    {
        $added = [];

        foreach ($map as $prefix => $directories) {
            $prefix = (string) $prefix;

            if (! $isPsr0 && $prefix !== '') {
                $prefix = rtrim($prefix, '\\').'\\';
            }

            $added[] = [$prefix, array_values(array_filter((array) $directories, is_string(...))), $isPsr0];
        }

        // The longest prefix first, as it says the most.
        usort($added, fn (array $one, array $other): int => strlen($other[0]) <=> strlen($one[0]));
        $this->prefixes = [...$this->prefixes, ...$added];
    }

    /** @return array<array-key, mixed> */
    private static function map(string $vendorDirectory, string $name): array
    {
        $file = "$vendorDirectory/composer/autoload_$name.php";
        $map = is_file($file) ? require $file : null;

        return is_array($map) ? $map : throw new InvalidArgumentException("$file is not a map of Composer.");
    }
}
