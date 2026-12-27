<?php

namespace Zerotoprod\Ratify;

use Composer\InstalledVersions;
use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Output\StreamOutput;
use Throwable;

/**
 * `ratify`: writes what the tools want written, and says what is wrong with the definition. It checks no code, and says which tools do.
 *
 * @internal
 */
final readonly class Console
{
    private const string package = 'zero-to-prod/ratify';

    private const string help = <<<'TEXT'
        Writes the files that the tools want written, and lists what is wrong with the definition. It checks no code: the tools do, and are not run.

        With a path, <info>--dirty</info> or <info>--diff</info> it lists what is asked of the classes there, and writes nothing. The problems are always of the whole definition.

        It exits with 0, or with 1 when it found something, or with 2 when it could not look.
        TEXT;

    /** What may not be given together, as only one of them could be done. */
    private const array modes = ['test', 'repair', 'compare-to', 'show'];

    /**
     * @param  resource  $out
     * @param  resource  $err
     */
    public function __construct(private string $directory, private mixed $out, private mixed $err) {}

    /**
     * @param  list<string>  $arguments  without the name of the script
     * @return int 0, or 1 when it found something, or 2 when it could not look
     */
    public function run(array $arguments): int
    {
        $Output = new StreamOutput($this->out);

        try {
            $Application = new Application('Ratify', InstalledVersions::isInstalled(self::package) ? (string) InstalledVersions::getPrettyVersion(self::package) : '');
            $Application->setAutoExit(false);
            // So that what it could not do is told from what it found.
            $Application->setCatchExceptions(false);
            $Application->setCatchErrors(false);
            $Application->addCommands([$this->command()]);
            $Application->setDefaultCommand('ratify', isSingleCommand: true);

            return $Application->run(new ArgvInput(['ratify', ...$arguments]), $Output);
        } catch (Throwable $Throwable) {
            $Output->isSilent() || new StreamOutput($this->err)->writeln($Throwable::class.":\n{$Throwable->getMessage()}", OutputInterface::OUTPUT_RAW);

            return 2;
        }
    }

    private function command(): Command
    {
        return new Command('ratify')
            ->setDescription('Write what the tools want written, and list what is wrong with the definition')
            ->setHelp(self::help)
            ->addArgument('path', InputArgument::IS_ARRAY, 'List what is asked of the classes in these files or folders')
            ->addOption('config', mode: InputOption::VALUE_REQUIRED, description: 'The definition that should be used', default: 'ratify.php')
            ->addOption('test', description: 'Write nothing, and fail when a file is not up to date')
            ->addOption('repair', description: 'Write, and exit with status 1 if anything was written')
            ->addOption('dirty', description: 'List what is asked of files that have uncommitted changes')
            ->addOption('diff', mode: InputOption::VALUE_REQUIRED, description: 'List what is asked of files that have changed since branching off from the given branch')
            ->addOption('compare-to', mode: InputOption::VALUE_REQUIRED, description: 'List what changed since a definition that <info>--show</info> has printed, and fail when something is weaker, or may be')
            ->addOption('renames', mode: InputOption::VALUE_REQUIRED, description: 'With <info>--compare-to</info>, a file with the output of `git diff -M --name-status`, or - for the standard input')
            ->addOption('show', description: 'Print the definition as JSON, with what each class must meet, and the problems')
            ->addOption('definition-only', description: 'With <info>--show</info>, print only what is written, and nothing that has to read the project')
            ->addOption('format', mode: InputOption::VALUE_REQUIRED, description: 'The format of the result: txt or json', default: 'txt')
            ->addOption('output-to-file', mode: InputOption::VALUE_REQUIRED, description: 'Write the result to a file at this path too')
            ->addOption('output-format', mode: InputOption::VALUE_REQUIRED, description: 'The format of the result in that file. The same as --format when it is not given')
            ->setCode($this->execute(...));
    }

    private function execute(InputInterface $Input, OutputInterface $Output): int
    {
        /** @var list<string> $paths */
        $paths = $Input->getArgument('path');
        $isListing = $paths !== [] || $Input->getOption('dirty') === true || $Input->getOption('diff') !== null;
        $this->refuseTogether($Input, $isListing);
        $format = $this->format($Input, 'format');
        $toFile = self::text($Input, 'output-to-file');
        $fileFormat = $Input->getOption('output-format') === null ? $format : $this->format($Input, 'output-format');
        $Ratify = $this->load((string) self::text($Input, 'config'));
        $definition = self::text($Input, 'compare-to');

        if ($Input->getOption('show') === true) {
            $Output->writeln(self::json($Ratify->printed($Input->getOption('definition-only') !== true)), OutputInterface::OUTPUT_RAW);

            return 0;
        }

        $Result = match (true) {
            $definition !== null => $this->compared($Ratify, $definition, self::text($Input, 'renames')),
            $isListing => new Result($Ratify, asked: $this->asked($Ratify, $paths, $Input->getOption('dirty') === true, self::text($Input, 'diff'))),
            default => new Result($Ratify, $this->files($Ratify, isTest: $Input->getOption('test') === true), isTest: $Input->getOption('test') === true, isRepair: $Input->getOption('repair') === true),
        };
        $Output->write($format === 'json' ? self::json($Result)."\n" : $Result->text(), options: $format === 'json' ? OutputInterface::OUTPUT_RAW : OutputInterface::OUTPUT_NORMAL);

        if ($toFile !== null) {
            self::write($this->path($toFile), $fileFormat === 'json' ? self::json($Result)."\n" : (string) new OutputFormatter()->format($Result->text()));
        }

        return $Result->isFailure() ? 1 : 0;
    }

    /** @throws InvalidArgumentException */
    private function refuseTogether(InputInterface $Input, bool $isListing): void
    {
        $given = array_values(array_filter(self::modes, fn (string $name): bool => ! in_array($Input->getOption($name), [null, false], true)));

        if (count($given) + ($isListing ? 1 : 0) > 1) {
            throw new InvalidArgumentException('Give one at a time: --'.implode(', --', $given).($isListing ? ', and paths, --dirty or --diff' : '').'.');
        }

        foreach (['renames' => 'compare-to', 'definition-only' => 'show', 'output-format' => 'output-to-file'] as $name => $needed) {
            in_array($Input->getOption($name), [null, false], true) || ! in_array($Input->getOption($needed), [null, false], true)
                || throw new InvalidArgumentException("--$name says something of --$needed, which is not given.");
        }

        $Input->getOption('show') === true && ($Input->getOption('output-to-file') !== null || $Input->getOption('format') !== 'txt')
            && throw new InvalidArgumentException('--show prints the definition as JSON, and has no result to format.');
    }

    /** @throws InvalidArgumentException */
    private function format(InputInterface $Input, string $option): string
    {
        $format = (string) self::text($Input, $option);

        return in_array($format, ['txt', 'json'], true) ? $format : throw new InvalidArgumentException("--$option may be txt or json, and not \"$format\".");
    }

    private static function text(InputInterface $Input, string $option): ?string
    {
        $value = $Input->getOption($option);

        return is_string($value) ? $value : null;
    }

    /** @return list<string> the files that were written, or that are not up to date when nothing may be */
    private function files(Ratify $Ratify, bool $isTest): array
    {
        $changed = [];

        foreach ($Ratify->files() as $path => $contents) {
            $file = "$Ratify->root/$path";

            if (is_file($file) && file_get_contents($file) === $contents) {
                continue;
            }

            $isTest || self::write($file, $contents);
            $changed[] = $path;
        }

        return $changed;
    }

    /**
     * What is asked of each file that is meant.
     *
     * @param  list<string>  $paths
     * @return array<string, list<array{class: string|null, line: int|null, checks: list<array{must: string, rule: string, tools: list<string>}>, undecided: list<array{rule: string, message: string, tools: list<string>}>}>>
     *
     * @throws InvalidArgumentException when a path is not there
     */
    private function asked(Ratify $Ratify, array $paths, bool $isDirty, ?string $branch): array
    {
        $root = str_replace('\\', '/', (string) realpath($Ratify->root));
        $from = array_map(function (string $path) use ($root): string {
            $real = realpath($this->path($path));
            $real = $real === false ? throw new InvalidArgumentException("$path is not there.") : str_replace('\\', '/', $real);

            return $real === $root ? '' : (str_starts_with($real, "$root/") ? substr($real, strlen("$root/")) : $real);
        }, $paths);
        $Git = new Git($Ratify->root);
        $changed = match (true) {
            $branch !== null => $Git->since($branch),
            $isDirty => $Git->dirty(),
            default => null,
        };
        $all = $Ratify->askedByFile();
        $meant = $changed === null
            // A file that is not in `namespaces` is not one of them, and is shown to be asked nothing.
            ? [...array_keys($all), ...array_filter($from, fn (string $path): bool => is_file(Place::isAbsolute($path) ? $path : "$root/$path"))]
            : array_filter($changed, fn (string $path): bool => str_ends_with($path, '.php') && is_file("$root/$path"));
        $asked = [];

        foreach ($meant as $path) {
            if ($from === [] || array_any($from, fn (string $place): bool => Place::isWithin((string) $path, $place))) {
                $asked[(string) $path] = $all[$path] ?? [];
            }
        }

        ksort($asked, SORT_STRING);

        return $asked;
    }

    private function compared(Ratify $Ratify, string $definition, ?string $renames): Result
    {
        $path = $this->path($definition);
        is_file($path) || throw new InvalidArgumentException("$definition is not there.");
        $before = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
        is_array($before) || throw new InvalidArgumentException("$definition is not a definition.");

        return new Result($Ratify, Difference: new Difference($before, $Ratify->printed(), $renames === null ? [] : $this->renames($renames)));
    }

    /**
     * @return array<string, string> new path by old path
     *
     * @throws InvalidArgumentException when the file is not there
     */
    private function renames(string $file): array
    {
        $path = $file === '-' ? 'php://stdin' : $this->path($file);
        $file === '-' || is_file($path) || throw new InvalidArgumentException("$file is not there.");
        $renames = [];

        foreach (explode("\n", (string) file_get_contents($path)) as $line) {
            // `R`, how much of it is the same, and the two paths.
            if (preg_match('/^R\d*\t([^\t]+)\t([^\t\r]+)\r?$/', $line, $matches) === 1) {
                $renames[$matches[1]] = $matches[2];
            }
        }

        return $renames;
    }

    /** @throws InvalidArgumentException when it is not there */
    private function load(string $file): Ratify
    {
        $path = $this->path($file);

        return is_file($path) ? Ratify::load($path) : throw new InvalidArgumentException("$file is not there.");
    }

    private function path(string $file): string
    {
        return Place::isAbsolute($file) ? $file : "$this->directory/$file";
    }

    /** @throws RuntimeException when it cannot be written */
    private static function write(string $file, string $contents): void
    {
        is_dir(dirname($file)) || @mkdir(dirname($file), recursive: true);
        @file_put_contents($file, $contents) !== false || throw new RuntimeException("$file cannot be written.");
    }

    private static function json(mixed $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
