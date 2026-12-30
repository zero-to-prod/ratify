<?php

namespace Zerotoprod\Ratify;

/**
 * Reads what a file declares and uses, without running it.
 *
 * @internal
 */
interface Reader
{
    /**
     * @param  string  $file  an absolute path
     * @return list<Declaration> empty when the file declares nothing
     *
     * @throws UnreadableFile
     */
    public function read(string $file): array;

    /**
     * @param  string  $path  what to call it when it does not parse
     * @return list<Declaration>
     *
     * @throws UnreadableFile
     */
    public function parse(string $code, string $path): array;

    /**
     * @param  string  $file  an absolute path
     *
     * @throws UnreadableFile
     */
    public function readFile(string $file): ParsedFile;

    /**
     * @param  string  $path  what to call it when it does not parse
     * @param  bool  $isWhole  false: only what it declares, without what it uses and what is in its methods
     *
     * @throws UnreadableFile
     */
    public function parseCode(string $code, string $path, bool $isWhole = true): ParsedFile;
}
