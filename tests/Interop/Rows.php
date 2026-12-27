<?php

namespace Tests\Interop;

use LogicException;
use PhpParser\Node;
use PhpParser\Node\Stmt\ClassLike;
use Zerotoprod\Ratify\Bound;
use Zerotoprod\Ratify\Expectations\UsedOnlyBy;
use Zerotoprod\Ratify\Ratify;

/** One core for a test runner, which looks at the whole project, whichever one it is. */
final class Rows
{
    /** @var array<string, array<string, ClassLike|list<Node>>> each class by its name, by file. A file without one has '' */
    private static array $read = [];

    /** @return list<string> the files where a row is broken, from the root. Those are of another class for UsedOnlyBy */
    public static function brokenIn(Ratify $Ratify, Bound $Bound): array
    {
        if (! $Bound->Expectation instanceof UsedOnlyBy) {
            $Node = self::read("$Ratify->root/{$Bound->Subject->path}")[(string) $Bound->Subject->class] ?? null;

            return $Node === null || Code::isBroken($Bound, $Node, fn (string $class): array => self::methodsOf($Ratify, $class)) ? [$Bound->Subject->path] : [];
        }

        $broken = [];

        foreach ($Ratify->Source->files() as $path) {
            foreach (self::read("$Ratify->root/$path") as $class => $Node) {
                if (! $Bound->allows($class) && in_array($Bound->Subject->class, Code::uses($Node), true)) {
                    $broken[] = $path;
                }
            }
        }

        return $broken;
    }

    /** @return array<string, bool> */
    private static function methodsOf(Ratify $Ratify, string $class): array
    {
        $path = (string) $Ratify->Subjects->of($class)?->path;
        $Node = $path === '' ? null : self::read("$Ratify->root/$path")[$class] ?? null;

        // What it does not find is not taken for a class without methods.
        return ! $Node instanceof ClassLike ? throw new LogicException("$class was not found.") : Code::written($Node);
    }

    /** @return array<string, ClassLike|list<Node>> */
    private static function read(string $file): array
    {
        if (! isset(self::$read[$file])) {
            self::$read[$file] = [];

            foreach (Code::parts((string) file_get_contents($file)) as $Node) {
                self::$read[$file][$Node instanceof ClassLike ? (string) $Node->namespacedName : ''] = $Node;
            }
        }

        return self::$read[$file];
    }
}
