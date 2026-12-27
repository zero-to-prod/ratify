<?php

namespace Tests\Fixtures;

use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\InClassNode;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use Zerotoprod\Ratify\Expectations\BeFinal;
use Zerotoprod\Ratify\Expectations\BeReadonly;
use Zerotoprod\Ratify\Expectations\HaveSuffix;
use Zerotoprod\Ratify\Expectations\NotHaveSuffix;
use Zerotoprod\Ratify\Kind;
use Zerotoprod\Ratify\Ratify;
use Zerotoprod\Ratify\Requirement;
use Zerotoprod\Ratify\Subject;

/**
 * StyleChecker as it runs in a real analyser. It has parsed the class, so it makes the Subject.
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
        $Checks = $Ratify->checksFor($Ratify->tool(StyleChecker::class), on: self::subject($Class, $scope->getFile(), $node->getStartLine()));
        $errors = [];

        foreach ($Checks->requirements as $Requirement) {
            if ($this->isBroken($Requirement, $Class, $Ratify)) {
                $errors[] = RuleErrorBuilder::message($Requirement->message)->identifier('ratify.broken')->build();
            }
        }

        foreach ($Checks->undecided as $Undecided) {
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

    private function isBroken(Requirement $Requirement, ClassReflection $Class, Ratify $Ratify): bool
    {
        $Expectation = $Requirement->Expectation;

        return match (true) {
            $Expectation instanceof BeFinal => ! $Class->isFinalByKeyword(),
            $Expectation instanceof BeReadonly => ! $Class->isReadOnly(),
            $Expectation instanceof HaveSuffix => ! str_ends_with($Class->getName(), $Expectation->value),
            $Expectation instanceof NotHaveSuffix => array_any($Expectation->values, fn (string $suffix): bool => str_ends_with($Class->getName(), $suffix)),
            default => array_any($Ratify->all(CheckerCheck::class), fn (CheckerCheck $Check): bool => $Check->checks() === $Expectation::class
                && $Check->isBroken($Expectation, $Class->getNativeReflection()->getDocComment())),
        };
    }
}
