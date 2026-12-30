<?php

namespace Zerotoprod\Ratify;

/**
 * Paths as the root and the disk spell them.
 *
 * @internal
 */
final class FilePath
{
    /** A path as an absolute one, without `.` or `..`. */
    public static function absolute(string $path, string $root = ''): string
    {
        $path = str_replace('\\', '/', $path);

        if (! Place::isAbsolute($path)) {
            $base = $root === '' ? str_replace('\\', '/', (string) getcwd()) : self::absolute($root);
            $path = rtrim($base, '/').'/'.$path;
        }

        $prefix = '';

        if (preg_match('/^[A-Za-z]:\//', $path) === 1) {
            $prefix = substr($path, 0, 2);
            $path = substr($path, 2);
        } elseif (str_starts_with($path, '/')) {
            $prefix = '/';
        }

        $segments = [];

        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }

            if ($segment === '..') {
                $segments !== [] && array_pop($segments);

                continue;
            }

            $segments[] = $segment;
        }

        return $prefix === '/' ? '/'.implode('/', $segments) : $prefix.'/'.implode('/', $segments);
    }

    /** The path of a file from the root, or as it is when it is not in it. */
    public static function fromRoot(string $path, string $root): string
    {
        $path = (string) preg_replace('#(?<=.)/{2,}#', '/', str_replace('\\', '/', $path));

        if (! Place::isAbsolute($path)) {
            return (string) preg_replace('#^(?:\./)+#', '', $path);
        }

        $isIn = function (string $path) use ($root): ?string {
            foreach ([$root, (string) realpath($root)] as $root) {
                $root = rtrim(str_replace('\\', '/', $root), '/').'/';

                if ($root !== '/' && str_starts_with($path, $root)) {
                    return substr($path, strlen($root));
                }
            }

            return null;
        };

        // A link may lead to it, which only the disk says.
        return $isIn($path) ?? $isIn(str_replace('\\', '/', (string) realpath($path))) ?? $path;
    }
}
