<?php

namespace Zerotoprod\Ratify;

use Composer\InstalledVersions;
use Throwable;

/**
 * Resolved subjects, kept on disk for the next run. An entry answers only for the same scope, the same files and the same
 * code. One that cannot be read or written is as if there were none, as it only saves time.
 *
 * @internal
 */
final class ResolvedSubjectsStore
{
    /** What an entry is made of, and by. */
    private const array sources = [
        'ComposerLocator', 'Declaration', 'DeclarationCollector', 'FilePath', 'Kind', 'Locator', 'MethodDeclaration',
        'ParsedFile', 'ParsedFileCache', 'ParsedFileStore', 'ParserReader', 'ResolvedSubjectsStore', 'ScannedSubjects',
        'Source', 'SourceCache', 'SourceLocator', 'Subject', 'UseCollector', 'UseSite',
    ];

    /** Bumped whenever the entry shape changes. */
    private const int format = 1;

    /** @var array<string, array<mixed, mixed>>|null */
    private ?array $entries = null;

    private bool $isChanged = false;

    private ?string $version = null;

    public function __construct(private readonly string $file) {}

    /** That of a project. null when it is off. */
    public static function for(string $root): ?self
    {
        $folder = ParsedFileStore::folder();

        return $folder === null ? null : new self($folder.'/ratify-subjects-'.hash('xxh128', $root).'.cache');
    }

    /** @return array<mixed, mixed>|null */
    public function find(string $scope): ?array
    {
        $entry = $this->entries()[$scope] ?? null;

        return is_array($entry) ? $entry : null;
    }

    /** @param  array<mixed, mixed>  $entry */
    public function keep(string $scope, array $entry): void
    {
        $this->entries ??= $this->read();
        $this->entries[$scope] = $entry;
        $this->isChanged = true;
    }

    /** Writes what is new. */
    public function save(): void
    {
        if (! $this->isChanged) {
            return;
        }

        $this->isChanged = false;
        $entries = array_filter($this->entries(), self::useable(...));
        is_dir(dirname($this->file)) || @mkdir(dirname($this->file), recursive: true);
        // Renamed into place, as another process may be reading it.
        $new = "$this->file.".bin2hex(random_bytes(4));

        $version = $this->version ??= self::version();

        if (@file_put_contents($new, serialize([$version, $entries])) !== false && ! @rename($new, $this->file)) {
            @unlink($new);
        }
    }

    public function __destruct()
    {
        $this->save();
    }

    /** @param  array<mixed, mixed>  $files */
    public static function signature(array $files, string $composer): string
    {
        return hash('xxh128', serialize([$files, $composer]));
    }

    public static function version(): string
    {
        return hash('xxh128', implode("\0", [
            (string) self::format,
            (string) InstalledVersions::getVersion('nikic/php-parser'),
            ...array_map(fn (string $source): string => (string) file_get_contents(__DIR__."/$source.php"), self::sources),
        ]));
    }

    /** @return array<string, array<mixed, mixed>> */
    private function entries(): array
    {
        return $this->entries ??= $this->read();
    }

    /** @return array<string, array<mixed, mixed>> */
    private function read(): array
    {
        $contents = is_file($this->file) ? @file_get_contents($this->file) : false;

        if ($contents === false) {
            return [];
        }

        try {
            $read = @unserialize($contents, ['allowed_classes' => [Subject::class, Kind::class]]);
        } catch (Throwable) {
            return [];
        }

        if (! is_array($read) || ($read[0] ?? null) !== ($this->version ??= self::version()) || ! is_array($read[1] ?? null)) {
            return [];
        }

        $entries = [];

        foreach ($read[1] as $scope => $entry) {
            if (is_string($scope) && is_array($entry)) {
                $entries[$scope] = $entry;
            }
        }

        return $entries;
    }

    /** @param  array<mixed, mixed>  $entry */
    private static function useable(array $entry): bool
    {
        return is_array($entry['files'] ?? null) && is_array($entry['subjects'] ?? null);
    }
}
