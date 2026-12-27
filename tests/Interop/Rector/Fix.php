<?php

namespace Tests\Interop\Rector;

use PhpParser\Modifiers;
use PhpParser\Node;
use PhpParser\Node\Attribute;
use PhpParser\Node\AttributeGroup;
use PhpParser\Node\Name;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Param;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\Property;
use PhpParser\Node\Stmt\TraitUse;
use Rector\Contract\Rector\ConfigurableRectorInterface;
use Rector\Rector\AbstractRector;
use Symplify\RuleDocGenerator\ValueObject\RuleDefinition;
use Tests\Interop\Code;
use Tests\Interop\Fixes;
use Zerotoprod\Ratify\Expectation;
use Zerotoprod\Ratify\Expectations\BeFinal;
use Zerotoprod\Ratify\Expectations\BeReadonly;
use Zerotoprod\Ratify\Expectations\HaveAttributes;
use Zerotoprod\Ratify\Expectations\HaveParameterAttributes;
use Zerotoprod\Ratify\Expectations\NotHaveAttributes;
use Zerotoprod\Ratify\Expectations\UseTraits;
use Zerotoprod\Ratify\Ratify;

/** Changes a class to what it is asked, where nothing else depends on it. The rest it leaves, for a tool that checks. */
final class Fix extends AbstractRector implements ConfigurableRectorInterface
{
    public const array fixes = [HaveAttributes::class, BeFinal::class, BeReadonly::class, NotHaveAttributes::class, HaveParameterAttributes::class, UseTraits::class];

    private Ratify $Ratify;

    /**
     * The fingerprint has no use here. It is a part of the configuration, so that Rector's cache is not taken for that of another definition.
     *
     * @param  array{definition?: string, fingerprint?: string}  $configuration
     */
    public function configure(array $configuration): void
    {
        $this->Ratify = Ratify::load($configuration['definition'] ?? '');
    }

    /** @return array{definition: string, fingerprint: string} */
    public static function configurationOf(string $definition): array
    {
        return ['definition' => $definition, 'fingerprint' => Ratify::load($definition)->fingerprint()];
    }

    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Changes a class to what it is asked', []);
    }

    public function getNodeTypes(): array
    {
        return [ClassLike::class];
    }

    /** @param  ClassLike  $node */
    public function refactor(Node $node): ?Node
    {
        $class = $node->namespacedName?->toString();
        $Known = $class === null ? null : $this->Ratify->Subjects->of($class);

        if ($Known === null) {
            return null;
        }

        $isChanged = false;

        foreach ($this->Ratify->fixesFor($this->Ratify->tool(Fixes::class), on: $Known) as $Requirement) {
            $isChanged = (Code::isBroken($Requirement, $node) && $this->fix($Requirement->Expectation, $node)) || $isChanged;
        }

        return $isChanged ? $node : null;
    }

    private function fix(Expectation $Expectation, ClassLike $Node): bool
    {
        return match (true) {
            $Expectation instanceof BeFinal => $Node instanceof Class_ && ! $Node->isAbstract() && ! Fixes::isExtended($this->Ratify, (string) $Node->namespacedName)
                && $this->flag($Node, Modifiers::FINAL),
            $Expectation instanceof BeReadonly => $Node instanceof Class_ && self::mayBeReadonly($Node) && $this->flag($Node, Modifiers::READONLY),
            $Expectation instanceof HaveAttributes => $this->attribute($Node, array_values(array_diff($Expectation->values, Code::attributesOf($Node)))),
            $Expectation instanceof NotHaveAttributes => $this->strip($Node, $Expectation->values),
            $Expectation instanceof UseTraits => $this->uses($Node, $Expectation->values),
            $Expectation instanceof HaveParameterAttributes => $this->inject($Node, $Expectation->values),
            default => false,
        };
    }

    private function flag(Class_ $Node, int $flag): bool
    {
        $Node->flags |= $flag;

        return true;
    }

    /** One that has a parent, or a property that is static, untyped or has a default, does not run once it is. */
    private static function mayBeReadonly(Class_ $Node): bool
    {
        return $Node->extends === null && ! array_any($Node->getProperties(), fn (Property $Property): bool => $Property->isStatic() || $Property->type === null || $Property->props[0]->default !== null);
    }

    /** @param  list<string>  $names */
    private function attribute(ClassLike|Param $Node, array $names): bool
    {
        // One that has to be told something is not for a tool to make up.
        $names = array_filter($names, fn (string $name): bool => class_exists($name) || $this->Ratify->Subjects->of($name) !== null);

        foreach ($names as $name) {
            $Node->attrGroups[] = new AttributeGroup([new Attribute(new FullyQualified($name))]);
        }

        return $names !== [];
    }

    /** @param  list<string>  $names */
    private function strip(ClassLike $Node, array $names): bool
    {
        foreach ($Node->attrGroups as $index => $Group) {
            $Group->attrs = array_values(array_filter($Group->attrs, fn (Attribute $Attribute): bool => ! in_array(Code::nameOf($Attribute->name), $names, true)));

            if ($Group->attrs === []) {
                unset($Node->attrGroups[$index]);
            }
        }

        $Node->attrGroups = array_values($Node->attrGroups);

        return true;
    }

    /** @param  list<string>  $names */
    private function uses(ClassLike $Node, array $names): bool
    {
        // Rector runs a rule again on what it has changed, and the Subject is of the file as it was.
        foreach ($Node->getTraitUses() as $Use) {
            $names = array_diff($names, array_map(Code::nameOf(...), $Use->traits));
        }

        // What the class has of its own could be what the trait has too.
        if ($names === [] || $Node->getMethods() !== [] || $Node->getProperties() !== []) {
            return false;
        }

        array_unshift($Node->stmts, new TraitUse(array_map(fn (string $name): FullyQualified => new FullyQualified($name), array_values($names))));

        return true;
    }

    /** @param  array<string, string>  $injected */
    private function inject(ClassLike $Node, array $injected): bool
    {
        $isChanged = false;

        foreach ($Node->getMethods() as $Method) {
            foreach ($Method->isPublic() ? $Method->params : [] as $Param) {
                foreach ($injected as $namespace => $attribute) {
                    if ($Param->type instanceof Name && Ratify::nameMatches($namespace, Code::nameOf($Param->type)) && ! in_array($attribute, Code::attributesOf($Param), true)) {
                        $isChanged = $this->attribute($Param, [$attribute]) || $isChanged;
                    }
                }
            }
        }

        return $isChanged;
    }
}
