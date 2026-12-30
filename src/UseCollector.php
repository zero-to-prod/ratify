<?php

namespace Zerotoprod\Ratify;

use PhpParser\Node;
use PhpParser\Node\Expr\Clone_;
use PhpParser\Node\Expr\Empty_;
use PhpParser\Node\Expr\Eval_;
use PhpParser\Node\Expr\Exit_;
use PhpParser\Node\Expr\Include_;
use PhpParser\Node\Expr\Isset_;
use PhpParser\Node\Expr\Print_;
use PhpParser\Node\Expr\ShellExec;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\Function_;
use PhpParser\Node\Stmt\Namespace_;
use PhpParser\NodeVisitorAbstract;

/**
 * Walks one resolved syntax tree and records every name and language expression that it uses.
 *
 * @internal
 */
final class UseCollector extends NodeVisitorAbstract
{
    /** @var list<UseSite> */
    private array $uses = [];

    private ?string $namespace = null;

    /** @var list<?string> */
    private array $namespaces = [];

    /** @var list<string> */
    private array $owners = [];

    public function __construct(private readonly string $path) {}

    public function enterNode(Node $Node)
    {
        if ($Node instanceof Namespace_) {
            $this->namespaces[] = $this->namespace;
            $this->namespace = $Node->name?->toString();
        } elseif ($Node instanceof ClassLike || $Node instanceof Function_) {
            $owner = self::ownerOf($Node);

            if ($owner !== null) {
                $this->owners[] = $owner;
            }
        }

        if ($Node instanceof Name) {
            $this->uses[] = new UseSite(ltrim($Node->toCodeString(), '\\'), $this->path, $Node->getStartLine(), $Node->getEndLine(), $this->owner(), $this->namespace);

            return null;
        }

        $name = self::expressionName($Node);

        if ($name !== null) {
            $this->uses[] = new UseSite($name, $this->path, $Node->getStartLine(), $Node->getEndLine(), $this->owner(), $this->namespace, $Node::class);
        }

        return null;
    }

    public function leaveNode(Node $Node)
    {
        if ($Node instanceof Namespace_) {
            $this->namespace = array_pop($this->namespaces);
        } elseif ($Node instanceof ClassLike || $Node instanceof Function_) {
            if (self::ownerOf($Node) !== null) {
                array_pop($this->owners);
            }
        }

        return null;
    }

    /** @return list<UseSite> */
    public function uses(): array
    {
        return $this->uses;
    }

    private function owner(): ?string
    {
        return $this->owners === [] ? null : $this->owners[count($this->owners) - 1];
    }

    private static function ownerOf(ClassLike|Function_ $Node): ?string
    {
        if ($Node instanceof ClassLike) {
            return $Node->namespacedName?->toString();
        }

        return $Node->namespacedName?->toString() ?? $Node->name->toString();
    }

    private static function expressionName(Node $Node): ?string
    {
        return match (true) {
            $Node instanceof Clone_ => 'clone',
            $Node instanceof Empty_ => 'empty',
            $Node instanceof Eval_ => 'eval',
            $Node instanceof Exit_ => $Node->getAttribute('kind') === Exit_::KIND_DIE ? 'die' : 'exit',
            $Node instanceof Isset_ => 'isset',
            $Node instanceof Print_ => 'print',
            $Node instanceof Include_ => match ($Node->type) {
                Include_::TYPE_INCLUDE_ONCE => 'include_once',
                Include_::TYPE_REQUIRE => 'require',
                Include_::TYPE_REQUIRE_ONCE => 'require_once',
                default => 'include',
            },
            $Node instanceof ShellExec => 'shell_exec',
            default => null,
        };
    }
}
