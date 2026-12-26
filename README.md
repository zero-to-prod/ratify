# Zerotoprod\Ratify

![](art/logo.png)

[![Repo](https://img.shields.io/badge/github-gray?logo=github)](https://github.com/zero-to-prod/ratify)
[![GitHub Actions Workflow Status](https://img.shields.io/github/actions/workflow/status/zero-to-prod/ratify/test.yml?label=test)](https://github.com/zero-to-prod/ratify/actions)
[![GitHub Actions Workflow Status](https://img.shields.io/github/actions/workflow/status/zero-to-prod/ratify/backwards_compatibility.yml?label=backwards_compatibility)](https://github.com/zero-to-prod/ratify/actions)
[![Packagist Downloads](https://img.shields.io/packagist/dt/zero-to-prod/ratify?color=blue)](https://packagist.org/packages/zero-to-prod/ratify/stats)
[![php](https://img.shields.io/packagist/php-v/zero-to-prod/ratify.svg?color=purple)](https://packagist.org/packages/zero-to-prod/ratify/stats)
[![Packagist Version](https://img.shields.io/packagist/v/zero-to-prod/ratify?color=f28d1a)](https://packagist.org/packages/zero-to-prod/ratify)
[![License](https://img.shields.io/packagist/l/zero-to-prod/ratify?color=pink)](https://github.com/zero-to-prod/ratify/blob/main/LICENSE.md)
[![wakatime](https://wakatime.com/badge/github/zero-to-prod/ratify.svg)](https://wakatime.com/badge/github/zero-to-prod/ratify)
[![Hits-of-Code](https://hitsofcode.com/github/zero-to-prod/ratify?branch=main)](https://hitsofcode.com/github/zero-to-prod/ratify/view?branch=main)

## Contents

- [Introduction](#introduction)
- [Requirements](#requirements)
- [Installation](#installation)
- [Documentation Publishing](#documentation-publishing)
    - [Automatic Documentation Publishing](#automatic-documentation-publishing)
- [Usage](#usage)
- [Local Development](#local-development)
- [Contributing](#contributing)

## Introduction

One definition of an architecture, for every tool that checks it.

A project says once which folders it has, what the classes in each are held to, and what is exempt and why. Each tool, such as a
static analyser, a refactoring tool or a test runner, reads that definition through a small plugin. The definition can be printed as JSON
and compared with another, which says what became weaker.

The package names no tool, and has no plugin of its own. It needs only PHP and `symfony/finder`, and `zero-to-prod/package-helper` for the
script that publishes this document.

## Requirements

- PHP 8.4 or higher.

## Installation

Install `Zerotoprod\Ratify` via [Composer](https://getcomposer.org/):

```bash
composer require --dev zero-to-prod/ratify
```

This will add the package to your project’s dependencies and create an autoloader entry for it.

## Documentation Publishing

You can publish this README to your local documentation directory.

This can be useful for providing documentation for AI agents.

This can be done using the included script:

```bash
# Publish to default location (./docs/zero-to-prod/ratify)
vendor/bin/zero-to-prod-ratify

# Publish to custom directory
vendor/bin/zero-to-prod-ratify /path/to/your/docs
```

#### Automatic Documentation Publishing

You can automatically publish documentation by adding the following to your `composer.json`:

```json
{
  "scripts": {
    "post-install-cmd": [
      "zero-to-prod-ratify"
    ],
    "post-update-cmd": [
      "zero-to-prod-ratify"
    ]
  }
}
```


## Usage

List the folders in an enum, by namespace. A `<Name>` is one segment that may be anything.

```php
enum Layer: string
{
    case rules = 'Acme\Rules';
    case calls = 'Acme\Integrations\<System>\Read';
}
```

Return the definition from a file, such as `architecture.php` at the root of the project:

```php
use Zerotoprod\Ratify\Architecture;
use Zerotoprod\Ratify\Exemption;

return new Architecture(
    root: __DIR__,
    layers: Layer::class,
    namespace: 'Acme',
    path: 'src',
    shapes: [
        Layer::rules->value => ['final' => true, 'readonly' => true, 'suffix' => 'Rule'],
        Layer::calls->value => ['final' => true, 'mayUse' => ['Acme\Integrations\<System>\<System>Client']],
    ],
    planted: ['tests/Fixtures'],
    exemptions: [
        new Exemption(['checker.final'], in: ['Acme\Rules\OpenRule'], because: 'Others extend it.'),
    ],
    plugins: [
        new Checker(paths: ['src']),
        new CheckerRule('checker.final'),
    ],
);
```

It refuses a folder, class, path or rule that is not there, and an option of a shape that it does not know.

### Shapes

Each entry of `shapes` says what the classes of a folder are held to. Of several that cover a class, the most specific wins, option by option.
Two that are as specific, stand for the same folder and differ are refused, as only their order would settle it.

A plugin can bring one too, as a `Shape`:

```php
new Shape(Layer::rules, ['readonly' => true])
```

- Two for one folder become one that has the options of both. Two values for one option are refused. In `parameters`, that is asked of `inject` and `order` apart
- `<System>` and `<Region>` stand for the same segment, so the names do not have to agree
- Only `shapes` may loosen. A `Shape` of a plugin with `except`, `fix`, `coversBelow` or `withoutClass` is refused
- `optional` lets a folder be missing, when all that have a shape for it say so
- A tool that checks them is an `Adapter` with `Shape::class` in `reads()`. It takes them as rules, from `$Architecture->allRules()` or `resolution()`, where what wins is settled
- What no adapter supports is refused, as an option that nothing checks would do nothing

### Plugins

Everything in `plugins` is registered the same way, and in any order:

| | Implements | Example |
|---|---|---|
| A value that a tool reads | `Contribution` | `new CheckerRule('final', ['strict' => true])` |
| A tool | `Tool` | `new Checker(paths: ['src'])` |
| A preset, which brings others | `Plugin` | `new StrictClasses` |

`plugins()` returns what a plugin brings with it, which may be a preset too. `reads()` of a tool names the types it reads, which
`$Architecture->PluginSet->read(CheckerRule::class)` gives it, or every contribution of an interface.

```php
final readonly class CheckerRule implements Contribution
{
    use MustAgree;

    /** @param  array<string, mixed>  $options */
    public function __construct(public string $name, public array $options = []) {}

    public function plugins(): array
    {
        return [];
    }

    public function key(): string
    {
        return $this->name;
    }
}
```

Those of one class with one key become one, by `combine()`. With `MustAgree`, one given twice counts once, and two that differ are refused.
Also refused are a contribution that no tool reads, two tools with one name, and a plugin that brings itself.

What else a tool can do is an interface of its own:

| Interface | For a tool |
|---|---|
| `Adapter` | That checks rules, those of `shapes` and of `rules:`. A rule that none supports is refused |
| `OwnsRules` | Whose rules an exemption may name. `Architecture::exempt()` gives it the paths that each is off in |
| `WritesFiles` | That cannot read PHP. `Architecture::files()` has what to write for it |

The configuration file of the tool loads the definition and asks for the tool:

```php
$Architecture = Architecture::load(__DIR__.'/architecture.php');
$Checker = $Architecture->plugin(Checker::class);
```

### Upgrading from 1.x

`shapes:` and the JSON are as they were. What changes is how a tool learns what to check:

| Gone | Instead |
|---|---|
| `EnforcesShapes` | `Adapter`, whose `supports()` is asked of each rule, those of `shapes` too |
| `Architecture::unchecked()` | The definition is refused when no adapter supports what a shape asks |
| `Shapes::held()`, `below()`, `shapeOf()`, `nearest()`, `all` | `Architecture::allRules()` and `resolution()` |
| `Shapes::matching()` | `Shapes::classes`, the class that each file is named for |
| `Shapes::load()` | `Architecture::load()->Shapes`, or `new Shapes(...)` |

### Comparing two definitions

```php
use Zerotoprod\Ratify\Difference;

$before = json_decode(file_get_contents('before.json'), true); // json_encode($Architecture) of an earlier commit
echo new Difference($before, $Architecture->jsonSerialize());
```

It prints what is weaker, or may be, and then what is stronger or neutral. It prints nothing when nothing differs.

### Moving a folder

`new FolderMove($Architecture, 'rules', 'Acme\Decisions')` moves the folder of a case with `move()`. Its `classes` has the new name of each
class, for a tool that renames, `naming()` finds the files to give that tool, and `left()` lists what still has the old name.

## Local Development

The checks run on PHP 8.4, the oldest version supported, so that nothing newer is used by mistake:

```bash
docker build --target composer --tag ratify-8.4 docker/8.4
docker run --rm --volume "$PWD":/app ratify-8.4 composer update
docker run --rm --volume "$PWD":/app ratify-8.4 composer check # changes nothing
docker run --rm --volume "$PWD":/app ratify-8.4 composer fix
```

## Contributing

Contributions, issues, and feature requests are welcome!
Feel free to check the [issues](https://github.com/zero-to-prod/ratify/issues) page if you want to contribute.

1. Fork the repository.
2. Create a new branch (`git checkout -b feature-branch`).
3. Commit changes (`git commit -m 'Add some feature'`).
4. Push to the branch (`git push origin feature-branch`).
5. Create a new Pull Request.
