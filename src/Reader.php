<?php

namespace Zerotoprod\Ratify;

/**
 * Reads what a file declares, without running it.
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
}
