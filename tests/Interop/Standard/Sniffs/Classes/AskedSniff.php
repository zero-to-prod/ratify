<?php

namespace Tests\Interop\Standard\Sniffs\Classes;

use PHP_CodeSniffer\Files\File;
use PHP_CodeSniffer\Sniffs\Sniff;
use Tests\Interop\Code;
use Zerotoprod\Ratify\ExternalTool;
use Zerotoprod\Ratify\Ratify;

/** It has one file, so what depends on what is above a class is undecided, and is reported as that. */
final class AskedSniff implements Sniff
{
    public string $definition = '';

    private ?Ratify $Ratify = null;

    /** @return list<int> */
    public function register(): array
    {
        return [T_OPEN_TAG];
    }

    public function process(File $phpcsFile, int $stackPtr): int
    {
        $Ratify = $this->Ratify ??= Ratify::load($this->definition);

        foreach (Code::parts($phpcsFile->getTokensAsString(0, $phpcsFile->numTokens)) as $Node) {
            $Subject = Code::linted($Node, $phpcsFile->getFilename());
            $Checks = $Ratify->checksFor($Ratify->tool(ExternalTool::class), on: $Subject);

            foreach ($Checks->requirements as $Requirement) {
                if (Code::isBroken($Requirement, $Node)) {
                    $phpcsFile->addErrorOnLine('%s', Code::lineOf($Node), 'Broken', [$Requirement->message]);
                }
            }

            foreach ($Checks->undecided as $Undecided) {
                $phpcsFile->addErrorOnLine('%s: %s', Code::lineOf($Node), 'Undecided', [$Undecided->rule, $Undecided->message]);
            }
        }

        return $phpcsFile->numTokens;
    }
}
