<?php

namespace Tests\Interop\Deptrac;

use Deptrac\Deptrac\Contract\Config\AnalyserConfig;
use Deptrac\Deptrac\Contract\Config\Collector\BoolConfig;
use Deptrac\Deptrac\Contract\Config\Collector\PhpInteralConfig;
use Deptrac\Deptrac\Contract\Config\CollectorConfig;
use Deptrac\Deptrac\Contract\Config\CollectorType;
use Deptrac\Deptrac\Contract\Config\DeptracConfig;
use Deptrac\Deptrac\Contract\Config\EmitterType;
use Deptrac\Deptrac\Contract\Config\Layer;
use Deptrac\Deptrac\Contract\Config\Ruleset;
use LogicException;
use Zerotoprod\Ratify\Expectations\MayNotUse;
use Zerotoprod\Ratify\Expectations\MayUse;
use Zerotoprod\Ratify\Expectations\UsedOnlyBy;
use Zerotoprod\Ratify\ExternalTool;
use Zerotoprod\Ratify\Ratify;
use Zerotoprod\Ratify\Subject;
use Zerotoprod\Ratify\Undecided;

/**
 * A layer for each class, and one for each thing that it may not use. Deptrac refuses a use when any layer of what is used is not
 * allowed, so what is forbidden is said, and not what is allowed.
 */
final class Layers
{
    public const array checks = [MayNotUse::class, MayUse::class, UsedOnlyBy::class];

    public static function configure(DeptracConfig $Config, Ratify $Ratify, string $cache): void
    {
        // What each class may not use, or each file without one, by its path.
        /** @var array<string, list<Layer>> $denied */
        $denied = [];
        /** @var array<string, string> $users the class of each, or '' */
        $users = [];

        foreach ($Ratify->Subjects->all() as $Subject) {
            $users[self::nameOf($Subject)] = (string) $Subject->class;
        }

        $Asked = $Ratify->checks($Ratify->tool(ExternalTool::class));
        // A configuration has no word for it, and to leave it out would be a pass.
        $Asked->undecided === [] || throw new LogicException(implode("\n", array_map(fn (Undecided $Undecided): string => "{$Undecided->Subject->path}: $Undecided->rule: $Undecided->message", $Asked->undecided)));

        foreach ($Asked->bounds as $index => $Bound) {
            $Expectation = $Bound->Expectation;
            $class = (string) $Bound->Subject->class;
            $name = self::nameOf($Bound->Subject);

            if ($Expectation instanceof MayUse) {
                $denied[$name][] = Layer::withName("$index $Bound->rule")->collectors(...self::allBut($class === '' ? $Expectation->values : [$class, ...$Expectation->values]));
            } elseif ($Expectation instanceof MayNotUse) {
                $denied[$name][] = Layer::withName("$index $Bound->rule")->collectors(...self::any($Expectation->values));
            } elseif ($Expectation instanceof UsedOnlyBy) {
                $Layer = Layer::withName("$index $Bound->rule")->collectors(...self::any([$class]));

                foreach ($users as $user => $its) {
                    $Bound->allows($its) || $denied[$user][] = $Layer;
                }
            }
        }

        $layers = [];

        foreach ($denied as $all) {
            foreach ($all as $Layer) {
                $layers[$Layer->name] = $Layer;
            }
        }

        $own = array_map(fn (string $class): Layer => Layer::withName("user $class")->collectors(str_ends_with($class, '.php')
            ? new Raw(CollectorType::TYPE_DIRECTORY, '/'.preg_quote($class, '#').'$')
            : new Raw(CollectorType::TYPE_CLASS_NAME_REGEX, '/^'.preg_quote($class, '/').'$/')), array_keys($denied));
        $every = [...$own, ...array_values($layers)];
        $rulesets = [];

        foreach ($every as $Layer) {
            $not = $denied[str_starts_with($Layer->name, 'user ') ? substr($Layer->name, 5) : ''] ?? [];
            $rulesets[] = Ruleset::forLayer($Layer)->accesses(...array_filter($every, fn (Layer $Other): bool => ! in_array($Other, $not, true)));
        }

        $Config->paths(...array_map(fn (string $path): string => "$Ratify->root/$path", array_values($Ratify->Source->roots)))
            ->cacheFile($cache)
            ->analyser(AnalyserConfig::create([EmitterType::CLASS_TOKEN, EmitterType::FUNCTION_CALL, EmitterType::FUNCTION_TOKEN, EmitterType::FILE_TOKEN]))
            ->layers(...$every)
            ->rulesets(...$rulesets);
    }

    private static function nameOf(Subject $Subject): string
    {
        return $Subject->class ?? $Subject->path;
    }

    /**
     * @param  list<string>  $values
     * @return list<CollectorConfig>
     */
    private static function any(array $values): array
    {
        return [new Raw(CollectorType::TYPE_CLASS_NAME_REGEX, '/'.self::regex($values).'/i'), new Raw(CollectorType::TYPE_FUNCTION_NAME, self::regex($values))];
    }

    /**
     * Without what PHP itself declares, which is always allowed.
     *
     * @param  list<string>  $values
     * @return list<CollectorConfig>
     */
    private static function allBut(array $values): array
    {
        return [
            BoolConfig::create([new Raw(CollectorType::TYPE_CLASS_NAME_REGEX, '/.*/')], [new Raw(CollectorType::TYPE_CLASS_NAME_REGEX, '/'.self::regex($values).'/i'), PhpInteralConfig::create('.*')]),
            BoolConfig::create([new Raw(CollectorType::TYPE_FUNCTION_NAME, '.*')], [new Raw(CollectorType::TYPE_FUNCTION_NAME, self::regex($values)), PhpInteralConfig::create('.*')]),
        ];
    }

    /**
     * As Ratify::names() takes them.
     *
     * @param  list<string>  $values
     */
    private static function regex(array $values): string
    {
        $any = array_map(fn (string $value): string => str_replace('\*', '[^\\\\]*', preg_quote($value, '/')), $values);

        return '^(?:'.implode('|', $any).')(?:$|\\\\)';
    }
}
