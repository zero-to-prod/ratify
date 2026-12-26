<?php

namespace Zerotoprod\Ratify;

/** Reads what a file declares, without running it. */
interface Reader
{
    /**
     * @param  string  $file  an absolute path
     * @return list<Declaration> empty when the file declares nothing
     *
     * @throws UnreadableFile
     */
    public function read(string $file): array;
}
