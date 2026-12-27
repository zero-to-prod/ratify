<?php

namespace Tests\Interop\CsFixer;

use PhpCsFixer\Fixer\ConfigurableFixerInterface;
use PhpCsFixer\FixerConfiguration\FixerConfigurationResolver;
use PhpCsFixer\FixerConfiguration\FixerConfigurationResolverInterface;
use PhpCsFixer\FixerConfiguration\FixerOptionBuilder;
use PhpCsFixer\FixerDefinition\FixerDefinition;
use PhpCsFixer\FixerDefinition\FixerDefinitionInterface;
use PhpCsFixer\Tokenizer\Token;
use PhpCsFixer\Tokenizer\Tokens;
use PhpParser\Node\Stmt\Class_;
use SplFileInfo;
use Tests\Interop\Code;
use Tests\Interop\Fixes;
use Zerotoprod\Ratify\Expectations\BeFinal;
use Zerotoprod\Ratify\Ratify;

/**
 * Makes a class final when that is asked of it, and nothing extends it.
 *
 * @implements ConfigurableFixerInterface<array{definition?: string, fingerprint?: string}, array{definition: string, fingerprint: string}>
 */
final class AskedFixer implements ConfigurableFixerInterface
{
    private Ratify $Ratify;

    /** The fingerprint is a part of the configuration, as that is what the cache is kept by. */
    public function configure(array $configuration): void
    {
        $this->Ratify = Ratify::load($configuration['definition'] ?? '');
    }

    public function getConfigurationDefinition(): FixerConfigurationResolverInterface
    {
        return new FixerConfigurationResolver([
            new FixerOptionBuilder('definition', 'The file that returns the Ratify.')->setAllowedTypes(['string'])->getOption(),
            new FixerOptionBuilder('fingerprint', 'That of the definition.')->setAllowedTypes(['string'])->getOption(),
        ]);
    }

    public function getName(): string
    {
        return 'Ratify/asked';
    }

    public function getDefinition(): FixerDefinitionInterface
    {
        return new FixerDefinition('Changes a class to what it is asked.', []);
    }

    public function isCandidate(Tokens $tokens): bool
    {
        return $tokens->isTokenKindFound(T_CLASS);
    }

    public function isRisky(): bool
    {
        return true;
    }

    public function getPriority(): int
    {
        return 0;
    }

    public function supports(SplFileInfo $file): bool
    {
        return true;
    }

    public function fix(SplFileInfo $file, Tokens $tokens): void
    {
        foreach (Code::parse($tokens->generateCode()) as $Node) {
            $Subject = Code::linted($Node, (string) $file->getRealPath());

            foreach ($this->Ratify->fixesFor($this->Ratify->tool(Fixes::class), on: $Subject) as $Requirement) {
                if ($Requirement->Expectation instanceof BeFinal && $Node instanceof Class_ && ! $Node->isFinal() && ! $Node->isAbstract()
                    && ! Fixes::isExtended($this->Ratify, (string) $Subject->class)) {
                    $this->finalize($tokens, (string) $Node->name);
                }
            }
        }
    }

    private function finalize(Tokens $tokens, string $name): void
    {
        foreach ($tokens->findGivenKind(T_CLASS) as $index => $Token) {
            $next = $tokens->getNextMeaningfulToken($index);

            if ($next !== null && $tokens[$next]->getContent() === $name) {
                $tokens->insertAt($index, [new Token([T_FINAL, 'final']), new Token([T_WHITESPACE, ' '])]);

                return;
            }
        }
    }
}
