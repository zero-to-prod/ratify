<?php

namespace Zerotoprod\Ratify;

/**
 * What files have parsed, for as long as they are asked, and for the next run when there is a store.
 *
 * @internal
 */
final class ParsedFileCache
{
    /** @var array<string, ParsedFile> */
    private array $files = [];

    public function __construct(private readonly Reader $Reader = new ParserReader, private readonly ?ParsedFileStore $Store = null) {}

    /** @throws UnreadableFile */
    public function read(string $file): ParsedFile
    {
        return $this->get($file, isWhole: true);
    }

    /**
     * What a file declares, which may be without what it uses, and what is in its methods.
     *
     * @throws UnreadableFile
     */
    public function declarations(string $file): ParsedFile
    {
        return $this->get($file, isWhole: false);
    }

    /** @throws UnreadableFile */
    public function parseCode(string $code, string $path): ParsedFile
    {
        return $this->Reader->parseCode($code, $path);
    }

    private function get(string $file, bool $isWhole): ParsedFile
    {
        $path = FilePath::absolute($file);
        $Known = $this->files[$path] ?? null;

        if ($Known !== null && ($Known->isWhole || ! $isWhole)) {
            return $Known;
        }

        $stat = @stat($file);
        $stat === false && throw new UnreadableFile($file);
        $size = (int) $stat['size'];
        $mtime = (int) $stat['mtime'];

        // A settled file whose size and time still match need not be read again.
        if ($this->Store !== null && time() - $mtime >= ParsedFileStore::recentSeconds) {
            $Stored = $this->Store->findUnchanged($path, $size, $mtime);

            if ($Stored !== null && ($Stored->isWhole || ! $isWhole)) {
                return $this->files[$path] = $Stored;
            }
        }

        $code = is_file($file) ? @file_get_contents($file) : false;
        $code !== false || throw new UnreadableFile($file);
        $hash = $this->Store === null ? '' : ParsedFileStore::hash($code);
        $Stored = $this->Store?->find($path, $hash);

        if ($Stored !== null && ($Stored->isWhole || ! $isWhole)) {
            return $this->files[$path] = $Stored;
        }

        $Parsed = $this->Reader->parseCode($code, $file, $isWhole);
        $this->Store?->keep($path, $hash, $Parsed, $size, $mtime);

        return $this->files[$path] = $Parsed;
    }
}
