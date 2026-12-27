<?php

namespace Zerotoprod\Ratify;

use PhpParser\Error;
use PhpParser\Node;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\Enum_;
use PhpParser\Node\Stmt\Interface_;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\Parser;
use PhpParser\ParserFactory;

/**
 * Parses the newest PHP it knows, whichever PHP runs it.
 *
 * @internal
 */
final class ParserReader implements Reader
{
    private ?Parser $Parser = null;

    public function read(string $file): array
    {
        $code = is_file($file) ? @file_get_contents($file) : false;

        return $this->parse($code === false ? throw new UnreadableFile($file) : $code, $file);
    }

    public function parse(string $code, string $path): array
    {
        $this->Parser ??= new ParserFactory()->createForNewestSupportedVersion();

        try {
            $nodes = new NodeTraverser(new NameResolver)->traverse($this->Parser->parse($code) ?? []);
        } catch (Error $Error) {
            throw new UnreadableFile($path, $Error);
        }

        return array_values(array_map(self::declaration(...), new NodeFinder()->findInstanceOf($nodes, ClassLike::class)));
    }

    private static function declaration(ClassLike $ClassLike): Declaration
    {
        [$kind, $extends, $implements] = match (true) {
            $ClassLike instanceof Class_ => [Kind::Class_, $ClassLike->extends === null ? [] : [$ClassLike->extends], $ClassLike->implements],
            $ClassLike instanceof Interface_ => [Kind::Interface_, $ClassLike->extends, []],
            $ClassLike instanceof Enum_ => [Kind::Enum, [], $ClassLike->implements],
            default => [Kind::Trait_, [], []],
        };
        $traits = [];
        $attributes = [];

        foreach ($ClassLike->getTraitUses() as $TraitUse) {
            $traits = [...$traits, ...$TraitUse->traits];
        }

        foreach ($ClassLike->attrGroups as $AttributeGroup) {
            foreach ($AttributeGroup->attrs as $Attribute) {
                $attributes[] = $Attribute->name;
            }
        }

        return new Declaration(
            class: $ClassLike->namespacedName?->toString(),
            kind: $kind,
            // The line of the name, as the node begins at its attributes.
            line: ($ClassLike->name ?? $ClassLike)->getStartLine(),
            backing: $ClassLike instanceof Enum_ ? $ClassLike->scalarType?->toString() : null,
            extends: self::names($extends),
            implements: self::names($implements),
            traits: self::names($traits),
            attributes: self::names($attributes),
            isStringable: $ClassLike->getMethod('__toString') !== null,
        );
    }

    /**
     * @param  array<Node\Name>  $names
     * @return list<string>
     */
    private static function names(array $names): array
    {
        return array_values(array_map(fn (Node\Name $Name): string => $Name->toString(), $names));
    }
}
