<?php

namespace Zerotoprod\Ratify;

use PhpParser\Error;
use PhpParser\Modifiers;
use PhpParser\Node;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Enum_;
use PhpParser\Node\Stmt\Function_;
use PhpParser\Node\Stmt\Interface_;
use PhpParser\Node\Stmt\TraitUseAdaptation\Alias;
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
        return $this->readFile($file)->declarations;
    }

    public function parse(string $code, string $path): array
    {
        return $this->parseCode($code, $path)->declarations;
    }

    public function readFile(string $file): ParsedFile
    {
        $code = is_file($file) ? @file_get_contents($file) : false;

        return $this->parseCode($code === false ? throw new UnreadableFile($file) : $code, $file);
    }

    public function parseAll(string $code, string $path): ParsedFile
    {
        return $this->parseCode($code, $path);
    }

    public function parseCode(string $code, string $path, bool $isWhole = true): ParsedFile
    {
        $this->Parser ??= new ParserFactory()->createForNewestSupportedVersion();
        $Declared = new DeclarationCollector($isWhole);
        $Used = new UseCollector($path);

        try {
            // In one walk, where the names of a node are resolved before the others see what is in it.
            new NodeTraverser(new NameResolver, $Declared, ...$isWhole ? [$Used] : [])->traverse($this->Parser->parse($code) ?? []);
        } catch (Error $Error) {
            throw new UnreadableFile($path, $Error);
        }

        $classes = $Declared->classes();
        $visibilities = [];
        $adaptations = [];

        foreach ($classes as $ClassLike) {
            $methods = [];

            foreach ($ClassLike->getMethods() as $Method) {
                $methods[$Method->name->toLowerString()] = self::visibility($Method);
            }

            if ($ClassLike->namespacedName === null) {
                continue;
            }

            $class = strtolower($ClassLike->namespacedName->toString());
            $visibilities[$class] = $methods;
            $adapted = [];

            foreach ($ClassLike->getTraitUses() as $TraitUse) {
                foreach ($TraitUse->adaptations as $Adaptation) {
                    if (! $Adaptation instanceof Alias) {
                        continue;
                    }

                    $adapted[] = [
                        'name' => ($Adaptation->newName ?? $Adaptation->method)->toString(),
                        'method' => $Adaptation->method->toLowerString(),
                        'trait' => $Adaptation->trait?->toString(),
                        'visibility' => self::modifier($Adaptation->newModifier),
                    ];
                }
            }

            if ($adapted !== []) {
                $adaptations[$class] = $adapted;
            }
        }

        $declarations = array_map(fn (ClassLike $ClassLike): Declaration => self::declaration($ClassLike, $visibilities), $classes);
        $functions = array_map(
            fn (Function_ $Function): string => $Function->namespacedName?->toString() ?? $Function->name->toString(),
            $Declared->functions(),
        );

        return new ParsedFile($declarations, $Used->uses(), $functions, $adaptations, $isWhole);
    }

    /**
     * @param  array<string, array<string, 'public'|'protected'|'private'>>  $visibilities  methods by lowercased class name, and their visibility
     */
    private static function declaration(ClassLike $ClassLike, array $visibilities): Declaration
    {
        [$kind, $extends, $implements] = match (true) {
            $ClassLike instanceof Class_ => [Kind::Class_, $ClassLike->extends === null ? [] : [$ClassLike->extends], $ClassLike->implements],
            $ClassLike instanceof Interface_ => [Kind::Interface_, $ClassLike->extends, []],
            $ClassLike instanceof Enum_ => [Kind::Enum, [], $ClassLike->implements],
            default => [Kind::Trait_, [], []],
        };
        $traits = [];
        $attributes = [];
        $methods = [];

        foreach ($ClassLike->getMethods() as $Method) {
            $methods[] = new MethodDeclaration(
                name: $Method->name->toString(),
                visibility: self::visibility($Method),
                return: self::type($Method->returnType, $ClassLike),
            );
        }

        foreach ($ClassLike->getTraitUses() as $TraitUse) {
            $traits = [...$traits, ...$TraitUse->traits];

            foreach ($TraitUse->adaptations as $Adaptation) {
                if (! $Adaptation instanceof Alias) {
                    continue;
                }

                $methods[] = new MethodDeclaration(
                    name: ($Adaptation->newName ?? $Adaptation->method)->toString(),
                    visibility: self::adaptationVisibility($Adaptation, $ClassLike, $visibilities),
                );
            }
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
            final: $ClassLike instanceof Class_ && $ClassLike->isFinal(),
            readonly: $ClassLike instanceof Class_ && $ClassLike->isReadonly(),
            methods: $methods,
        );
    }

    /** @return 'public'|'protected'|'private' */
    private static function visibility(ClassMethod $Method): string
    {
        return match (true) {
            $Method->isPrivate() => 'private',
            $Method->isProtected() => 'protected',
            default => 'public',
        };
    }

    /** @return 'public'|'protected'|'private'|null */
    private static function modifier(?int $Modifier): ?string
    {
        return match (true) {
            $Modifier === null => null,
            ($Modifier & Modifiers::PRIVATE) !== 0 => 'private',
            ($Modifier & Modifiers::PROTECTED) !== 0 => 'protected',
            default => 'public',
        };
    }

    /**
     * @param  array<string, array<string, 'public'|'protected'|'private'>>  $visibilities
     * @return 'public'|'protected'|'private'
     */
    private static function adaptationVisibility(Alias $Alias, ClassLike $ClassLike, array $visibilities): string
    {
        $modifier = self::modifier($Alias->newModifier);

        if ($modifier !== null) {
            return $modifier;
        }

        $method = $Alias->method->toLowerString();

        if ($Alias->trait !== null) {
            return $visibilities[strtolower($Alias->trait->toString())][$method] ?? 'public';
        }

        foreach ($ClassLike->getTraitUses() as $TraitUse) {
            foreach ($TraitUse->traits as $Trait) {
                if (isset($visibilities[strtolower($Trait->toString())][$method])) {
                    return $visibilities[strtolower($Trait->toString())][$method];
                }
            }
        }

        return 'public';
    }

    private static function type(?Node $Type, ClassLike $ClassLike): ?string
    {
        if ($Type === null) {
            return null;
        }

        return self::typeName($Type, $ClassLike);
    }

    private static function typeName(Node $Type, ClassLike $ClassLike): string
    {
        return match (true) {
            $Type instanceof Node\NullableType => '?'.self::typeName($Type->type, $ClassLike),
            $Type instanceof Node\UnionType => implode('|', array_map(
                fn (Node $Part): string => $Part instanceof Node\IntersectionType ? '('.self::typeName($Part, $ClassLike).')' : self::typeName($Part, $ClassLike),
                $Type->types,
            )),
            $Type instanceof Node\IntersectionType => implode('&', array_map(fn (Node $Part): string => self::typeName($Part, $ClassLike), $Type->types)),
            $Type instanceof Node\Identifier => $Type->toLowerString(),
            $Type instanceof Node\Name && strtolower($Type->toString()) === 'self' => $ClassLike->namespacedName?->toString() ?? $Type->toString(),
            $Type instanceof Node\Name && strtolower($Type->toString()) === 'parent' && $ClassLike instanceof Class_ && $ClassLike->extends !== null => $ClassLike->extends->toString(),
            $Type instanceof Node\Name && strtolower($Type->toString()) === 'static' => 'static',
            default => $Type instanceof Node\Name ? $Type->toString() : '',
        };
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
