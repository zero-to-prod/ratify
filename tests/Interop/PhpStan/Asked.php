<?php

namespace Tests\Interop\PhpStan;

use PhpParser\Node;
use PHPStan\Analyser\DependencyTracker;
use PHPStan\Analyser\Scope;
use PHPStan\Node\FileNode;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use Tests\Interop\Code;
use Zerotoprod\Ratify\Expectations\UsedOnlyBy;
use Zerotoprod\Ratify\ExternalTool;
use Zerotoprod\Ratify\Ratify;

/**
 * Holds each class to what it is asked, and each file that has none. It listens to the file, as PHPStan gives InClassNode for a trait only
 * within a class that uses it, and nothing for a file of functions.
 *
 * @implements Rule<FileNode>
 */
final class Asked implements Rule
{
    private ?Ratify $Ratify = null;

    public function __construct(private readonly string $definition, private readonly ReflectionProvider $ReflectionProvider) {}

    public function getNodeType(): string
    {
        return FileNode::class;
    }

    /** @param  Scope&DependencyTracker  $scope */
    public function processNode(Node $node, Scope $scope): array
    {
        // Also when there is nothing to report, or a definition that asks more would not be noticed.
        $scope->trackValueDependency(Fingerprint::class, $this->definition);
        $Ratify = $this->Ratify ??= Ratify::load($this->definition);
        $errors = [];

        foreach (Code::subjects($Ratify, $scope->getFile(), (string) file_get_contents($scope->getFile())) as [$Subject, $Part]) {
            $Asked = $Ratify->checksFor($Ratify->tool(ExternalTool::class), $Subject);

            foreach ($Asked->bounds as $Bound) {
                // Broken in another class, which UsedElsewhere reports.
                if (! $Bound->Expectation instanceof UsedOnlyBy && Code::isBroken($Bound, $Part, $this->methodsOf(...))) {
                    $errors[] = RuleErrorBuilder::message($Bound->message)->identifier('ratify.broken')->line(Code::lineOf($Part))->build();
                }
            }

            foreach ($Asked->undecided as $Undecided) {
                $errors[] = RuleErrorBuilder::message("$Undecided->rule: $Undecided->message")->identifier('ratify.undecided')->line(Code::lineOf($Part))->build();
            }
        }

        return $errors;
    }

    /** @return array<string, bool> */
    private function methodsOf(string $class): array
    {
        $methods = [];

        foreach ($this->ReflectionProvider->getClass($class)->getNativeReflection()->getMethods() as $Method) {
            $methods[$Method->getName()] = $Method->isPublic();
        }

        return $methods;
    }
}
