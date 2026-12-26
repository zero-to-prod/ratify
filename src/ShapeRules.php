<?php

namespace Zerotoprod\Ratify;

use Zerotoprod\Ratify\Selectors\AllOf;
use Zerotoprod\Ratify\Selectors\AnyOf;
use Zerotoprod\Ratify\Selectors\In;
use Zerotoprod\Ratify\Selectors\Kind as OfKind;
use Zerotoprod\Ratify\Selectors\Named;
use Zerotoprod\Ratify\Selectors\Not;

/**
 * `shapes` as rules that only add. Where a shape gives way to another, its selector leaves that out, so that one rule holds for a
 * class and an option, as with Shapes::held().
 *
 * @internal
 *
 * @phpstan-import-type Options from Shape
 */
final readonly class ShapeRules
{
    /** The options that are asked of every declaration, and not of classes alone. */
    private const array ofAll = ['kind', 'mayUse', 'mayNotUse', 'usedOnlyBy'];

    /** @var array<string, Options> as they were written, by the namespace with its `<Name>`s */
    private array $written;

    /** @var array<string, string> the namespace with `*`, by the one with its `<Name>`s */
    private array $patterns;

    public function __construct(private Shapes $Shapes)
    {
        /** @var array<string, Options> $written */
        $written = $Shapes->written;
        $this->written = $written;
        $this->patterns = array_combine(array_keys($written), array_keys($Shapes->shapes));
    }

    /** @return list<Rule> by name */
    public function rules(): array
    {
        $rules = [];

        foreach ($this->written as $folder => $shape) {
            $fix = $shape['fix'] ?? true;

            foreach (array_diff_key($shape, array_flip([...Shapes::modifiers, 'classes', 'onlyHere'])) as $option => $value) {
                foreach (self::expectations($option, $value, $folder) as $suffix => $Expectation) {
                    $rules[] = $this->rule("$folder.$suffix", $this->selector($folder, $option), $Expectation, "$option of $folder", $fix);
                }
            }

            foreach ($shape['classes'] ?? [] as $class => $its) {
                $selectors = [new In($folder), new Named("$folder\\$class"), ...$this->replacedBy($folder, 'classes')];

                foreach (array_diff_key($its, array_flip([...Shapes::modifiers, 'classes', 'onlyHere'])) as $option => $value) {
                    foreach (self::expectations($option, $value, "$folder\\$class") as $suffix => $Expectation) {
                        $kind = in_array($option, self::ofAll, true) ? [] : [new OfKind(Kind::Class_)];
                        $rules[] = $this->rule("$folder.classes.$class.$suffix", new AllOf(...$selectors, ...$kind), $Expectation, "$option of $folder\\$class", $fix);
                    }
                }
            }
        }

        $rules = [...$rules, ...$this->onlyHere()];
        usort($rules, fn (Rule $one, Rule $other): int => strcmp($one->name, $other->name));

        return $rules;
    }

    private function rule(string $name, Selector $Selector, Expectation $Expectation, string $asked, bool $fix): Rule
    {
        // Whether a folder has classes is coverage, and no rule of one fails for want of them.
        return new Rule($name, $Selector, [$Expectation], "shapes asks $asked", fix: $fix, optional: true);
    }

    /** @return array<string, Expectation> by what ends the name of its rule. None when the value asks nothing */
    private static function expectations(string $option, mixed $value, string $self): array
    {
        /** @var list<string> $list */
        $list = is_array($value) && array_is_list($value) ? $value : [];
        $text = is_string($value) ? $value : '';

        if ($option === 'parameters') {
            /** @var array{inject?: array<string, string>, order?: list<string>} $value */
            return [
                ...($value['inject'] ?? []) === [] ? [] : ['parameters.inject' => new Expectations\ParametersInjected($value['inject'])],
                ...($value['order'] ?? []) === [] ? [] : ['parameters.order' => new Expectations\ParametersOrdered($value['order'])],
            ];
        }

        $Expectation = match ($option) {
            'kind' => new Expectations\IsKind($text),
            'final' => $value === true ? new Expectations\IsFinal : null,
            'readonly' => $value === true ? new Expectations\IsReadonly : null,
            'invokable' => $value === true ? new Expectations\IsInvokable : null,
            'constructor' => $value === false ? new Expectations\HasNoConstructor : null,
            'extends' => $value === false ? new Expectations\ExtendsNothing : ($value === null ? null : new Expectations\Extending($text)),
            'implements' => new Expectations\Implementing($text),
            'traits' => $list === [] ? null : new Expectations\UsesTraits($list),
            'attributes' => $list === [] ? null : new Expectations\HasAttributes($list),
            'withoutAttributes' => $list === [] ? null : new Expectations\LacksAttributes($list),
            'suffix' => new Expectations\HasSuffix($text),
            'withoutSuffix' => new Expectations\LacksSuffix($text),
            'methods' => $list === [] ? null : new Expectations\HasMethods($list),
            'publicMethods' => new Expectations\NoPublicMethodsBesides($list),
            'returns' => new Expectations\Returns($text),
            // A folder may use itself.
            'mayUse' => new Expectations\MayUse([$self, ...$list]),
            'mayNotUse' => $list === [] ? null : new Expectations\MayNotUse($list),
            default => new Expectations\UsedOnlyBy($list),
        };

        return $Expectation === null ? [] : [$option => $Expectation];
    }

    /** What the folder holds to the option: what is in it, without its exceptions and what another shape takes over. */
    private function selector(string $folder, string $option): Selector
    {
        $selectors = [new In($folder), ...$this->excepted($this->written[$folder], $option), ...$this->replacedBy($folder, $option)];

        foreach ($this->written as $deeper => $shape) {
            if (! $this->isDeeper($deeper, $folder) || ! array_key_exists($option, $shape)) {
                continue;
            }

            $value = $shape[$option] ?? null;

            // The same value asks the same, unless it has names, or says the folder itself as `mayUse` does.
            if ($option !== 'mayUse' && PluginSet::agree($value, $this->written[$folder][$option] ?? null)
                && ($shape['fix'] ?? true) === ($this->written[$folder]['fix'] ?? true) && ! str_contains(json_encode($value, JSON_THROW_ON_ERROR), '<')) {
                continue;
            }

            $excepted = $this->excepted($shape, $option);
            // Its names are its own, and not those of this folder that are written the same.
            $hasNames = array_any($excepted, fn (Selector $Selector): bool => $Selector->mentions() !== []);
            $held = [new In((string) preg_replace('/<(\w+)>/', $hasNames ? '<deeper_$1>' : '*', $deeper))];

            foreach ($excepted as $Selector) {
                $held[] = $hasNames ? self::renamed($Selector) : $Selector;
            }

            $held = [...$held, ...$this->replacedBy($deeper, $option)];
            $selectors[] = new Not(count($held) === 1 ? $held[0] : new AllOf(...$held));
        }

        if (! in_array($option, self::ofAll, true)) {
            $selectors[] = new OfKind(Kind::Class_);
        }

        return count($selectors) === 1 ? $selectors[0] : new AllOf(...$selectors);
    }

    /** A selector of exceptions, with each `<Name>` under the name that the deeper folder has for it. */
    private static function renamed(Selector $Selector): Selector
    {
        $names = $Selector->mentions();

        return $Selector->bind(array_combine($names, array_map(fn (string $name): string => "<deeper_$name>", $names)));
    }

    /**
     * @param  Options  $shape
     * @return list<Selector> none, or one that leaves the exceptions out
     */
    private function excepted(array $shape, string $option): array
    {
        $except = $shape['except'] ?? [];
        /** @var list<string> $names */
        $names = [...array_filter($except, is_int(...), ARRAY_FILTER_USE_KEY), ...(array) ($except[$option] ?? [])];
        // Shapes compares them as they are written, so that one with a `*` exempts nothing.
        $names = array_filter($names, fn (string $name): bool => ! str_contains($name, '*'));
        $selectors = [];

        foreach ($names as $name) {
            array_push($selectors, new Named($name), new In($name));
        }

        return $selectors === [] ? [] : [new Not(new AnyOf(...$selectors))];
    }

    /**
     * A folder that is written out replaces what a pattern for it, as deep, says of an option, with its exceptions.
     *
     * @return list<Selector>
     */
    private function replacedBy(string $folder, string $option): array
    {
        $selectors = [];
        $pattern = $this->patterns[$folder];

        foreach ($this->written as $other => $shape) {
            $its = $this->patterns[$other];

            if (str_contains($pattern, '*') && ! str_contains($its, '*') && array_key_exists($option, $shape)
                && substr_count($its, '\\') === substr_count($pattern, '\\') && $this->overlaps($its, $pattern)) {
                $selectors[] = new Not(new In($other));
            }
        }

        return $selectors;
    }

    private function isDeeper(string $other, string $folder): bool
    {
        return substr_count($this->patterns[$other], '\\') > substr_count($this->patterns[$folder], '\\')
            && $this->overlaps($this->patterns[$other], $this->patterns[$folder]);
    }

    /** Whether there may be a class below both, segment by segment as far as both go. */
    private function overlaps(string $one, string $other): bool
    {
        $others = explode('\\', $other);

        foreach (explode('\\', $one) as $index => $segment) {
            $its = $others[$index] ?? '*';

            if ($segment !== $its && ! str_contains("$segment$its", '*')) {
                return false;
            }
        }

        return true;
    }

    /** @return list<Rule> what each folder on disk keeps to those that have the same value */
    private function onlyHere(): array
    {
        $rules = [];

        foreach ($this->Shapes->all as $folder => $shape) {
            foreach ($shape['onlyHere'] ?? [] as $option) {
                $value = self::valueOf($shape, $option);

                if ($value === null) {
                    continue;
                }

                $homes = [];

                foreach ($this->Shapes->all as $namespace => $other) {
                    if (self::valueOf($other, $option) === $value) {
                        $homes[] = new In($namespace);
                    }
                }

                $Expectation = match ($option) {
                    'kind' => new Expectations\MayNotBeKind($value),
                    'suffix' => new Expectations\MayNotHaveSuffix($value),
                    'extends' => new Expectations\MayNotExtend($value),
                    default => new Expectations\MayNotImplement($value),
                };
                $rules[] = $this->rule("$folder.onlyHere.$option", new Not(new AnyOf(...$homes)), $Expectation, "onlyHere $option of $folder", $shape['fix'] ?? true);
            }
        }

        return $rules;
    }

    /**
     * An enum of strings is an enum too.
     *
     * @param  Options  $shape
     */
    private static function valueOf(array $shape, string $option): ?string
    {
        $value = $shape[$option] ?? null;

        return is_string($value) ? ($value === 'string enum' && $option === 'kind' ? 'enum' : $value) : null;
    }
}
