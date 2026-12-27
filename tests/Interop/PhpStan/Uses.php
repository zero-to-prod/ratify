<?php

namespace Tests\Interop\PhpStan;

use PhpParser\Node;
use PhpParser\Node\Stmt\ClassLike;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;
use PHPStan\Node\FileNode;
use Tests\Interop\Code;

/**
 * What each class uses, or a file without one, for what is asked of one class and broken in another.
 *
 * @implements Collector<FileNode, list<array{string, int, list<string>}>>
 */
final class Uses implements Collector
{
    public function getNodeType(): string
    {
        return FileNode::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        return array_map(
            fn (ClassLike|array $Part): array => [$Part instanceof ClassLike ? (string) $Part->namespacedName : '', Code::lineOf($Part), Code::uses($Part)],
            Code::parts((string) file_get_contents($scope->getFile())),
        );
    }
}
