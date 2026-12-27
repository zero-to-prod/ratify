<?php

namespace Tests\Interop\PhpStan;

use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\CollectedDataNode;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use Zerotoprod\Ratify\Expectations\BeUsedOnlyBy;
use Zerotoprod\Ratify\ExternalTool;
use Zerotoprod\Ratify\Ratify;

/**
 * Reports a use that BeUsedOnlyBy does not allow, where the use is.
 *
 * @implements Rule<CollectedDataNode>
 */
final readonly class UsedElsewhere implements Rule
{
    public function __construct(private string $definition) {}

    public function getNodeType(): string
    {
        return CollectedDataNode::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        $Ratify = Ratify::load($this->definition);
        $errors = [];

        foreach ($Ratify->allChecksFor($Ratify->tool(ExternalTool::class))->requirements as $Requirement) {
            if (! $Requirement->Expectation instanceof BeUsedOnlyBy) {
                continue;
            }

            foreach ($node->get(Uses::class) as $file => $all) {
                foreach (array_merge([], ...$all) as [$class, $line, $uses]) {
                    if (! $Requirement->allows($class) && in_array($Requirement->Subject->class, $uses, true)) {
                        $errors[] = RuleErrorBuilder::message($Requirement->message)->identifier('ratify.broken')->file($file)->line($line)->build();
                    }
                }
            }
        }

        return $errors;
    }
}
