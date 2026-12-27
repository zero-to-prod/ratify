<?php

namespace Tests\Interop;

use Closure;
use PhpParser\Node;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Name;
use PhpParser\Node\Param;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Enum_;
use PhpParser\Node\Stmt\GroupUse;
use PhpParser\Node\Stmt\Interface_;
use PhpParser\Node\Stmt\Namespace_;
use PhpParser\Node\UseItem;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;
use PhpParser\PrettyPrinter\Standard;
use ReflectionClass;
use ReflectionFunction;
use Zerotoprod\Ratify\Expectations\BeFinal;
use Zerotoprod\Ratify\Expectations\BeInvokable;
use Zerotoprod\Ratify\Expectations\BeOfKind;
use Zerotoprod\Ratify\Expectations\BeReadonly;
use Zerotoprod\Ratify\Expectations\Extend;
use Zerotoprod\Ratify\Expectations\ExtendNothing;
use Zerotoprod\Ratify\Expectations\HaveAttributes;
use Zerotoprod\Ratify\Expectations\HaveFolderPrefix;
use Zerotoprod\Ratify\Expectations\HaveMethods;
use Zerotoprod\Ratify\Expectations\HaveNoConstructor;
use Zerotoprod\Ratify\Expectations\HaveNoPublicMethodsBesides;
use Zerotoprod\Ratify\Expectations\HaveParameterAttributes;
use Zerotoprod\Ratify\Expectations\HavePrefix;
use Zerotoprod\Ratify\Expectations\HaveReturnType;
use Zerotoprod\Ratify\Expectations\HaveSuffix;
use Zerotoprod\Ratify\Expectations\Implement;
use Zerotoprod\Ratify\Expectations\NotBeOfKind;
use Zerotoprod\Ratify\Expectations\NotExtend;
use Zerotoprod\Ratify\Expectations\NotHaveAttributes;
use Zerotoprod\Ratify\Expectations\NotHaveSuffix;
use Zerotoprod\Ratify\Expectations\NotImplement;
use Zerotoprod\Ratify\Expectations\NotUse;
use Zerotoprod\Ratify\Expectations\OrderParametersBy;
use Zerotoprod\Ratify\Expectations\UseOnly;
use Zerotoprod\Ratify\Expectations\UseTraits;
use Zerotoprod\Ratify\Kind;
use Zerotoprod\Ratify\Ratify;
use Zerotoprod\Ratify\Requirement;
use Zerotoprod\Ratify\Subject;

/** What the adapters for tools that have a syntax tree share: whether a class breaks what is asked of it, and what it uses. */
final class Code
{
    /** All but BeUsedOnlyBy, which is broken in another class. */
    public const array checks = [
        HaveAttributes::class, HaveMethods::class, HaveNoConstructor::class, HaveSuffix::class, BeFinal::class, BeInvokable::class,
        BeOfKind::class, BeReadonly::class, NotHaveAttributes::class, NotHaveSuffix::class, NotBeOfKind::class, NotExtend::class, NotImplement::class,
        NotUse::class, UseOnly::class, Extend::class, ExtendNothing::class, Implement::class, HaveNoPublicMethodsBesides::class, HaveParameterAttributes::class,
        OrderParametersBy::class, HaveReturnType::class, UseTraits::class, HavePrefix::class, HaveFolderPrefix::class,
    ];

    /** What one file is enough for. */
    public const array lints = [
        HaveAttributes::class, HaveSuffix::class, BeFinal::class, BeOfKind::class, BeReadonly::class, NotHaveAttributes::class,
        NotHaveSuffix::class, NotBeOfKind::class, HavePrefix::class, HaveFolderPrefix::class,
    ];

    /** @return list<ClassLike> with every name resolved */
    public static function parse(string $code): array
    {
        return array_values(array_filter(self::parts($code), fn (ClassLike|array $Part): bool => $Part instanceof ClassLike));
    }

    /** @return non-empty-list<ClassLike|list<Node>> what a file declares, or else all that is in it, as a file without a class may be asked something too */
    public static function parts(string $code): array
    {
        $nodes = array_values(new NodeTraverser(new NameResolver)->traverse(new ParserFactory()->createForNewestSupportedVersion()->parse($code) ?? []));
        $declared = array_values(new NodeFinder()->findInstanceOf($nodes, ClassLike::class));

        return $declared === [] ? [$nodes] : $declared;
    }

    /**
     * Each part of a file with the Subject that Ratify makes of it, which are in one order.
     *
     * @return list<array{Subject, ClassLike|list<Node>}>
     */
    public static function subjects(Ratify $Ratify, string $path, string $code): array
    {
        $parts = self::parts($code);

        return array_map(fn (Subject $Subject, int $index): array => [$Subject, $parts[$index]], $subjects = $Ratify->subjectsIn($path, $code), array_keys($subjects));
    }

    /** @param  ClassLike|list<Node>  $Part  what to report the line of */
    public static function lineOf(ClassLike|array $Part): int
    {
        return $Part instanceof ClassLike ? $Part->getStartLine() : 1;
    }

    public static function kindOf(ClassLike $Node): Kind
    {
        return match (true) {
            $Node instanceof Class_ => Kind::Class_,
            $Node instanceof Interface_ => Kind::Interface_,
            $Node instanceof Enum_ => Kind::Enum,
            default => Kind::Trait_,
        };
    }

    public static function backingOf(ClassLike $Node): ?string
    {
        return $Node instanceof Enum_ && $Node->scalarType !== null ? $Node->scalarType->toLowerString() : null;
    }

    /** @return list<string> */
    public static function attributesOf(ClassLike|Param $Node): array
    {
        $names = [];

        foreach ($Node->attrGroups as $Group) {
            foreach ($Group->attrs as $Attribute) {
                $names[] = self::nameOf($Attribute->name);
            }
        }

        return $names;
    }

    /**
     * A Subject by one file alone, as a linter has it. It cannot look up what is above the class, and says so, so that what
     * depends on that is undecided and not a no.
     *
     * @param  ClassLike|list<Node>  $Node
     */
    public static function linted(ClassLike|array $Node, string $path): Subject
    {
        if (! $Node instanceof ClassLike) {
            return new Subject($path, parents: [], interfaces: [], traits: [], attributes: [], unresolved: []);
        }

        $parents = $Node instanceof Class_ && $Node->extends !== null ? [self::nameOf($Node->extends)] : [];
        $interfaces = array_map(self::nameOf(...), match (true) {
            $Node instanceof Class_, $Node instanceof Enum_ => $Node->implements,
            $Node instanceof Interface_ => $Node->extends,
            default => [],
        });
        $traits = [];

        foreach ($Node->getTraitUses() as $Use) {
            array_push($traits, ...array_map(self::nameOf(...), $Use->traits));
        }

        return new Subject(
            $path, $Node->namespacedName?->toString(), self::kindOf($Node), $Node->getStartLine(), self::backingOf($Node),
            $parents, array_values($interfaces), $traits, self::attributesOf($Node), [...$parents, ...array_values($interfaces), ...$traits],
        );
    }

    /**
     * Whether it breaks what is asked. The Subject has what is above it, and the node has the rest.
     *
     * @param  ClassLike|list<Node>  $Node
     * @param  (Closure(string): array<string, bool>)|null  $methodsOf  the methods of a class above it as the tool knows them, and whether each is public
     */
    public static function isBroken(Requirement $Requirement, ClassLike|array $Node, ?Closure $methodsOf = null): bool
    {
        [$Subject, $Expectation] = [$Requirement->Subject, $Requirement->Expectation];

        // These may be asked of a file without a class.
        if ($Expectation instanceof UseOnly || $Expectation instanceof NotUse) {
            return array_any(self::uses($Node), fn (string $symbol): bool => ! self::isOfPhp($symbol) && ! $Requirement->allows($symbol));
        }

        if ($Expectation instanceof BeOfKind || $Expectation instanceof NotBeOfKind) {
            return $Expectation instanceof BeOfKind
                ? $Subject->kind !== $Expectation->value || ($Expectation->backedBy !== null && $Subject->backing !== $Expectation->backedBy)
                : in_array($Subject->kind, $Expectation->values, true);
        }

        $Node instanceof ClassLike || throw new \LogicException($Expectation::class.' is not checked in a file without a class.');
        $class = (string) $Subject->class;
        $methods = $Node->getMethods();
        // Only what is asked of these takes a look above the class.
        $has = in_array($Expectation::class, [HaveMethods::class, HaveNoConstructor::class, BeInvokable::class, HaveNoPublicMethodsBesides::class], true)
            ? self::methods($Node, $Subject, $methodsOf ?? throw new \LogicException('The tool does not say what is inherited, which '.$Expectation::class.' depends on.'))
            : [];

        return match (true) {
            $Expectation instanceof BeFinal => ! ($Node instanceof Class_ && $Node->isFinal()),
            $Expectation instanceof BeReadonly => ! ($Node instanceof Class_ && $Node->isReadonly()),
            $Expectation instanceof BeInvokable => ! isset($has['__invoke']),
            // The name without its namespace.
            $Expectation instanceof HavePrefix => ! str_starts_with(substr((string) strrchr("\\$class", '\\'), 1), $Expectation->value),
            $Expectation instanceof HaveFolderPrefix => ! $Expectation->matches($class),
            $Expectation instanceof HaveSuffix => ! str_ends_with($class, $Expectation->value),
            $Expectation instanceof NotHaveSuffix => array_any($Expectation->values, fn (string $suffix): bool => str_ends_with($class, $suffix)),
            $Expectation instanceof HaveAttributes => array_diff($Expectation->values, $Subject->attributes()) !== [],
            $Expectation instanceof NotHaveAttributes => array_intersect($Expectation->values, $Subject->attributes()) !== [],
            $Expectation instanceof Extend => ! in_array($Expectation->value, $Subject->parents(), true),
            $Expectation instanceof ExtendNothing => $Subject->parents() !== [],
            $Expectation instanceof NotExtend => array_intersect($Expectation->values, $Subject->parents()) !== [],
            $Expectation instanceof Implement => array_diff($Expectation->values, $Subject->interfaces()) !== [],
            $Expectation instanceof NotImplement => array_intersect($Expectation->values, $Subject->interfaces()) !== [],
            $Expectation instanceof UseTraits => array_diff($Expectation->values, $Subject->traits()) !== [],
            $Expectation instanceof HaveMethods => array_diff(array_map(strtolower(...), $Expectation->values), array_keys($has)) !== [],
            $Expectation instanceof HaveNoConstructor => isset($has['__construct']),
            $Expectation instanceof HaveNoPublicMethodsBesides => array_diff(array_keys(array_filter($has)), array_map(strtolower(...), $Expectation->values)) !== [],
            $Expectation instanceof HaveParameterAttributes => array_any($methods, fn (ClassMethod $Method): bool => $Method->isPublic() && array_any($Method->params, fn (Param $Param): bool => self::lacks($Param, $Expectation->values))),
            $Expectation instanceof OrderParametersBy => array_any($methods, fn (ClassMethod $Method): bool => self::isMixed($Method, $Expectation->values)),
            $Expectation instanceof HaveReturnType => array_any($Expectation->on, fn (string $name): bool => ! self::returns($Node->getMethod($name)?->returnType, $Expectation)),
            // What it says it checks and does not is a mistake in the adapter, and never a pass.
            default => throw new \LogicException($Expectation::class.' is not checked.'),
        };
    }

    /** @return array<string, bool> the methods that are written in it, by name in lower case, and whether each is public */
    public static function written(ClassLike $Node): array
    {
        $methods = [];

        foreach ($Node->getMethods() as $Method) {
            $methods[$Method->name->toLowerString()] = $Method->isPublic();
        }

        return $methods;
    }

    /**
     * @param  Closure(string): array<string, bool>  $methodsOf
     * @return array<string, bool> those it inherits too. What is nearer says whether it is public
     */
    private static function methods(ClassLike $Node, Subject $Subject, Closure $methodsOf): array
    {
        $methods = self::written($Node);

        foreach ([...$Subject->traits(), ...$Subject->parents(), ...$Subject->interfaces()] as $above) {
            // PHP gives these to every enum.
            $methods += in_array($above, ['UnitEnum', 'BackedEnum'], true) ? [] : array_change_key_case($methodsOf($above));
        }

        return $Subject->kind === Kind::Enum ? array_diff_key($methods, ['cases' => 1, 'from' => 1, 'tryfrom' => 1]) : $methods;
    }

    /**
     * Each class and function that code names, as the schema has it: not what is in a docblock, or is imported alone, and no constant of a namespace.
     *
     * @param  ClassLike|list<Node>  $Node
     * @return list<string>
     */
    public static function uses(ClassLike|array $Node): array
    {
        $Finder = new NodeFinder;
        $not = [];
        $names = [];

        foreach ($Finder->find($Node, fn (Node $One): bool => $One instanceof ConstFetch || $One instanceof UseItem || $One instanceof Namespace_ || $One instanceof GroupUse) as $One) {
            $Name = $One instanceof GroupUse ? $One->prefix : ($One instanceof ConstFetch || $One instanceof UseItem || $One instanceof Namespace_ ? $One->name : null);
            $Name === null || $not[spl_object_id($Name)] = true;
        }

        foreach ($Finder->findInstanceOf($Node, FuncCall::class) as $Call) {
            if ($Call->name instanceof Name) {
                $not[spl_object_id($Call->name)] = true;
                $names[] = self::functionOf($Call->name);
            }
        }

        foreach ($Finder->findInstanceOf($Node, Name::class) as $Name) {
            if (! isset($not[spl_object_id($Name)]) && ! $Name->isSpecialClassName()) {
                $names[] = self::nameOf($Name);
            }
        }

        return array_values(array_unique($names));
    }

    public static function nameOf(Name $Name): string
    {
        return ltrim($Name->toString(), '\\');
    }

    private static function functionOf(Name $Name): string
    {
        // Without a namespace, it is that of this one or that of PHP, and only running it says which.
        return function_exists($Name->toString()) ? $Name->toString() : self::nameOf($Name);
    }

    private static function isOfPhp(string $symbol): bool
    {
        return (function_exists($symbol) && new ReflectionFunction($symbol)->isInternal())
            || ((class_exists($symbol) || interface_exists($symbol)) && new ReflectionClass($symbol)->isInternal());
    }

    /** @param  array<string, string>  $injected */
    private static function lacks(Param $Param, array $injected): bool
    {
        return array_any(array_keys($injected), fn (string $namespace): bool => $Param->type instanceof Name
            && Ratify::nameMatches($namespace, self::nameOf($Param->type))
            && ! in_array($injected[$namespace], self::attributesOf($Param), true));
    }

    /** @param  list<string>  $order */
    private static function isMixed(ClassMethod $Method, array $order): bool
    {
        $places = [];

        foreach ($Method->params as $Param) {
            array_push($places, ...array_keys(array_intersect($order, self::attributesOf($Param))));
        }

        $sorted = $places;
        sort($sorted);

        return $places !== $sorted;
    }

    private static function returns(?Node $Type, HaveReturnType $HaveReturnType): bool
    {
        // What it was written as is printed with names in full.
        return $Type !== null && $HaveReturnType->matches(new Standard()->prettyPrint([$Type]));
    }
}
