<?php

namespace Zerotoprod\Ratify;

use PhpParser\Node;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Function_;
use PhpParser\NodeVisitor;
use PhpParser\NodeVisitorAbstract;

/**
 * Finds the classes and functions of one syntax tree while others walk it too, in the order of the source.
 *
 * @internal
 */
final class DeclarationCollector extends NodeVisitorAbstract
{
    /** @var list<ClassLike> */
    private array $classes = [];

    /** @var list<Function_> */
    private array $functions = [];

    /** @param  bool  $isWhole  false: what is in a method is left out */
    public function __construct(private readonly bool $isWhole) {}

    public function enterNode(Node $Node): ?int
    {
        if ($Node instanceof ClassLike) {
            $this->classes[] = $Node;
        } elseif ($Node instanceof Function_) {
            $this->functions[] = $Node;
        }

        // The names of its signature are resolved by now, as the resolver is asked first.
        return $this->isWhole || ! $Node instanceof ClassMethod ? null : NodeVisitor::DONT_TRAVERSE_CHILDREN;
    }

    /** @return list<ClassLike> */
    public function classes(): array
    {
        return $this->classes;
    }

    /** @return list<Function_> */
    public function functions(): array
    {
        return $this->functions;
    }
}
