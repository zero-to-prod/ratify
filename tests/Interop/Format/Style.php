<?php

namespace Tests\Interop\Format;

use PhpCsFixer\Fixer\ArrayNotation\ArraySyntaxFixer;
use Zerotoprod\Ratify\DisabledRule;
use Zerotoprod\Ratify\OwnsRules;
use Zerotoprod\Ratify\Ratify;
use Zerotoprod\Ratify\WritesFiles;

/**
 * A formatter, which checks nothing that is asked of classes, and has rules of its own. Of the three, only ECS can have one rule off in one
 * place. The other two pass over a file as a whole, so all that may be named of them is the tool.
 */
final readonly class Style implements OwnsRules, WritesFiles
{
    public function __construct(private string $name) {}

    public function key(): string
    {
        return $this->name;
    }

    public function reads(): array
    {
        return [];
    }

    public function owns(string $rule, Ratify $Ratify): bool
    {
        return $rule === ($this->name === 'ecs' ? ArraySyntaxFixer::class : $this->name);
    }

    public function settings(Ratify $Ratify): array
    {
        return ['rules' => $this->name === 'mago' ? [] : ['array_syntax']];
    }

    public function files(Ratify $Ratify): array
    {
        $paths = array_map(fn (DisabledRule $DisabledRule): string => $DisabledRule->path, $Ratify->disabledRulesFor($this));

        return match ($this->name) {
            'pint' => ['pint.json' => self::json([
                'preset' => 'empty',
                'rules' => ['array_syntax' => ['syntax' => 'short']],
                'notPath' => array_map(fn (string $path): string => '#^'.preg_quote($path, '#').'(/|$)#', $paths),
            ])],
            'mago' => ['mago.toml' => "php-version = \"8.4.0\"\n\n[source]\npaths = [\"src\"]\n\n[formatter]\nexcludes = ".self::json($paths)."\n"],
            // It reads PHP, so it may as well ask by itself.
            default => ['ecs.php' => "<?php\n\nreturn \\Symplify\\EasyCodingStandard\\Config\\ECSConfig::configure()->withPaths([__DIR__.'/src'])->withCache(__DIR__.'/cache')\n    ->withConfiguredRule(\\"
                .ArraySyntaxFixer::class."::class, ['syntax' => 'short'])->withSkip([\\".ArraySyntaxFixer::class.'::class => '
                .self::json(array_map(fn (string $path): string => "$Ratify->root/$path", $paths))."]);\n"],
        };
    }

    /** @param  array<array-key, mixed>  $values */
    private static function json(array $values): string
    {
        return json_encode($values, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }
}
