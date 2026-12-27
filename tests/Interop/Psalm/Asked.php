<?php

namespace Tests\Interop\Psalm;

use PhpParser\Node\Stmt\ClassLike;
use Psalm\CodeLocation\Raw;
use Psalm\Internal\Analyzer\ClassLikeAnalyzer;
use Psalm\IssueBuffer;
use Psalm\Plugin\EventHandler\AfterFileAnalysisInterface;
use Psalm\Plugin\EventHandler\Event\AfterFileAnalysisEvent;
use Psalm\Storage\MethodStorage;
use Tests\Interop\Code;
use Zerotoprod\Ratify\ExternalTool;
use Zerotoprod\Ratify\Ratify;

/** By file, as the event for a class is not given for an interface or a trait, or for a file without any. */
final class Asked implements AfterFileAnalysisInterface
{
    public static string $definition = '';

    private static ?Ratify $Ratify = null;

    public static function afterAnalyzeFile(AfterFileAnalysisEvent $event): void
    {
        $Ratify = self::$Ratify ??= Ratify::load(self::$definition);
        $Source = $event->getStatementsSource();
        $methodsOf = fn (string $class): array => array_map(
            fn (MethodStorage $Method): bool => $Method->visibility === ClassLikeAnalyzer::VISIBILITY_PUBLIC,
            $event->getCodebase()->classlike_storage_provider->get($class)->methods,
        );

        // By file and not by class, as a file without one may be asked something too.
        $code = $event->getCodebase()->getFileContents($Source->getFilePath());

        foreach (Code::subjects($Ratify, $Source->getFilePath(), $code) as [$Subject, $Part]) {
            $Asked = $Ratify->checksFor($Ratify->tool(ExternalTool::class), $Subject);
            $Location = new Raw($code, $Source->getFilePath(), $Source->getFileName(), $start = $Part instanceof ClassLike ? $Part->getStartFilePos() : 0, $start + 1);

            foreach ($Asked->bounds as $Bound) {
                if (Code::isBroken($Bound, $Part, $methodsOf)) {
                    IssueBuffer::maybeAdd(new Broken($Bound->message, $Location));
                }
            }

            foreach ($Asked->undecided as $Undecided) {
                IssueBuffer::maybeAdd(new Broken("$Undecided->rule: $Undecided->message", $Location));
            }
        }
    }
}
