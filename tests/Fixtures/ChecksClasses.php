<?php

namespace Tests\Fixtures;

use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\InClassNode;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use Zerotoprod\Ratify\Bound;
use Zerotoprod\Ratify\Expectations\HasSuffix;
use Zerotoprod\Ratify\Expectations\IsFinal;
use Zerotoprod\Ratify\Expectations\IsReadonly;
use Zerotoprod\Ratify\Expectations\LacksSuffix;
use Zerotoprod\Ratify\Kind;
use Zerotoprod\Ratify\Ratify;
use Zerotoprod\Ratify\Subject;

/**
 * Checker as it runs in a real analyser. It has parsed the class, so it makes the Subject.
 *
 * @implements Rule<InClassNode>
 */
final class ChecksClasses implements Rule
{
    private ?Ratify $Ratify = null;

    public function __construct(private readonly string $definition) {}

    public function getNodeType(): string
    {
        return InClassNode::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        $Ratify = $this->Ratify ??= Ratify::load($this->definition);
        $Class = $node->getClassReflection();
        $Asked = $Ratify->checksFor($Ratify->tool(Checker::class), self::subject($Class, $scope->getFile(), $node->getStartLine()));
        $errors = [];

        foreach ($Asked->bounds as $Bound) {
            if ($this->isBroken($Bound, $Class, $Ratify)) {
                $errors[] = RuleErrorBuilder::message($Bound->message)->identifier('ratify.broken')->build();
            }
        }

        foreach ($Asked->undecided as $Undecided) {
            $errors[] = RuleErrorBuilder::message("$Undecided->rule: $Undecided->message")->identifier('ratify.undecided')->build();
        }

        return $errors;
    }

    private static function subject(ClassReflection $Class, string $path, int $line): Subject
    {
        $names = fn (array $classes): array => array_values(array_map(fn (ClassReflection $One): string => $One->getName(), $classes));

        return new Subject(
            path: $path,
            class: $Class->isAnonymous() ? null : $Class->getName(),
            kind: match (true) {
                $Class->isInterface() => Kind::Interface_,
                $Class->isEnum() => Kind::Enum,
                $Class->isTrait() => Kind::Trait_,
                default => Kind::Class_,
            },
            line: $line,
            parents: $names($Class->getParents()),
            interfaces: $names($Class->getInterfaces()),
            traits: $names($Class->getTraits(true)),
            attributes: array_map(fn ($Attribute): string => $Attribute->getName(), $Class->getAttributes()),
            // The analyser reports what it does not find, and does not look at such a class.
            unresolved: [],
        );
    }

    private function isBroken(Bound $Bound, ClassReflection $Class, Ratify $Ratify): bool
    {
        $Expectation = $Bound->Expectation;

        return match (true) {
            $Expectation instanceof IsFinal => ! $Class->isFinalByKeyword(),
            $Expectation instanceof IsReadonly => ! $Class->isReadOnly(),
            $Expectation instanceof HasSuffix => ! str_ends_with($Class->getName(), $Expectation->value),
            $Expectation instanceof LacksSuffix => array_any($Expectation->values, fn (string $suffix): bool => str_ends_with($Class->getName(), $suffix)),
            default => array_any($Ratify->read(CheckerCheck::class), fn (CheckerCheck $Check): bool => $Check->checks() === $Expectation::class
                && $Check->isBroken($Expectation, $Class->getNativeReflection()->getDocComment())),
        };
    }
}
