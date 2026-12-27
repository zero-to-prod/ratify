<?php

namespace Tests\Interop\Deptrac;

use Deptrac\Deptrac\Contract\Analyser\ProcessEvent;
use Deptrac\Deptrac\Contract\Ast\AstMap\ClassLikeReference;
use Deptrac\Deptrac\Contract\Ast\AstMap\ClassLikeToken;
use PhpParser\Node\Stmt\ClassLike;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Tests\Interop\Code;

/** Deptrac takes what a docblock names for a use, as it does what code names. This passes over what the definition does not mean by one. */
final class OnlyUses implements EventSubscriberInterface
{
    /** @var array<string, array<string, list<string>>> what each class of a file uses, by file */
    private array $read = [];

    public static function getSubscribedEvents(): array
    {
        // Before those that decide.
        return [ProcessEvent::class => ['invoke', 1000]];
    }

    public function invoke(ProcessEvent $event): void
    {
        $Used = $event->dependency->getDependent();
        $file = $event->dependerReference->getFilepath();

        if (! $Used instanceof ClassLikeToken || $file === null) {
            return;
        }

        $user = $event->dependerReference instanceof ClassLikeReference ? $event->dependerReference->getToken()->toString() : '';

        if (! in_array(strtolower($Used->toString()), $this->uses($file)[$user] ?? [], true)) {
            $event->stopPropagation();
        }
    }

    /** @return array<string, list<string>> */
    private function uses(string $file): array
    {
        if (! isset($this->read[$file])) {
            $this->read[$file] = [];

            foreach (Code::parts((string) file_get_contents($file)) as $Part) {
                $this->read[$file][$Part instanceof ClassLike ? (string) $Part->namespacedName : ''] = array_map(strtolower(...), Code::uses($Part));
            }
        }

        return $this->read[$file];
    }
}
