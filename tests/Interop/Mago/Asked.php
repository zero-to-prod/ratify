<?php

namespace Tests\Interop\Mago;

use LogicException;
use Mago\Sdk\Analyzer\AfterAnalysisContext;
use Mago\Sdk\Analyzer\AfterAnalysisHook;
use Mago\Sdk\Analyzer\Metadata\MemberIdentifier;
use Mago\Sdk\Analyzer\Plugin;
use Mago\Sdk\Analyzer\PluginDefinition;
use Mago\Sdk\Analyzer\PluginRegistry;
use Mago\Sdk\Analyzer\Type\Visibility;
use Mago\Sdk\Reporting\Issue;
use Mago\Sdk\Reporting\Level;
use Mago\Sdk\SourceLocation;
use Mago\Sdk\Span;
use PhpParser\Node\Stmt\ClassLike;
use Tests\Interop\Code;
use Zerotoprod\Ratify\ExternalTool;
use Zerotoprod\Ratify\Ratify;

/** Runs in Mago's analyzer, in a worker of PHP that it starts. It runs by file, as one without a class may be asked something too. */
final readonly class Asked implements AfterAnalysisHook, Plugin
{
    public function __construct(private Ratify $Ratify) {}

    public function getDefinition(): PluginDefinition
    {
        return new PluginDefinition('ratify', 'Ratify', 'Holds each class to what it is asked.');
    }

    public function register(PluginRegistry $registry): void
    {
        $registry->registerAfterAnalysisHook($this);
    }

    public function afterAnalysis(AfterAnalysisContext $context): void
    {
        foreach ($this->Ratify->Source->files() as $path) {
            $code = (string) file_get_contents("{$this->Ratify->root}/$path");

            foreach (Code::subjects($this->Ratify, $path, $code) as [$Subject, $Part]) {
                $Checks = $this->Ratify->checksFor($this->Ratify->tool(ExternalTool::class), on: $Subject);
                $Location = new SourceLocation($path, $Part instanceof ClassLike ? new Span($Part->getStartFilePos(), $Part->getEndFilePos() + 1) : new Span(0, strlen($code)));

                foreach ($Checks->requirements as $Requirement) {
                    if (Code::isBroken($Requirement, $Part, fn (string $class): array => self::methodsOf($context, $class))) {
                        $context->report(Level::Error, 'broken', Issue::at($Requirement->message, $Location));
                    }
                }

                foreach ($Checks->undecided as $Undecided) {
                    $context->report(Level::Error, 'undecided', Issue::at("$Undecided->rule: $Undecided->message", $Location));
                }
            }
        }
    }

    /** @return array<string, bool> */
    private static function methodsOf(AfterAnalysisContext $context, string $class): array
    {
        $Class = $context->codebase->getClassLike($class) ?? throw new LogicException("$class was not found.");
        $methods = [];

        foreach ($context->codebase->getMultipleMethods(array_map(fn (string $name): MemberIdentifier => new MemberIdentifier($class, $name), $Class->methods)) as $Method) {
            $Method === null || $methods[$Method->name] = $Method->visibility === Visibility::Public;
        }

        return $methods;
    }
}
