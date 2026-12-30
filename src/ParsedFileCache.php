<?php

namespace Zerotoprod\Ratify;

/**
 * What files have parsed, for as long as they are asked.
 *
 * @internal
 */
final class ParsedFileCache
{
    /** @var array<string, ParsedFile> */
    private array $files = [];

    public function __construct(private readonly Reader $Reader = new ParserReader) {}

    /** @throws UnreadableFile */
    public function read(string $file): ParsedFile
    {
        return $this->files[FilePath::absolute($file)] ??= $this->Reader->readFile($file);
    }

    /** @throws UnreadableFile */
    public function parseCode(string $code, string $path): ParsedFile
    {
        return $this->Reader->parseCode($code, $path);
    }
}
