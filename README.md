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

Enforces patterns on your codebase.

## Installation

Install `Zerotoprod\Ratify` via [Composer](https://getcomposer.org/):

```bash
composer require --dev zero-to-prod/ratify
```

## Documentation Publishing

You can publish this README to your local documentation directory.

This can be useful for providing documentation for AI agents.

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

Return the definition from `ratify.php`, at the root of the project. The least that is useful is one shape and one tool:

```php
return new Ratify(__DIR__, [new Shape('Acme\Rules', new IsFinal), new Checker(['src'])]);
```

All that is wrong with it is said at once, in an `InvalidDefinition`. What takes a look at the project to find, such as a folder that is not there
or a file in no folder, is in its problems. **Run this in CI from the first day**, as nothing else reports a misspelled folder:

```bash
vendor/bin/ratify --test
```

### The command

```bash
vendor/bin/ratify                          # writes what the tools want written, and lists the problems
vendor/bin/ratify --test                   # writes nothing, and fails when a file is not up to date
vendor/bin/ratify --repair                 # writes, and fails when it wrote anything
vendor/bin/ratify src/Rules                # what is asked of each class there, and by which tools
vendor/bin/ratify --dirty                  # the same, for files with uncommitted changes
vendor/bin/ratify --diff=main              # the same, for files changed since branching off main
vendor/bin/ratify --show                   # the definition as JSON
vendor/bin/ratify --baseline=before.json   # what changed since, and fails when something is weaker, or may be
```

It exits with 0, with 1 when it found something, and with 2 when it could not look. `--config=` names another definition than `ratify.php`,
`--format=json` gives the result as JSON, and `--output-to-file=`, with an `--output-format=` of its own, writes it to a file too.

**It checks no code, and does not run the tools that do.** A pass says that the definition has no problems, and names what still has to run. A list of
paths never narrows the problems, as a folder that is missing is in no file that has changed. Run them all with scripts of `composer.json`:

```json
{
  "scripts": {
    "check": ["ratify --test", "phpstan analyse", "rector process --dry-run", "pint --test"],
    "fix": ["ratify", "rector process", "pint"]
  }
}
```

In `fix` the order matters: the configuration is written first, and the formatter runs last. Composer stops at the first that fails, so CI that
should show every failure runs them as separate steps.

### A whole one

`Checker`, `DependencyChecker` and `StrictClasses` stand for your tools and presets, as this package brings none.

```php
<?php

use Acme\Handlers\Handler;
use Acme\Integrations\Google\Read\BatchCall;
use Acme\Rules\OpenRule;
use Acme\Architecture\Checker;
use Acme\Architecture\CheckerRule;
use Acme\Architecture\DependencyChecker;
use Acme\Architecture\Layer;
use Acme\Architecture\StrictClasses;
use Zerotoprod\Ratify\Covers;
use Zerotoprod\Ratify\Except;
use Zerotoprod\Ratify\Exemption;
use Zerotoprod\Ratify\Expectations\HasSuffix;
use Zerotoprod\Ratify\Expectations\IsFinal;
use Zerotoprod\Ratify\Expectations\IsReadonly;
use Zerotoprod\Ratify\Expectations\LacksSuffix;
use Zerotoprod\Ratify\Expectations\MayUse;
use Zerotoprod\Ratify\Ratify;
use Zerotoprod\Ratify\Replace;
use Zerotoprod\Ratify\Rule;
use Zerotoprod\Ratify\Selectors\AllOf;
use Zerotoprod\Ratify\Selectors\Implementing;
use Zerotoprod\Ratify\Selectors\In;
use Zerotoprod\Ratify\Selectors\Not;
use Zerotoprod\Ratify\Shape;
use Zerotoprod\Ratify\Without;

return new Ratify(
    root: __DIR__,
    define: [
        // What the classes of a folder are held to. For each expectation, the nearest folder wins.
        new Shape(Layer::rules, [new IsFinal, new IsReadonly, new HasSuffix('Rule')], because: 'A rule is a value.'),
        new Shape('Acme\Integrations', new MayUse('Acme\Integrations', 'Psr\Http')),
        new Shape(
            'Acme\Integrations\<System>\Read',
            // A folder that may use itself says so.
            [new IsFinal, new MayUse('Acme\Integrations\<System>\Read', 'Acme\Integrations\<System>\<System>Client')],
            // Given back to the folder above, for a reason. It may still use only what Acme\Integrations may.
            except: new Except(BatchCall::class, because: 'It reads from two systems.', of: MayUse::class),
        ),
        // Switches off what a folder above asks.
        new Shape('Acme\Rules\Legacy', without: new Without([IsReadonly::class, HasSuffix::class], because: 'It is older than the rule.')),
        // The folders that are accounted for, whatever is asked of them. A file anywhere else is reported.
        new Covers([Layer::rules, 'Acme\Integrations', 'Acme\Handlers', 'Acme\Generated', 'Acme\Tests']),

        // What a folder cannot say. A rule only adds, and an Exemption has to name it. A string or case as the selector means In.
        new Rule(
            'handlers.suffix',
            new AllOf(new Implementing(Handler::class), new Not(new In('Acme\Tests'))),
            new HasSuffix('Handler'),
            because: 'The router finds them by name.',
        ),
        new Rule('rules.only-here', new Not(new In(Layer::rules)), new LacksSuffix('Rule'), because: 'The name says where it is.'),

        // What is off, where, and why. Of this definition, or of a tool.
        new Exemption(IsFinal::class, in: OpenRule::class, because: 'Others extend it.'),
        new Exemption('checker.strict', in: ['src/Generated', Layer::rules], because: 'Written by a generator.'),

        // The tools, what they read, and presets.
        new Checker(paths: ['src', 'tests']),
        new DependencyChecker(paths: ['src']),
        new StrictClasses('Acme'),
        // Takes the place of what a preset brings. Without this, two that differ are refused.
        new Replace(new CheckerRule('checker.strict', ['level' => 2]), because: 'The older code is not ready for more.'),
    ],
    source: ['Acme' => 'src', 'Acme\Tests' => 'tests'],
    planted: ['tests/Fixtures'],
);
```

`source` is a folder for each namespace, as Composer has it. Without it, it is `autoload.psr-4` of `composer.json`. An enum may name the folders, such
as `Layer::rules` for `Acme\Rules`, and its cases are taken wherever a folder is. `<System>` is one segment that may be anything.

### Shape or Rule

| | `Shape` | `Rule` |
|---|---|---|
| Is on | a folder, and those below it | whatever a selector finds |
| Several for one class | the nearest wins, for each expectation | all apply |
| Is loosened by | a shape below, `without`, `except` or an `Exemption` of the expectation | an `Exemption` that names it |

- An expectation means the same in both, and is asked of the kinds that it is for: `IsFinal` of classes, `HasSuffix` of interfaces too
- What wins is decided by slot, and the nearest takes the place of all of it: `MayNotUse('Http')` below `MayNotUse('Db')` allows `Db` again. Name both,
  or use a `Rule` for what is to hold everywhere
- `except` gives classes back to the folder above. An `Exemption` switches off
- After `without`, a nearer folder can ask again. After an `Exemption`, it cannot
- `without` does not reach what a `Rule` asks
- A name that is written out comes before a `<Name>`. When two are as near and differ, what they ask is undecided, which is a problem and not a pass
- Without a `Covers`, nothing is said of files in other folders

What loosens says of what, where and why, in the same words. What it says and does nothing is a problem:

```php
new Exemption(of: IsFinal::class, in: 'Acme\Rules\OpenRule', because: 'Others extend it.'),
new Except(in: 'Acme\Rules\OpenRule', because: 'Others extend it.', of: IsFinal::class),
new Without(of: IsFinal::class, because: 'They are mocked.'),
```

`optional: true` says that a `Shape` or `Covers` may have no folder, that a `Rule` may select nothing, and that an `Exemption` or `Without` may switch nothing
off. What an `Exemption` is in has to be there all the same.

### Expectations

Each has one slot, which has its name. Those that take several names take them one by one or as a list.

| Expectation | Takes | Is asked of |
|---|---|---|
| `IsFinal`, `IsReadonly` | | classes |
| `IsInvokable` | | all kinds |
| `HasNoConstructor` | | classes, interfaces, traits |
| `IsKind` | a `Kind`, and for an enum its `backing`, `'string'` or `'int'` | everything, also a file that declares nothing |
| `MayNotBeKind` | `Kind`s, none of which it is | everything, also a file that declares nothing |
| `HasSuffix` | one | all kinds |
| `LacksSuffix` | suffixes, none of which it has | all kinds |
| `HasAttributes`, `LacksAttributes` | attributes: each of them, or none | all kinds |
| `HasMethods` | methods, each of which it has or inherits | all kinds |
| `NoPublicMethodsBesides` | methods. A constructor is one, and inherited ones count | all kinds |
| `Returns` | a type, and the methods in `of:` | all kinds |
| `MustExtend` | one class, or `null` for no parent | classes |
| `MayNotExtend` | classes, none of which is above it | classes |
| `MustImplement`, `MayNotImplement` | interfaces: each of them, or none | classes, enums, interfaces |
| `UsesTraits` | traits, each of which it uses | classes, enums, traits |
| `ParametersInjected` | an attribute for each namespace, which a parameter of a class from there has | classes, enums, traits |
| `ParametersOrdered` | attributes, in the order in which parameters have them | classes, enums, traits |
| `MayUse`, `MayNotUse` | namespaces, classes and functions | everything, also a file that declares nothing |
| `UsedOnlyBy` | namespaces and classes. With none, nothing may use it | everything, also a file that declares nothing |

What is **used** is each class and function that code names, in a class or in a file of functions. What a docblock names is not, nor is what is imported
and not named, nor a constant of a namespace. A name means itself and all that is below it, `*` is anything within one segment, and case is ignored. A
class may always use itself, and what PHP itself declares. A type is what it means, however it is written: `?int` is `int|null`.

`schema/definition.json` has the same for a tool that is not in PHP, and `tests/Interop/Cases.php` has a case for each.

### Presets

A preset brings contributions, and may be made of others. It may change only what it brings itself: one that would replace or switch off what the
definition or another preset says is refused.

```php
final readonly class StrictClasses implements Preset
{
    public function __construct(private string $namespace) {}

    public function define(): array
    {
        return [
            new CheckerRule('checker.strict'),
            new Shape($this->namespace, new IsFinal),
            // What it brings, it may loosen.
            new Shape("$this->namespace\\Models", without: new Without(IsFinal::class, because: 'They are mocked.')),
            // With the namespace in its name, so that the preset can be given twice.
            new Rule("$this->namespace.exceptions", new AllOf(new In($this->namespace), new Extending(Exception::class)), new HasSuffix('Exception'), because: 'A catch reads better.', optional: true),
            // Only for a project that has this tool, whose classes may not be installed.
            new ForTool(Formatter::class, define: fn (): array => [new FormatterRule('imports.sorted')]),
        ];
    }
}
```

The definition may change what it brings, and says why:

```php
new StrictClasses('Acme'),
new Replace(new CheckerRule('checker.strict', ['level' => 2]), because: 'The older code is not ready.'),
new Omit(Rule::class, 'Acme.exceptions', because: 'Ours end in Error.'),
// One slot of a shape, and the rest of it stays.
new Replace(new Shape('Acme', without: new Without(IsFinal::class, because: 'They are mocked.')), because: 'Ours differ.'),
```

- Of a `Shape`, a `Replace` takes only the slots that it names, in `expect` or in `without`. What the preset adds to it later still counts
- An `Omit` of a `Shape` leaves out all of it, also what the preset adds later. `--baseline` says when that comes to be more
- A `Rule` is replaced as a whole. To change only its reason, repeat the rest, with `fix: false` when it had that
- One that matches nothing is refused, so that a preset that renames a rule says so. In a preset, both reach only what that preset brings
- `Covers` and `Exemption` are for the definition alone

### Writing a tool

| Implement | For |
|---|---|
| `Contribution` | A value that a tool reads. It needs only a `key()`: one given twice counts once, and two that differ are refused. What else it says has to be public |
| `Tool` | What reads them, by the types in `reads()`. They are printed and compared, so `settings()` has only what is of the tool itself |
| `Adapter` | A tool that checks what is asked of classes. `supports()` says what it checks, and `reaches()` where it looks |
| `Fixer` | A tool that only changes code. It never counts as one that checks, so another has to. A tool that does both implements both |
| `OwnsRules` | A tool with rules of its own, which an `Exemption` may name |
| `WritesFiles` | A tool that cannot read PHP. `ratify` writes what is in its `files()`, by path from the root |

An adapter with nothing of its own to say needs no class: `new ExternalTool('checker', supports: [IsFinal::class], paths: ['src'])` is one, in PHP or not. One
that has a class may take `new Paths($paths, $skip)` for its `reaches()`.

A tool that visits one file at a time asks for its subjects, and for what each is held to:

```php
$Ratify = Ratify::load(__DIR__.'/ratify.php');
$Checker = $Ratify->tool(Checker::class);

// With the code as an editor has it, or that of the file when it is left out.
foreach ($Ratify->subjectsIn($path, $code) as $Subject) {
    $Asked = $Ratify->checksFor($Checker, $Subject);

    foreach ($Asked->bounds as $Bound) {
        // When $Bound->Expectation is broken, report $Bound->message. $Bound->allows($symbol) answers for MayUse, MayNotUse and UsedOnlyBy
    }

    foreach ($Asked->undecided as $Undecided) {
        // Not a pass: report $Undecided->message
    }
}
```

A file that declares nothing has a subject too, whose `class` is null, as a `Rule` may ask something of it. A tool that knows what is above a class can
make the `Subject` itself, and then no file is read. A list that it leaves out means "not said", and a rule that needs it throws:

```php
new Subject($path, 'Acme\Rules\OpenRule', Kind::Class_, parents: $parents, interfaces: $interfaces, traits: $traits, attributes: $attributes, unresolved: $notFound)
```

| `Ratify` | |
|---|---|
| `checks($Adapter)` | The same for the whole project |
| `fixesFor($Fixer, $Subject)` | What a tool may change one class to: what has `fix`, is decided and is not exempt |
| `fingerprint()` | Another one whenever the definition is. A tool that keeps its results has to make them depend on it |
| `Ratify::names($value, $symbol)` | Whether a value of `MayUse`, `MayNotUse` or `UsedOnlyBy` means a class or function |
| `off($Tool)` | Where the rules of the tool itself are off, and why |
| `read($type)` | The contributions of a type. In `supports()`, `fixes()` and `owns()` it is all that may be used |
| `problems()` | What is wrong with the definition. Report it in one place, and not in each tool |

An expectation of your own implements `Expectation`, with `HoldsValue` for all but `kinds()` and `name()`, which begins with your vendor or tool. A selector
implements `Selector`, with `HoldsData` for all but `name()`, `captures()` and `match()`. Both are their properties, which have to be what the constructor
was given: they are printed, compared and filled in, and one that is worked out from another is not worked out again. A tool has to support an
expectation, so a tool that others extend reads an interface of its own for that, in `supports()`.

### A tool that is not in PHP

Name it in the definition, and it is held to what it says that it checks:

```php
new ExternalTool('depcheck', supports: [MayUse::class], paths: ['src']),
```

It reads the JSON of `vendor/bin/ratify --show`, which `schema/definition.json` describes. `asked` has a row for each thing that each class is asked, with
the `message` to report and the `line`:

```bash
vendor/bin/ratify --show | jq '.asked | map_values(map_values(map(select(.tools | index("depcheck")))))'
```

`undecided` has what cannot be said, in the same form. Report both that and an expectation that the tool does not know, as neither is a pass.

### Comparing two definitions

```bash
vendor/bin/ratify --show > before.json     # on an earlier commit
vendor/bin/ratify --baseline=before.json   # fails when something is weaker, or may be
```

A class that has moved is another file, and is not compared unless git says which:

```bash
git diff -M --name-status main | vendor/bin/ratify --baseline=before.json --renames=-
```

One that was printed with `--no-asked` is compared by what is written alone, and the result says so. In PHP, `new Difference($before, $after)->changes` has
each `Change`, with its `severity`, `subject`, `path`, `before` and `after`.

### Moving a folder

`new FolderMove($Ratify, Layer::class, 'rules', 'Acme\Decisions')` moves the folder of a case with `move()`, and edits the enum. Its `classes` has the
new name of each class, for a tool that renames, `naming()` finds the files to give that tool, and `left()` lists what still has the old name.

### Upgrading

Every definition and every tool changes, and so does the JSON, which is version 3. One of an earlier version cannot be compared with it.

| Gone | Instead |
|---|---|
| `layers`, `namespace`, `path` | `source` |
| `shapes`, `rules`, `coverage`, `plugins`, `exemptions` | `define`, one list |
| The options of a shape, such as `'suffix' => 'Rule'` | Expectations, such as `new HasSuffix('Rule')` |
| `'final' => false`, `'extends' => null` | `without: new Without(IsFinal::class, because: ...)` |
| `mayUse`, which let a folder use itself | `MayUse`, which lists the folder too |
| `onlyHere` | A `Rule` with `Not(In(...))` |
| `classes` of a shape | `classes` of a `Covers`, and a `Rule` with `Named` for what is asked of one |
| `Returns('int')` | `Returns('int', of: 'handle')`, which names the methods |
| `Coverage`, `coversBelow`, `optional`. Every shape accounted for its folder | `Covers`, and nothing else |
| An exemption of `rule:name` or `rule:name:IsFinal` | The name of the `Rule`, or `IsFinal::class` for what shapes ask |
| `Plugin`, `MustAgree`, `combine()`, `exclusions()` | `Contribution` or `Preset`, and `Exclusion` around the setting |
| `plugin()`, `PluginSet->read()`, `exempt()` | `tool()`, `read()`, `off()` |
| `allRules()`, `resolution()`, `Coverage::faults()` | `checks()`, `checksFor()` and `problems()` |
| `Expectations\Extending`, `Expectations\Implementing`, `MayNotHaveSuffix`, `Selectors\Kind` | `MustExtend`, `MustImplement`, `LacksSuffix`, `OfKind` |
| `tip` of a rule | `because` |

And from what was on `main` before:

| Gone | Instead |
|---|---|
| `new Ratify($root, $source, $define)` | `new Ratify($root, $define, $source)`, where `source` may be left out |
| `Override`, `overrides` in the JSON | `Replace`, `replaced` |
| `Preset::plugins()`, `ForTool(plugins:)` | `define()`, `define:` |
| `Exemption(mayBeUnused:)`, `Off::$mayBeUnused` | `optional` |
| `Except($classes, from:)`, `Without(expectations:)` | `Except(in:, of:)`, `Without(of:)` |
| `ExtendsNothing` | `MustExtend(null)` |
| `final`, `suffix`, `extends`, `withoutSuffix` and such in the JSON and in reports | The name of the class: `isFinal`, `hasSuffix`, `mustExtend`, `lacksSuffix` |
| `$value` of `MustImplement`, `MayNotImplement`, `MayNotExtend`, `LacksSuffix`, `MayNotBeKind` | `$values`, a list |
| `$Subject->parents`, `interfaces`, `traits`, `attributes`, `unresolved` | The methods of those names, which throw when it was not said |
| `ratify show`, `problems`, `diff <file>`, `--definition=` | `--show`, `--test`, `--baseline=<file>`, `--config=` |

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
