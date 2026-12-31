<?php

namespace Zerotoprod\Ratify;

use Composer\InstalledVersions;
use Throwable;

/**
 * What files have parsed, kept on disk for the next run. An entry answers only for the same contents, read by the same code. One that
 * cannot be read or written is as if there were none, as it only saves time.
 *
 * @internal
 */
final class ParsedFileStore
{
    /** The environment variable that says in which folder it is, or `off`. */
    public const string variable = 'RATIFY_CACHE';

    /** What an entry is made of, and by. */
    private const array sources = ['Declaration', 'DeclarationCollector', 'Kind', 'MethodDeclaration', 'ParsedFile', 'ParserReader', 'UseCollector', 'UseSite'];

    /** A file changed more recently than this is read and hashed before it is trusted. */
    public const int recentSeconds = 2;

    /** Bumped whenever the entry shape changes. */
    private const int format = 2;

    /** @var array<array-key, mixed>|null the hash and the ParsedFile of each, by its path */
    private ?array $entries = null;

    private bool $isChanged = false;

    private ?string $version = null;

    public function __construct(private readonly string $file) {}

    /** The folder that the variable says, or null when it is off. */
    public static function folder(): ?string
    {
        $folder = (string) getenv(self::variable);

        return strtolower($folder) === 'off'
            ? null
            : ($folder === '' ? sys_get_temp_dir() : rtrim($folder, '/\\'));
    }

    /** That of a project. null when it is off. */
    public static function for(string $root): ?self
    {
        $folder = self::folder();

        return $folder === null ? null : new self($folder.'/ratify-parsed-'.hash('xxh128', $root).'.cache');
    }

    public static function hash(string $code): string
    {
        return hash('xxh128', $code);
    }

    /** @param  string  $path  an absolute path */
    public function find(string $path, string $hash): ?ParsedFile
    {
        $entry = $this->entries()[$path] ?? null;

        return is_array($entry) && ($entry[0] ?? null) === $hash && ($entry[3] ?? null) instanceof ParsedFile ? $entry[3] : null;
    }

    /** The stored parse when the size and time of the file still match. */
    public function findUnchanged(string $path, int $size, int $mtime): ?ParsedFile
    {
        $entry = $this->entries()[$path] ?? null;

        return is_array($entry) && ($entry[1] ?? null) === $size && ($entry[2] ?? null) === $mtime && ($entry[3] ?? null) instanceof ParsedFile ? $entry[3] : null;
    }

    public function keep(string $path, string $hash, ParsedFile $ParsedFile, ?int $size = null, ?int $mtime = null): void
    {
        $this->entries ??= $this->read();
        $stat = $size === null || $mtime === null ? @stat($path) : false;
        $size ??= is_array($stat) ? (int) $stat['size'] : null;
        $mtime ??= is_array($stat) ? (int) $stat['mtime'] : null;
        $this->entries[$path] = [$hash, $size, $mtime, $ParsedFile];
        $this->isChanged = true;
    }

    /** Writes what is new. */
    public function save(): void
    {
        if (! $this->isChanged) {
            return;
        }

        $this->isChanged = false;
        $entries = array_filter($this->entries(), is_file(...), ARRAY_FILTER_USE_KEY);
        is_dir(dirname($this->file)) || @mkdir(dirname($this->file), recursive: true);
        // Renamed into place, as another process may be reading it.
        $new = "$this->file.".bin2hex(random_bytes(4));

        if (@file_put_contents($new, serialize([$this->version(), $entries])) !== false && ! @rename($new, $this->file)) {
            @unlink($new);
        }
    }

    public function __destruct()
    {
        $this->save();
    }

    /** @return array<array-key, mixed> */
    private function entries(): array
    {
        return $this->entries ??= $this->read();
    }

    /** @return array<array-key, mixed> */
    private function read(): array
    {
        $contents = is_file($this->file) ? @file_get_contents($this->file) : false;

        if ($contents === false) {
            return [];
        }

        try {
            $read = @unserialize($contents, ['allowed_classes' => [Declaration::class, Kind::class, MethodDeclaration::class, ParsedFile::class, UseSite::class]]);
        } catch (Throwable) {
            return [];
        }

        return is_array($read) && ($read[0] ?? null) === $this->version() && is_array($read[1] ?? null) ? $read[1] : [];
    }

    /** Another one whenever the same file may parse to something else. */
    private function version(): string
    {
        return $this->version ??= hash('xxh128', implode("\0", [
            (string) self::format,
            (string) InstalledVersions::getVersion('nikic/php-parser'),
            ...array_map(fn (string $source): string => (string) file_get_contents(__DIR__."/$source.php"), self::sources),
        ]));
    }
}
