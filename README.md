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

- [Introduction](#introduction)
- [Installation](#installation)
- [Quickstart](#quickstart)
    - [Writing the Definition](#writing-the-definition)
    - [Creating the Adapter](#creating-the-adapter)
    - [Registering the Adapter](#registering-the-adapter)
    - [Checking Your Project](#checking-your-project)
- [Defining Rules](#defining-rules)
    - [Rules for Folders](#rules-for-folders)
    - [Rules for Matching Classes](#rules-for-matching-classes)
    - [Restricting Dependencies](#restricting-dependencies)
    - [Accounting for Every Folder](#accounting-for-every-folder)
    - [Preventing Automatic Fixes](#preventing-automatic-fixes)
    - [Configuring Paths](#configuring-paths)
    - [A Complete Definition](#a-full-ratifyphp)
- [Turning Off Rules](#turning-off-rules)
    - [Exempting Classes](#exempting-classes)
    - [Following the Parent Folder](#following-the-parent-folder)
    - [Relaxing a Folder](#relaxing-a-folder)
    - [Allowing Unused Rules](#allowing-unused-rules)
- [Available Expectations](#available-expectations)
- [Running Ratify](#running-ratify)
    - [Finding Mistakes](#finding-mistakes)
    - [Listing Rules](#listing-rules)
    - [Comparing Definitions](#comparing-definitions)
    - [Configuration and Output](#configuration-and-output)
    - [Composer Scripts](#composer-scripts)
- [Presets](#presets)
    - [Defining Advanced Presets](#defining-advanced-presets)
    - [Customizing Presets](#customizing-presets)
- [Integrations](#integrations)
    - [Generic Tools](#generic-tools)
    - [PHPStan](#phpstan)
    - [Psalm](#psalm)
    - [Mago](#mago)
    - [PHP_CodeSniffer](#php-codesniffer)
    - [Pest](#pest)
    - [PHPUnit](#phpunit)
    - [Deptrac](#deptrac)
    - [Rector](#rector)
    - [PHP-CS-Fixer](#php-cs-fixer)
    - [Laravel Pint](#laravel-pint)
- [Connecting Tools](#connecting-tools)
    - [Tools Written in Other Languages](#tools-written-in-other-languages)
    - [Writing Tool Classes](#writing-tool-classes)
    - [Writing Adapters](#writing-adapters)
    - [Custom Expectations](#custom-expectations)
    - [Custom Selectors](#custom-selectors)
- [Moving Folders](#moving-folders)
- [Documentation Publishing](#documentation-publishing)
- [Local Development](#local-development)
- [Contributing](#contributing)

<a name="introduction"></a>
## Introduction

Ratify allows you to define all of your project's architectural rules in a single PHP file. Tools such as PHPStan, Rector, Pest, and PHPUnit may then read your rules from that file instead of each maintaining a copy of their own.

Most teams have rules for their code. For example, every controller should be `final`, order code should not use the database, and the name of every handler should end with `Handler`. Typically, these rules are repeated in the configuration of each tool, and the copies soon drift apart. When using Ratify, you write each rule once in your project's `ratify.php` file, and each tool asks Ratify, "What are the rules for this class?"

Rules are designed to be expressive. If you read a line of your `ratify.php` file aloud, without the `new` keywords, it is a sentence: "Classes in `Acme\Http` must be final, because..."

<a name="how-ratify-works"></a>
#### How Ratify Works

Ratify does not check your code. Your tools check your code, while Ratify is responsible for the following:

- Telling each tool which rules apply to each class.
- Checking your `ratify.php` file for mistakes, such as a misspelled folder name.
- Failing when no tool checks one of your rules.
- Comparing two versions of your rules and listing each rule that became weaker.

<a name="terminology"></a>
#### Terminology

Before getting started with Ratify, it is helpful to understand a few terms that are used throughout this documentation:

<div class="overflow-auto">

| Term        | Description                                                                                       |
| ----------- | ------------------------------------------------------------------------------------------------- |
| Definition  | The `Ratify` object returned by your `ratify.php` file.                                           |
| Expectation | One thing that must be true of a class, such as `new BeFinal`.                                    |
| Rule        | What a single `ClassesIn` or `EveryClass` asks of your classes.                                   |
| Selector    | An object that finds classes, such as each class that implements a given interface.               |
| Tool        | A program that checks or changes your code, such as PHPStan.                                      |
| Adapter     | The code that connects a tool to Ratify.                                                          |

</div>

<a name="installation"></a>
## Installation

Ratify requires PHP 8.4 or greater and Composer 2. You may install Ratify into your project using the Composer package manager:

```shell
composer require --dev zero-to-prod/ratify
```

<a name="upgrading-from-version-2"></a>
#### Upgrading From Version 2

If you are upgrading from Ratify 2.x, please consult the [upgrade guide](https://github.com/zero-to-prod/ratify/blob/main/UPGRADING.md).

<a name="quickstart"></a>
## Quickstart

To learn about Ratify, let's look at a complete example of defining two rules and checking them using PHPStan. The remainder of this documentation builds upon the files that we create here.

<a name="writing-the-definition"></a>
### Writing the Definition

First, create a `ratify.php` file in the root directory of your project. This file should return a `Ratify` instance containing your rules and the tools that check them:

```php
<?php

use Tools\RatifyRule;
use Zerotoprod\Ratify\ClassesIn;
use Zerotoprod\Ratify\Expectations\BeFinal;
use Zerotoprod\Ratify\Expectations\HaveSuffix;
use Zerotoprod\Ratify\ExternalTool;
use Zerotoprod\Ratify\Ratify;

return new Ratify(
    root: __DIR__,
    define: [
        // The rules.
        new ClassesIn('Acme\Http', must: [new BeFinal, new HaveSuffix('Controller')], because: 'The router finds a controller by its name.'),

        // The tool that checks the rules.
        new ExternalTool('phpstan', checks: RatifyRule::checks, in: ['src']),
    ],
);
```

As you can see, our definition requires every class within the `Acme\Http` namespace to be `final` and to have a name that ends with `Controller`. The `because` argument explains why the rule exists, and will be included in the message that is displayed when a class breaks the rule.

By default, Ratify uses the `autoload.psr-4` section of your project's `composer.json` file to locate the folder for each namespace.

<a name="creating-the-adapter"></a>
### Creating the Adapter

Next, we need an adapter that connects PHPStan to Ratify. If your project does not already use PHPStan, you should install it via Composer:

```shell
composer require --dev phpstan/phpstan
```

Then, place the following class in your project's `tools/RatifyRule.php` file. This class asks Ratify for the rules of each class that PHPStan analyzes and reports each rule that the class breaks:

<details>
<summary><code>tools/RatifyRule.php</code></summary>

```php
<?php

namespace Tools;

use LogicException;
use PhpParser\Node;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\NodeFinder;
use PHPStan\Analyser\ResultCache\ResultCacheMetaExtension;
use PHPStan\Analyser\Scope;
use PHPStan\Node\InClassNode;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use Zerotoprod\Ratify\Expectations\BeFinal;
use Zerotoprod\Ratify\Expectations\HaveSuffix;
use Zerotoprod\Ratify\Expectations\NotUse;
use Zerotoprod\Ratify\Expectations\UseOnly;
use Zerotoprod\Ratify\ExternalTool;
use Zerotoprod\Ratify\Ratify;
use Zerotoprod\Ratify\Requirement;

/** @implements Rule<InClassNode> */
final class RatifyRule implements ResultCacheMetaExtension, Rule
{
    /** The expectations that isBroken() can check. */
    public const array checks = [BeFinal::class, HaveSuffix::class, UseOnly::class, NotUse::class];

    private Ratify $Ratify;

    private ExternalTool $PhpStan;

    public function __construct(string $definition, private readonly ReflectionProvider $ReflectionProvider)
    {
        $this->Ratify = Ratify::load($definition);
        $this->PhpStan = $this->Ratify->tool(ExternalTool::class, named: 'phpstan');
    }

    public function getNodeType(): string
    {
        return InClassNode::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        $errors = [];

        foreach ($this->Ratify->subjectsIn($scope->getFile()) as $Subject) {
            if ($Subject->class !== $node->getClassReflection()->getName()) {
                continue;
            }

            $Checks = $this->Ratify->checksFor($this->PhpStan, on: $Subject);

            foreach ($Checks->requirements as $Requirement) {
                if ($this->isBroken($Requirement, $node->getOriginalNode())) {
                    $errors[] = RuleErrorBuilder::message($Requirement->message)->identifier('ratify.broken')->build();
                }
            }

            // Ratify could not decide. Report it, because it is not a pass.
            foreach ($Checks->undecided as $Undecided) {
                $errors[] = RuleErrorBuilder::message($Undecided->message)->identifier('ratify.undecided')->build();
            }
        }

        return $errors;
    }

    private function isBroken(Requirement $Requirement, ClassLike $Class): bool
    {
        $Expectation = $Requirement->Expectation;

        return match (true) {
            $Expectation instanceof BeFinal => ! ($Class instanceof Class_ && $Class->isFinal()),
            $Expectation instanceof HaveSuffix => ! str_ends_with((string) $Class->name, $Expectation->value),
            $Expectation instanceof UseOnly, $Expectation instanceof NotUse => array_any(
                $this->namesIn($Class),
                fn (FullyQualified $Name): bool => ! $this->isFromPhp($Name) && ! $Requirement->allows($Name->toString()),
            ),
            default => throw new LogicException($Expectation::class.' is not checked.'),
        };
    }

    /** @return array<FullyQualified> each class and function that the code names, without constants */
    private function namesIn(ClassLike $Class): array
    {
        $Finder = new NodeFinder;
        $constants = array_map(fn (ConstFetch $Constant): Node => $Constant->name, $Finder->findInstanceOf($Class, ConstFetch::class));

        return array_filter($Finder->findInstanceOf($Class, FullyQualified::class), fn (FullyQualified $Name): bool => ! in_array($Name, $constants, true));
    }

    private function isFromPhp(FullyQualified $Name): bool
    {
        return ($this->ReflectionProvider->hasClass($Name->toString()) && $this->ReflectionProvider->getClass($Name->toString())->isBuiltin())
            || ($this->ReflectionProvider->hasFunction($Name, null) && $this->ReflectionProvider->getFunction($Name, null)->isBuiltin());
    }

    /** PHPStan saves its results. These two methods make it check again after ratify.php changes. */
    public function getKey(): string
    {
        return 'ratify';
    }

    public function getHash(): string
    {
        return $this->Ratify->fingerprint();
    }
}
```

</details>

This adapter checks the `BeFinal`, `HaveSuffix`, `UseOnly`, and `NotUse` expectations. If you would like to check additional [expectations](#available-expectations), you should add them to the adapter's `checks` constant and `isBroken` method.

> [!WARNING]
> This adapter does not inspect traits or files that do not contain a class. In addition, it will not detect a call to one of your own functions if the call has no namespace and the function is not imported by a `use` statement.

Finally, add the `tools` directory to the `autoload-dev` section of your project's `composer.json` file:

```json
{
  "autoload-dev": {
    "psr-4": {
      "Tools\\": "tools/"
    }
  }
}
```

Once you have updated your `composer.json` file, regenerate Composer's autoloader:

```shell
composer dump-autoload
```

<a name="registering-the-adapter"></a>
### Registering the Adapter

Now we are ready to register the adapter with PHPStan. To do so, add the adapter to the `services` section of your project's `phpstan.neon` file:

```neon
parameters:
    level: 0
    paths: [src]

services:
    -
        class: Tools\RatifyRule
        arguments: [definition: %currentWorkingDirectory%/ratify.php]
        tags: [phpstan.rules.rule, phpstan.resultCacheMetaExtension]
```

<a name="checking-your-project"></a>
### Checking Your Project

To check your `ratify.php` file for mistakes, invoke the `ratify` binary that is available in your project's `vendor/bin` directory:

```shell
vendor/bin/ratify --test
```

If the definition does not have any problems, Ratify will display which tools check your code:

```text
  PASS  The definition has no problems. Code is checked by: phpstan
```

Next, run PHPStan to check your code:

```shell
vendor/bin/phpstan analyse
```

If your project contains an `Acme\Http\Orders` class that is not `final`, PHPStan will report the rules that the class breaks. Each message contains what is wrong, the reason for the rule, and the name of the rule in brackets:

```text
Acme\Http\Orders must be final, because: The router finds a controller by its name. [Acme\Http.beFinal]
Acme\Http\Orders must have suffix Controller, because: The router finds a controller by its name. [Acme\Http.haveSuffix]
```

> [!NOTE]
> You should run both of these commands in your project's [continuous integration](#composer-scripts) pipeline.

<a name="defining-rules"></a>
## Defining Rules

Rules are passed to the `define` argument of the `Ratify` constructor. The examples in this section contain only the lines that you should add to this array.

The expectations given to `must` are located in the `Zerotoprod\Ratify\Expectations` namespace, while selectors such as `Implementing` and `In` are located in the `Zerotoprod\Ratify\Selectors` namespace. All of the other classes are located in the `Zerotoprod\Ratify` namespace.

<a name="rules-for-folders"></a>
### Rules for Folders

The `ClassesIn` class defines the expectations for all of the classes within a folder, including the folders inside of it. The folder may be a single namespace or an array of namespaces, and `must` may be a single expectation or an array of expectations:

```php
new ClassesIn('Acme\Orders', must: new BeFinal),

new ClassesIn(['Acme\Orders', 'Acme\Http'], must: new BeFinal, because: 'The classes are final.'),

new ClassesIn('Acme\Http', must: [new BeFinal, new HaveSuffix('Controller')], because: 'The router finds a controller by its name.'),
```

When an array of folders is given, the same rule applies to each, as though a `ClassesIn` had been written for each folder. Write one `ClassesIn` for a folder. Ratify will refuse a definition that contains two for the same folder.

<a name="nested-folders"></a>
#### Nested Folders

When more than one `ClassesIn` applies to a class, the nearest folder wins for each expectation. The nearer `ClassesIn` replaces the entire expectation, so its values are not merged with those of the folder above:

```php
new ClassesIn('Acme', must: new NotUse('Db')),
new ClassesIn('Acme\Http', must: new NotUse('Http')),
```

In this example, classes in `Acme\Http` may use `Db`. If you would like to prohibit both, you should list both in the nearer `ClassesIn`. Alternatively, if a rule should apply everywhere, you may use an [`EveryClass`](#rules-for-matching-classes).

> [!NOTE]
> Sometimes two folders are equally near and do not agree. When this happens, the rule is "undecided" and Ratify will report it as a problem.

<a name="folder-parameters"></a>
#### Folder Parameters

Sometimes you may wish to apply the same rule to many sibling folders. For example, your application may have a folder for each module, and the classes of one module should not use the classes of another. To accomplish this, you may place a parameter such as `<Module>` within the folder's name. A parameter matches any one part of a namespace:

```php
new ClassesIn(
    'Acme\Modules\<Module>',
    must: new UseOnly('Acme\Modules\<Module>', 'Acme\Shared'),
    because: 'Each team changes its own module.',
),
```

In this example, `Billing` may use `Billing` and `Shared`, while `Shipping` may use `Shipping` and `Shared`. When you add a new module, the rule will apply to it automatically. If a class in `Shipping` uses a class from `Billing`, PHPStan will report it:

```text
Acme\Modules\Shipping\Label must use only Acme\Modules\Shipping and Acme\Shared, because: Each team changes its own module. [Acme\Modules\<Module>.useOnly]
```

If a class is matched by both a full folder name and a folder name containing a parameter, the full folder name wins.

<a name="naming-folders-with-enums"></a>
#### Naming Folders With Enums

If you would like to avoid repeating the names of your folders, you may define them using a string backed enum:

```php
namespace Acme;

enum Layer: string
{
    case http = 'Acme\Http';
}
```

An enum case may be used wherever Ratify accepts a folder:

```php
new ClassesIn(Layer::http, must: new BeFinal),
```

<a name="rules-for-matching-classes"></a>
### Rules for Matching Classes

Sometimes the classes that share a rule are located in many different folders. In these situations, you may use the `EveryClass` class, which accepts a selector and applies its expectations to every class that the selector finds. Each `EveryClass` must also be given a name:

```php
new EveryClass(
    new Implementing(Handler::class),
    must: new HaveSuffix('Handler'),
    because: 'The router finds a handler by its name.',
    name: 'handlers.suffix',
),
```

If the `Acme\Orders\Refund` class implements the `Handler` interface, PHPStan will report that its name does not have the required suffix:

```text
Acme\Orders\Refund must have suffix Handler, because: The router finds a handler by its name. [handlers.suffix]
```

Unlike `ClassesIn`, an `EveryClass` is never replaced by a nearer folder. When two of them apply to the same class, the class must satisfy both. The only way to turn off an `EveryClass` for a class is to [exempt the class](#exempting-classes) from the rule's name.

<a name="available-selectors"></a>
#### Available Selectors

The following selectors are included with Ratify:

<div class="overflow-auto">

| Selector          | Finds                                                            |
| ----------------- | ---------------------------------------------------------------- |
| `In`              | Classes within one of the given namespaces.                      |
| `Named`           | The given classes.                                               |
| `OfKind`          | Declarations of the given `Kind`, such as enums.                 |
| `Implementing`    | Classes that implement one of the given interfaces.              |
| `Extending`       | Classes that extend one of the given classes.                    |
| `UsingTrait`      | Classes that use one of the given traits.                        |
| `HavingAttribute` | Classes that have one of the given attributes.                   |
| `AllOf`           | Classes that are found by all of the given selectors.            |
| `AnyOf`           | Classes that are found by any of the given selectors.            |
| `Not`             | Classes that are not found by the given selector.                |

</div>

If you provide an array of selectors, the rule will apply to the classes that match all of them:

```php
new EveryClass(
    [new Implementing(Handler::class), new Not(new In('Acme\Tests'))],
    must: new HaveSuffix('Handler'),
    because: 'The router finds a handler by its name.',
    name: 'handlers.suffix',
),
```

> [!NOTE]
> When using the `Not` selector, an `EveryClass` may also find files that do not declare a class.

<a name="restricting-dependencies"></a>
### Restricting Dependencies

Ratify may also be used to keep parts of your application apart. For example, imagine that order code should never use the database, but a new class uses it anyway:

```php
namespace Acme\Orders;

use Acme\Database\Connection;

final class PlaceOrder
{
    public function __construct(private Connection $Connection) {}
}
```

To prevent this, you may use the `NotUse` expectation to specify what the folder may not use:

```php
new ClassesIn('Acme\Orders', must: new NotUse('Acme\Database'), because: 'Order code must run without a database.'),
```

Now, PHPStan will report the `PlaceOrder` class:

```text
Acme\Orders\PlaceOrder must not use Acme\Database, because: Order code must run without a database. [Acme\Orders.notUse]
```

If you would rather list everything that a folder is allowed to use, you may use the `UseOnly` expectation. When doing so, remember to include the folder itself:

```php
new ClassesIn('Acme\Orders', must: new UseOnly('Acme\Orders', 'Psr\Log')),
```

Or, you may approach the problem from the other direction and use the `BeUsedOnlyBy` expectation to list everything that is allowed to use a folder:

```php
new ClassesIn('Acme\Database', must: new BeUsedOnlyBy('Acme\Models')),
```

> [!WARNING]
> The PHPStan adapter from the [quickstart](#creating-the-adapter) does not check the `BeUsedOnlyBy` expectation.

<a name="what-counts-as-a-use"></a>
#### What Counts as a Use

Code uses a class or function when the code names it. The following do not count as a use:

- A name in a docblock.
- A `use` statement for a name that the code never uses.
- A constant of a namespace.

A name given to `UseOnly`, `NotUse`, or `BeUsedOnlyBy` matches itself and everything inside of it, regardless of case. You may use `*` to match any text within one part of a name. `**` is refused, as it would mean no more than `*`, so write a name for each depth that you mean. A class may always use itself, as well as the classes and functions that are built into PHP.

<a name="accounting-for-every-folder"></a>
### Accounting for Every Folder

By default, Ratify does not report files that are located in folders without any rules. So, if someone adds a `Helpers` folder to your project, its files will not be checked. If you would like to be notified of these files, you may use the `CodeLivesIn` class to list every folder that you allow:

```php
new CodeLivesIn(['Acme\Http', 'Acme\Orders', 'Acme\Database', 'Acme\Models', 'Acme\Modules', 'Acme\Handlers']),
```

When a file is located in any other folder, the `ratify --test` command will report the file and exit with a status code of `1`:

```text
  strayFile: Acme\Helpers\Text is in no folder of a CodeLivesIn.
```

By default, the folders inside of each listed folder are also allowed. You may disable this behavior using the `includingSubfolders` argument:

```php
new CodeLivesIn('Acme\Http', includingSubfolders: false),
```

You may also use the `eachContaining` argument to require that each folder contains a given class:

```php
new CodeLivesIn('Acme\Integrations\<System>', eachContaining: '<System>Client'),
```

The class may also be in another namespace. Give the folders to an `EveryClass` with `eachFolder`, and its selector, a `Named` with the same `<Name>`s, names the class that each folder must have. Folders named in `exceptFolders` are left out:

```php
new EveryClass(
    new Named('Acme\Providers\<System>ServiceProvider'),
    must: new BeFinal,
    because: 'Each integration has a provider.',
    name: 'providers',
    eachFolder: 'Acme\Integrations\<System>',
    exceptFolders: 'Acme\Integrations\Assets',
),
```

Each folder that is there must have the class that the rule names. A class that has no folder, or that is in an excepted folder, is not asked.

<a name="preventing-automatic-fixes"></a>
### Preventing Automatic Fixes

Some tools are able to fix the code that breaks a rule. If you would like to prevent tools from fixing the code for a particular rule, you may set the `mayAutoFix` argument to `false`. Your code must still follow the rule:

```php
new ClassesIn('Acme\Http', must: new BeFinal, mayAutoFix: false),
```

<a name="configuring-paths"></a>
### Configuring Paths

If you do not want Ratify to use the `autoload.psr-4` section of your `composer.json` file, you may use the `namespaces` argument to specify the folder for each namespace. In addition, you may use the `skipping` argument to list files that break rules on purpose, such as test fixtures. Ratify will not ask anything of these files:

```php
return new Ratify(
    root: __DIR__,
    define: [
        // ...
    ],
    namespaces: ['Acme' => 'src', 'Acme\Tests' => 'tests'],
    skipping: ['tests/Fixtures'],
);
```

<a name="a-full-ratifyphp"></a>
### A Complete Definition

The following definition demonstrates most of the features offered by Ratify. The `StyleChecker`, `CheckerRule`, `DependencyChecker`, and `StrictClasses` classes are examples of your own [tools](#connecting-tools) and [presets](#presets), and are not included with Ratify:

```php
<?php

use Acme\Handlers\Handler;
use Acme\Integrations\Google\Read\BatchCall;
use Acme\Rules\OpenRule;
use Acme\Architecture\CheckerRule;
use Acme\Architecture\DependencyChecker;
use Acme\Architecture\Layer;
use Acme\Architecture\StrictClasses;
use Acme\Architecture\StyleChecker;
use Zerotoprod\Ratify\ClassesIn;
use Zerotoprod\Ratify\CodeLivesIn;
use Zerotoprod\Ratify\EveryClass;
use Zerotoprod\Ratify\Except;
use Zerotoprod\Ratify\Exempt;
use Zerotoprod\Ratify\Expectations\BeFinal;
use Zerotoprod\Ratify\Expectations\BeReadonly;
use Zerotoprod\Ratify\Expectations\HaveSuffix;
use Zerotoprod\Ratify\Expectations\NotHaveSuffix;
use Zerotoprod\Ratify\Expectations\UseOnly;
use Zerotoprod\Ratify\Ratify;
use Zerotoprod\Ratify\Replace;
use Zerotoprod\Ratify\Selectors\Implementing;
use Zerotoprod\Ratify\Selectors\In;
use Zerotoprod\Ratify\Selectors\Not;

return new Ratify(
    root: __DIR__,
    define: [
        // What the classes of a folder are held to. For each expectation, the nearest folder wins.
        new ClassesIn(Layer::rules, must: [new BeFinal, new BeReadonly, new HaveSuffix('Rule')], because: 'A rule is a value.'),
        new ClassesIn('Acme\Integrations', must: new UseOnly('Acme\Integrations', 'Psr\Http')),
        new ClassesIn(
            'Acme\Integrations\<System>\Read',
            must: [new BeFinal, new UseOnly('Acme\Integrations\<System>\Read', 'Acme\Integrations\<System>\<System>Client')],
            except: new Except(BatchCall::class, from: UseOnly::class, because: 'It reads from two systems.'),
        ),
        // They need not meet what a folder above asks.
        new ClassesIn('Acme\Rules\Legacy', needNot: [BeReadonly::class, HaveSuffix::class], because: 'It is older than the rule.'),
        // The folders that are accounted for, whatever is asked of them. A file anywhere else is reported.
        new CodeLivesIn([Layer::rules, 'Acme\Integrations', 'Acme\Handlers', 'Acme\Generated', 'Acme\Tests']),

        // What a folder cannot say. It only adds, and an Exempt has to name it. A list of selectors means all of them.
        new EveryClass(
            [new Implementing(Handler::class), new Not(new In('Acme\Tests'))],
            must: new HaveSuffix('Handler'),
            because: 'The router finds them by name.',
            name: 'handlers.suffix',
        ),
        new EveryClass(new Not(new In(Layer::rules)), must: new NotHaveSuffix('Rule'), because: 'The name says where it is.', name: 'rules.only-here'),

        // Who is let off what, and why. Of this definition, or of a tool.
        new Exempt(OpenRule::class, from: BeFinal::class, because: 'Others extend it.'),
        new Exempt(['src/Generated', Layer::rules], from: 'checker.strict', because: 'Written by a generator.'),

        // The tools, what they read, and presets.
        new StyleChecker(in: ['src', 'tests']),
        new DependencyChecker(in: ['src']),
        new StrictClasses('Acme'),
        // Takes the place of what a preset brings. Without this, two that differ are refused.
        new Replace(with: new CheckerRule('checker.strict', ['level' => 2]), because: 'The older code is not ready for more.'),
    ],
    namespaces: ['Acme' => 'src', 'Acme\Tests' => 'tests'],
    skipping: ['tests/Fixtures'],
);
```

<a name="turning-off-rules"></a>
## Turning Off Rules

Occasionally, a class cannot follow a rule. Ratify offers three ways to turn off a rule, and each of them requires you to specify who is affected and what is turned off, as well as allowing you to explain why. Ratify will report a problem if one of them does not change anything, so you will always know when it can be deleted.

<a name="exempting-classes"></a>
### Exempting Classes

Imagine that all of your models must be `final`, but your tests need to mock the `User` model. You may use the `Exempt` class to exempt the model from the expectation. When doing so, you must provide a reason:

```php
new ClassesIn('Acme\Models', must: new BeFinal),
new Exempt('Acme\Models\User', from: BeFinal::class, because: 'The tests make a mock of User.'),
```

All of the other models must still be `final`. An exemption is absolute, meaning that a nearer `ClassesIn` cannot turn the rule on again.

Providing the name of an expectation only turns off what a `ClassesIn` asks. If you would also like to exempt the class from an `EveryClass`, you should provide the name of that rule:

```php
new Exempt('Acme\Models\User', from: [BeFinal::class, 'all.final'], because: 'The tests make a mock of User.'),
```

If an exemption no longer changes anything, the `ratify --test` command will fail with an `unusedExemption` problem.

<a name="following-the-parent-folder"></a>
### Following the Parent Folder

If a class should follow the rules of the folder above instead of those of its own folder, you may pass an `Except` instance to the `except` argument of a `ClassesIn`:

```php
new ClassesIn(
    'Acme\Rules',
    must: new BeFinal,
    except: new Except('Acme\Rules\OpenRule', from: BeFinal::class, because: 'Others extend it.'),
),
```

<a name="relaxing-a-folder"></a>
### Relaxing a Folder

To turn off an expectation that a folder inherits from the folder above, you may use the `needNot` argument. This argument accepts the name of an expectation's class, without the `new` keyword. Unlike an exemption, a nearer `ClassesIn` may turn the expectation on again:

```php
new ClassesIn('Acme\Models', needNot: BeFinal::class, because: 'They are mocked.'),
```

By default, the reason is the `because` argument of the `ClassesIn`. If you would like to provide a separate reason for each expectation, you may pass an array that is keyed by the expectation's class name:

```php
new ClassesIn('Acme\Models', needNot: [BeFinal::class => 'They are mocked.']),
```

> [!NOTE]
> The `needNot` argument does not turn off an `EveryClass`.

<a name="only-here"></a>
### Keeping an Expectation in One Folder

Some expectations belong to one folder only, such as extending a command base class. To hold every class outside the folder to the opposite, name the expectation with the `onlyHere` argument:

```php
new ClassesIn('Acme\Console\Commands', must: [new HaveSuffix('Command'), new Extend(Command::class)], onlyHere: Extend::class),
```

Ratify then adds an `EveryClass` named `Acme\Console\Commands.onlyHere`, which asks each class outside `Acme\Console\Commands` not to extend `Command`. The rule has a name, so an exemption may name it. Only `Extend`, `Implement`, `HaveAttributes` and `HaveSuffix` may be `onlyHere`, and the expectation must also be in `must`. A folder with a `<Name>` may not use `onlyHere`, as no one class stands for it.

<a name="allowing-unused-rules"></a>
### Allowing Unused Rules

By default, Ratify reports a problem when a rule or exemption does not affect anything. If this is expected, you may set the corresponding argument to `true`:

<div class="overflow-auto">

| Class                      | Argument           | Allows                                                            |
| -------------------------- | ------------------ | ----------------------------------------------------------------- |
| `ClassesIn`, `CodeLivesIn` | `mayBeMissing`     | A folder that does not exist.                                     |
| `EveryClass`               | `mayMatchNothing`  | A selector that does not find any classes.                        |
| `Exempt`                   | `mayChangeNothing` | An exemption that turns off nothing. The place must still exist.  |

</div>

Each of these is checked. If the project does not need the allowance, `ratify --test` reports it, and you remove the argument. For example, this `mayMatchNothing` is reported while `Acme\Models` has a class:

```php
new EveryClass(new In('Acme\Models'), must: new BeFinal, because: 'They are final.', name: 'models', mayMatchNothing: true),
```

<a name="available-expectations"></a>
## Available Expectations

Below is a list of all available expectations and their function. Each expectation should be read after the word "must".

Unless otherwise noted, an expectation applies to classes, interfaces, enums, and traits. When an expectation accepts multiple names, you may provide them as individual arguments or as an array.

#### Declarations

[BeFinal](#expectation-be-final) &bull;
[BeOfKind](#expectation-be-of-kind) &bull;
[BeReadonly](#expectation-be-readonly) &bull;
[HaveFolderPrefix](#expectation-have-folder-prefix) &bull;
[HavePrefix](#expectation-have-prefix) &bull;
[HaveSuffix](#expectation-have-suffix) &bull;
[NotBeOfKind](#expectation-not-be-of-kind) &bull;
[NotHaveSuffix](#expectation-not-have-suffix)

#### Inheritance

[Extend](#expectation-extend) &bull;
[ExtendNothing](#expectation-extend-nothing) &bull;
[Implement](#expectation-implement) &bull;
[NotExtend](#expectation-not-extend) &bull;
[NotImplement](#expectation-not-implement) &bull;
[UseTraits](#expectation-use-traits)

#### Methods and Parameters

[BeInvokable](#expectation-be-invokable) &bull;
[HaveMethods](#expectation-have-methods) &bull;
[HaveNoConstructor](#expectation-have-no-constructor) &bull;
[HaveNoPublicMethodsBesides](#expectation-have-no-public-methods-besides) &bull;
[HaveParameterAttributes](#expectation-have-parameter-attributes) &bull;
[HaveReturnType](#expectation-have-return-type) &bull;
[OrderParametersBy](#expectation-order-parameters-by)

#### Attributes

[HaveAttributes](#expectation-have-attributes) &bull;
[NotHaveAttributes](#expectation-not-have-attributes)

#### Dependencies

[BeUsedOnlyBy](#expectation-be-used-only-by) &bull;
[NotUse](#expectation-not-use) &bull;
[UseOnly](#expectation-use-only)

> [!NOTE]
> The `tests/Interop/Cases.php` file in the Ratify repository contains a test case for each expectation.

<a name="expectation-be-final"></a>
#### BeFinal

The class must be `final`. This expectation only applies to classes.

<a name="expectation-be-invokable"></a>
#### BeInvokable

The class must have an `__invoke` method. The method may be inherited.

<a name="expectation-be-of-kind"></a>
#### BeOfKind

The declaration must be of the given `Kind`. This expectation also applies to files that do not declare anything:

```php
new BeOfKind(Kind::Interface_)
```

When requiring an enum, you may use the `backedBy` argument to specify that the enum must be backed by a `string` or an `int`:

```php
new BeOfKind(Kind::Enum, backedBy: 'string')
```

<a name="expectation-be-readonly"></a>
#### BeReadonly

The class must be `readonly`. This expectation only applies to classes.

<a name="expectation-be-used-only-by"></a>
#### BeUsedOnlyBy

The class may only be [used](#what-counts-as-a-use) by the given namespaces and classes. If you do not provide any names, nothing may use the class. This expectation also applies to files that do not declare anything:

```php
new BeUsedOnlyBy('Acme\Models')
```

<a name="expectation-extend"></a>
#### Extend

The class must extend the given class. This expectation only applies to classes:

```php
new Extend(Model::class)
```

<a name="expectation-extend-nothing"></a>
#### ExtendNothing

The class must not extend another class. This expectation only applies to classes.

<a name="expectation-have-attributes"></a>
#### HaveAttributes

The class must have all of the given attributes:

```php
new HaveAttributes(Route::class)
```

<a name="expectation-have-methods"></a>
#### HaveMethods

The class must have all of the given methods. The methods may be inherited:

```php
new HaveMethods('handle', 'failed')
```

<a name="expectation-have-no-constructor"></a>
#### HaveNoConstructor

The class must not have a constructor. This expectation applies to classes, interfaces, and traits.

<a name="expectation-have-no-public-methods-besides"></a>
#### HaveNoPublicMethodsBesides

The class must not have any public methods other than the given methods. The constructor and inherited methods are also considered:

```php
new HaveNoPublicMethodsBesides('__construct', 'handle')
```

<a name="expectation-have-parameter-attributes"></a>
#### HaveParameterAttributes

Each parameter of a public method, including the constructor, must have the corresponding attribute if its type is a class from one of the given namespaces. This expectation applies to classes, enums, and traits:

```php
new HaveParameterAttributes(['Acme\Settings' => Config::class])
```

A key may be a namespace or a class. When several keys fit the type of a parameter, the parameter must have the attributes of all of them.

<a name="expectation-have-return-type"></a>
#### HaveReturnType

The methods given to the `on` argument must be written in the class itself and must declare the given return type. Two types are considered to be the same when they have the same meaning. For example, `?int` is the same as `int|null`:

```php
new HaveReturnType('?int', on: 'handle')
```

<a name="expectation-have-folder-prefix"></a>
#### HaveFolderPrefix

The name of each folder that the class is in, below the given namespace, must begin with the given value. The given namespace is not asked, and neither is the name of the class:

```php
new ClassesIn('Acme\Http\Middleware', must: [
    new HavePrefix('Middleware'),
    new HaveFolderPrefix('Middleware', below: 'Acme\Http\Middleware'),
])
```

A folder is only asked about when there is a class in it.

<a name="expectation-have-prefix"></a>
#### HavePrefix

The name of the class must begin with the given value:

```php
new HavePrefix('Middleware')
```

<a name="expectation-have-suffix"></a>
#### HaveSuffix

The name of the class must end with the given value:

```php
new HaveSuffix('Controller')
```

<a name="expectation-implement"></a>
#### Implement

The class must implement all of the given interfaces. This expectation applies to classes, enums, and interfaces:

```php
new Implement(Handler::class)
```

<a name="expectation-not-be-of-kind"></a>
#### NotBeOfKind

The declaration must not be of any of the given kinds. This expectation also applies to files that do not declare anything:

```php
new NotBeOfKind(Kind::Trait_, Kind::Interface_)
```

<a name="expectation-not-extend"></a>
#### NotExtend

The class must not extend any of the given classes. This expectation only applies to classes:

```php
new NotExtend(Model::class)
```

<a name="expectation-not-have-attributes"></a>
#### NotHaveAttributes

The class must not have any of the given attributes:

```php
new NotHaveAttributes(Route::class)
```

<a name="expectation-not-have-suffix"></a>
#### NotHaveSuffix

The name of the class must not end with any of the given values:

```php
new NotHaveSuffix('Helper', 'Manager')
```

<a name="expectation-not-implement"></a>
#### NotImplement

The class must not implement any of the given interfaces. This expectation applies to classes, enums, and interfaces:

```php
new NotImplement(Handler::class)
```

<a name="expectation-not-use"></a>
#### NotUse

The class must not [use](#what-counts-as-a-use) any of the given namespaces, classes, or functions. This expectation also applies to files that do not declare anything:

```php
new NotUse('Acme\Database', 'dd')
```

<a name="expectation-order-parameters-by"></a>
#### OrderParametersBy

Parameters that have the given attributes must be in the same order as the attributes. This expectation applies to classes, enums, and traits:

```php
new OrderParametersBy(Config::class, Inject::class)
```

<a name="expectation-use-only"></a>
#### UseOnly

The class may only [use](#what-counts-as-a-use) the given namespaces, classes, and functions. This expectation also applies to files that do not declare anything:

```php
new UseOnly('Acme\Orders', 'Psr\Log')
```

<a name="expectation-use-traits"></a>
#### UseTraits

The class must use all of the given traits. This expectation applies to classes, enums, and traits:

```php
new UseTraits(HasFactory::class)
```

<a name="running-ratify"></a>
## Running Ratify

You may run Ratify by invoking the `ratify` binary that is available in your project's `vendor/bin` directory. By default, Ratify will write the configuration files that your tools need and list any problems with your definition:

```shell
vendor/bin/ratify
```

If you would like Ratify to report files that are out of date without actually writing them, you may use the `--test` option. Ratify will return a non-zero exit code if any files are out of date or if the definition has a problem:

```shell
vendor/bin/ratify --test
```

If you would like Ratify to write any files that are out of date but also exit with a non-zero exit code if any files were written, you may use the `--repair` option:

```shell
vendor/bin/ratify --repair
```

<a name="finding-mistakes"></a>
### Finding Mistakes

A rule that contains a mistake may not check anything. When this happens, all of your tools will pass and you may believe that the rule is working. For example, the following rule misspells the name of the `Acme\Orders` folder:

```php
new ClassesIn('Acme\Order', must: new BeFinal), // The folder is Acme\Orders.
```

The `ratify --test` command will display the mistake and exit with a status code of `1`:

```text
  missingFolder: There is no folder Acme\Order, which has a ClassesIn.

  FAIL  1 problem
```

A namespace means a folder whatever its case, while a path means one only as it is spelled. So `Acme\orders` is the folder `src/Orders`, and the path `src/orders` is reported as missing.

Ratify checks the places that a setting of a tool names, the selectors that it holds, and the classes, namespaces and functions that expectations name, in the same way. A place that no tool which reads the setting looks at is also reported.

Ratify will also stop if your definition contains a rule that none of your tools are able to check. In the following example, no tool checks the `BeReadonly` expectation:

```text
No tool checks that Acme\Http.beReadonly expects Zerotoprod\Ratify\Expectations\BeReadonly.
```

<a name="listing-rules"></a>
### Listing Rules

Before editing a file, you or your AI agent may wish to know which rules apply to it. To list the rules for a file or folder, provide its path to the `ratify` command:

```shell
vendor/bin/ratify src/Http/Orders.php
```

Ratify will list each expectation, the rule that it comes from, and the tool that checks it:

```text
src/Http/Orders.php  Acme\Http\Orders
  beFinal     Acme\Http.beFinal     phpstan
  haveSuffix  Acme\Http.haveSuffix  phpstan
```

If you would like to list the rules for the files that have uncommitted changes according to Git, you may use the `--dirty` option:

```shell
vendor/bin/ratify --dirty
```

If you would like to list the rules for the files that have changed since your branch diverged from the provided branch, you may use the `--diff=[branch]` option:

```shell
vendor/bin/ratify --diff=main
```

> [!NOTE]
> Ratify always checks your entire `ratify.php` file, even when you provide a path.

<a name="comparing-definitions"></a>
### Comparing Definitions

When a tool reports a problem, it can be tempting to delete the rule instead of fixing the code, and a reviewer may not notice that the rule is gone. To detect these changes, you may use the `--show` option to save the rules from your `main` branch. Then, use the `--compare-to` option to compare them to the rules on your current branch:

```shell
git switch main
vendor/bin/ratify --show > before.json

git switch my-branch
vendor/bin/ratify --compare-to=before.json
```

In this example, the `BeFinal` expectation was deleted. Ratify will list the missing rule, as well as each class that is no longer subject to it, and exit with a status code of `1`:

```text
Weaker:
- classesIn > Acme\Http > beFinal is gone, and was {"must":{"beFinal":true}, ...}
- Acme\Http\OrderController > beFinal in src/Http/OrderController.php is gone, and was true
```

The command will also fail if Ratify is unable to determine whether a change made a rule weaker. An exclusion is judged by its items: removing one is stronger, and adding one is weaker.

<a name="comparing-moved-files"></a>
#### Comparing Moved Files

By default, Ratify does not compare the rules of classes that have been moved. If your branch moves files, you may use Git to inform Ratify of their new paths via the `--renames` option:

```shell
git diff -M --name-status main | vendor/bin/ratify --compare-to=before.json --renames=-
```

<a name="comparing-only-the-definition"></a>
#### Comparing Only the Definition

When using the `--show` option, you may provide the `--definition-only` option to omit everything that requires Ratify to read your project:

```shell
vendor/bin/ratify --show --definition-only > before.json
```

When comparing against this file, Ratify will only compare the text of the rules and will not compare the rules of each class. The result will indicate that this is the case.

<a name="comparing-definitions-programmatically"></a>
#### Comparing Definitions Programmatically

You may also compare two definitions using PHP. The `changes` property of the `Difference` class contains a list of `Change` objects, each of which has `severity`, `subject`, `path`, `before`, and `after` properties:

```php
use Zerotoprod\Ratify\Difference;

$changes = new Difference($before, $after)->changes;
```

<a name="configuration-and-output"></a>
### Configuration and Output

If you wish to use a definition other than your project's `ratify.php` file, you may provide the `--config` option when invoking Ratify:

```shell
vendor/bin/ratify --config=config/ratify.php
```

To receive the result as JSON, which is convenient for scripts and AI agents, you may use the `--format` option:

```shell
vendor/bin/ratify --dirty --format=json
```

You may also write the result to a file using the `--output-to-file` option. By default, the file will use the same format as the console output. However, you may use the `--output-format` option to specify a different format for the file:

```shell
vendor/bin/ratify --test --output-to-file=ratify.json --output-format=json
```

<a name="caching"></a>
#### Caching

Ratify remembers what it has parsed, including the vendor classes that your classes extend, so that the next run only parses the files that have changed. The cache is a single file for each project within your system's temporary directory. An entry is used only if the contents of its file are the same, and the whole cache is discarded when Ratify or PHP-Parser is upgraded. Therefore, you never need to clear it.

You may use the `RATIFY_CACHE` environment variable to store the cache in another folder, which allows your continuous integration pipeline to keep it between jobs:

```shell
RATIFY_CACHE=.cache vendor/bin/ratify --test
```

To disable the cache, you may set the variable to `off`.

<a name="exit-codes"></a>
#### Exit Codes

The `ratify` command will exit with one of the following status codes:

<div class="overflow-auto">

| Exit Code | Description                                                                    |
| --------- | ------------------------------------------------------------------------------ |
| `0`       | Ratify did not find any problems.                                              |
| `1`       | Ratify found a problem.                                                        |
| `2`       | Ratify could not run. For example, your `ratify.php` file may not be valid.    |

</div>

<a name="composer-scripts"></a>
### Composer Scripts

For convenience, you may use Composer scripts to run Ratify alongside your other tools:

```json
{
  "scripts": {
    "check": ["ratify --test", "phpstan analyse", "rector process --dry-run", "pint --test"],
    "fix": ["ratify", "rector process", "pint"]
  }
}
```

The order of the `fix` script is important: Ratify should run first since it writes the configuration files of your other tools, while your code formatter should run last.

> [!NOTE]
> Composer stops at the first command that fails. If you would like to see every failure in your continuous integration pipeline, you should run each command as its own step.

<a name="presets"></a>
## Presets

If you have several projects that share the same rules, you may extract those rules to a preset and distribute it as a Composer package. A preset is a class that implements the `Preset` interface and returns an array of rules from its `define` method:

```php
final readonly class StrictClasses implements Preset
{
    public function __construct(private string $namespace) {}

    public function define(): array
    {
        return [new ClassesIn($this->namespace, must: new BeFinal, because: 'We do not extend our classes.')];
    }
}
```

Once you have defined the preset, you may add it to the `ratify.php` file of each project. Of course, a project may still change a rule for one of its own folders:

```php
new StrictClasses('Acme'),
new ClassesIn('Acme\Models', needNot: BeFinal::class, because: 'The tests make mocks of our models.'),
```

In this example, every class in `Acme` must be `final` except for the classes in `Acme\Models`.

<a name="defining-advanced-presets"></a>
### Defining Advanced Presets

A preset may include other presets, turn off its own rules, and provide settings for your tools. In addition, you may use the `WhenUsing` class to define rules that should only be added when the project uses a given tool:

```php
final readonly class StrictClasses implements Preset
{
    public function __construct(private string $namespace) {}

    public function define(): array
    {
        return [
            new CheckerRule('checker.strict'),
            new ClassesIn($this->namespace, must: new BeFinal),
            // A preset may turn off its own rules.
            new ClassesIn("$this->namespace\\Models", needNot: BeFinal::class, because: 'They are mocked.'),
            // The name has the namespace in it, so that a project can use the preset twice.
            new EveryClass(
                [new In($this->namespace), new Extending(Exception::class)],
                must: new HaveSuffix('Exception'),
                because: 'A catch reads better.',
                name: "$this->namespace.exceptions",
                mayMatchNothing: true,
            ),
            // Ratify adds these only when the project lists the Formatter tool.
            new WhenUsing(Formatter::class, define: fn (): array => [new FormatterRule('imports.sorted')]),
        ];
    }
}
```

> [!WARNING]
> A preset may only change its own rules. It may not replace or turn off a rule that belongs to your `ratify.php` file or to another preset. In addition, `CodeLivesIn` and `Exempt` may only be used within your `ratify.php` file.

<a name="customizing-presets"></a>
### Customizing Presets

Your `ratify.php` file may replace or remove the rules that are provided by a preset. You must provide a reason each time you do so.

<a name="replacing-rules"></a>
#### Replacing Rules

To replace a rule or a tool's setting, you may use the `Replace` class:

```php
new StrictClasses('Acme'),

new Replace(with: new CheckerRule('checker.strict', ['level' => 2]), because: 'The older code is not ready.'),
```

When replacing a `ClassesIn`, only the expectations that you name are replaced. The other expectations will remain, and you will receive any expectations that are added to the preset in the future:

```php
new Replace(with: new ClassesIn('Acme', needNot: BeFinal::class, because: 'They are mocked.'), because: 'Ours differ.'),
```

On the other hand, an `EveryClass` is always replaced in its entirety. If you only want to change its reason, you should copy the rest of the rule, including its `mayAutoFix: false` argument if one is present.

<a name="removing-rules"></a>
#### Removing Rules

To remove a rule, you may use the `Omit` class:

```php
new Omit(EveryClass::class, 'Acme.exceptions', because: 'Ours end in Error.'),
```

When omitting a `ClassesIn`, the entire rule is removed. Therefore, you will not receive any expectations that are added to it in the future. The [`--compare-to` option](#comparing-definitions) will inform you when this happens.

> [!NOTE]
> Ratify will refuse a `Replace` or `Omit` that does not match anything, so you will always know when a preset has renamed one of its rules.

<a name="integrations"></a>
## Integrations

The following integrations demonstrate how to connect Ratify to a variety of popular tools. Each integration consists of an adapter that you may copy into your project, a line that lists the tool in your `ratify.php` file, and the configuration of the tool itself. Before getting started, ensure that the `Tools` namespace has been added to your project's `composer.json` file, as described in the [quickstart](#creating-the-adapter).

> [!NOTE]
> If you would prefer not to write your own adapters, the [Ratify Plugins](https://github.com/zero-to-prod/ratify-plugins) package includes ready-made integrations for PHPStan, Rector, Pest, and Laravel Pint, as well as a variety of additional rules for projects that share Laravel's directory structure.

<div class="overflow-auto">

| Tool                                    | Responsibility | Expectations in the Example                      |
| --------------------------------------- | -------------- | ------------------------------------------------ |
| [Generic Tools](#generic-tools)         | Checks         | `BeFinal`, `HaveSuffix`                          |
| [PHPStan](#phpstan)                     | Checks         | `BeFinal`, `HaveSuffix`, `UseOnly`, `NotUse`     |
| [Psalm](#psalm)                         | Checks         | `BeFinal`, `HaveSuffix`                          |
| [Mago](#mago)                           | Checks         | `BeFinal`, `HaveSuffix`                          |
| [PHP_CodeSniffer](#php-codesniffer)     | Checks         | `BeFinal`, `HaveSuffix`                          |
| [Pest](#pest)                           | Checks         | `BeFinal`, `HaveSuffix`                          |
| [PHPUnit](#phpunit)                     | Checks         | `BeFinal`, `HaveSuffix`                          |
| [Deptrac](#deptrac)                     | Checks         | `NotUse`                                         |
| [Rector](#rector)                       | Fixes          | `BeFinal`                                        |
| [PHP-CS-Fixer](#php-cs-fixer)           | Fixes          | `BeFinal`                                        |
| [Laravel Pint](#laravel-pint)           | Formats        | None                                             |

</div>

You only need to integrate the tools that your project already uses. These adapters are intentionally small, and you are free to extend them with any of the [available expectations](#available-expectations). For adapters that support nearly every expectation, please consult the `tests/Interop` directory of the Ratify repository.

> [!WARNING]
> The `checks` argument should only contain expectations that the adapter actually checks. Ratify trusts this list when determining whether each of your rules is checked by a tool.

<a name="generic-tools"></a>
### Generic Tools

If your tool is written in PHP and is able to provide the path and contents of a file, you may connect it to Ratify using a single class. The following `FileChecker` class accepts a file and returns an error for each rule that the file breaks. It is also used by the Psalm, Mago, and PHP_CodeSniffer integrations below:

<details>
<summary><code>tools/FileChecker.php</code></summary>

```php
<?php

namespace Tools;

use LogicException;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;
use Zerotoprod\Ratify\Expectations\BeFinal;
use Zerotoprod\Ratify\Expectations\HaveSuffix;
use Zerotoprod\Ratify\ExternalTool;
use Zerotoprod\Ratify\Ratify;
use Zerotoprod\Ratify\Requirement;

final readonly class FileChecker
{
    /** The expectations that isBroken() can check. */
    public const array checks = [BeFinal::class, HaveSuffix::class];

    private ExternalTool $Tool;

    public function __construct(private Ratify $Ratify, string $tool)
    {
        $this->Tool = $Ratify->tool(ExternalTool::class, named: $tool);
    }

    /** @return list<array{line: int, message: string}> */
    public function errorsIn(string $path, string $code): array
    {
        $nodes = new ParserFactory()->createForNewestSupportedVersion()->parse($code) ?? [];
        $classes = new NodeFinder()->findInstanceOf($nodes, ClassLike::class);
        $errors = [];

        // Ratify returns the classes of a file in the order that they are written.
        foreach ($this->Ratify->subjectsIn($path, $code) as $index => $Subject) {
            $Checks = $this->Ratify->checksFor($this->Tool, on: $Subject);
            $line = $Subject->line ?? 1;

            foreach ($Checks->requirements as $Requirement) {
                if ($this->isBroken($Requirement, $classes[$index])) {
                    $errors[] = ['line' => $line, 'message' => $Requirement->message];
                }
            }

            // Ratify could not decide. Report it, because it is not a pass.
            foreach ($Checks->undecided as $Undecided) {
                $errors[] = ['line' => $line, 'message' => $Undecided->message];
            }
        }

        return $errors;
    }

    private function isBroken(Requirement $Requirement, ClassLike $Class): bool
    {
        $Expectation = $Requirement->Expectation;

        return match (true) {
            $Expectation instanceof BeFinal => ! ($Class instanceof Class_ && $Class->isFinal()),
            $Expectation instanceof HaveSuffix => ! str_ends_with((string) $Class->name, $Expectation->value),
            default => throw new LogicException($Expectation::class.' is not checked.'),
        };
    }
}
```

</details>

To support another expectation, add it to the `checks` constant and to the `isBroken` method.

To demonstrate, let's create a simple command line tool that checks every file in the project. First, list the tool in your `ratify.php` file:

```php
new ExternalTool('checker', checks: FileChecker::checks, in: ['src']),
```

Next, create a `tools/check.php` script that passes each of the project's files to the `FileChecker`:

```php
<?php

use Tools\FileChecker;
use Zerotoprod\Ratify\Ratify;

require __DIR__.'/../vendor/autoload.php';

$Ratify = Ratify::load(__DIR__.'/../ratify.php');
$FileChecker = new FileChecker($Ratify, tool: 'checker');
$hasErrors = false;

foreach ($Ratify->Source->files() as $path) {
    foreach ($FileChecker->errorsIn($path, file_get_contents("$Ratify->root/$path")) as $error) {
        echo "$path:{$error['line']} {$error['message']}\n";
        $hasErrors = true;
    }
}

exit($hasErrors ? 1 : 0);
```

Finally, run the script. If any rules are broken, the script will display them and exit with a status code of `1`:

```shell
php tools/check.php
```

```text
src/Http/Orders.php:5 Acme\Http\Orders must be final, because: The router finds a controller by its name. [Acme\Http.beFinal]
```

If your tool is not written in PHP, it may [read your rules as JSON](#tools-written-in-other-languages) instead.

<a name="phpstan"></a>
### PHPStan

The PHPStan integration is covered in the [quickstart](#creating-the-adapter). Once you have created the `RatifyRule` class and added it to your `phpstan.neon` file, list PHPStan in your `ratify.php` file:

```php
new ExternalTool('phpstan', checks: RatifyRule::checks, in: ['src']),
```

```shell
vendor/bin/phpstan analyse
```

<a name="psalm"></a>
### Psalm

Psalm may be connected to Ratify using a plugin. First, create the [`FileChecker`](#generic-tools) class if you have not already done so. Then, create the plugin, along with the issue that it reports:

<details>
<summary><code>tools/RatifyPlugin.php</code></summary>

```php
<?php

namespace Tools;

use Psalm\CodeLocation\Raw;
use Psalm\IssueBuffer;
use Psalm\Plugin\EventHandler\AfterFileAnalysisInterface;
use Psalm\Plugin\EventHandler\Event\AfterFileAnalysisEvent;
use Psalm\Plugin\PluginEntryPointInterface;
use Psalm\Plugin\RegistrationInterface;
use SimpleXMLElement;
use Zerotoprod\Ratify\Ratify;

final class RatifyPlugin implements AfterFileAnalysisInterface, PluginEntryPointInterface
{
    private static ?FileChecker $FileChecker = null;

    public function __invoke(RegistrationInterface $registration, ?SimpleXMLElement $config = null): void
    {
        $registration->registerHooksFromClass(self::class);
    }

    public static function afterAnalyzeFile(AfterFileAnalysisEvent $event): void
    {
        self::$FileChecker ??= new FileChecker(Ratify::load(dirname(__DIR__).'/ratify.php'), tool: 'psalm');

        $Source = $event->getStatementsSource();
        $code = $event->getCodebase()->getFileContents($Source->getFilePath());

        foreach (self::$FileChecker->errorsIn($Source->getFilePath(), $code) as $error) {
            // Psalm locates an issue by its offset within the file.
            $lines = array_slice(explode("\n", $code), 0, $error['line'] - 1);
            $start = strlen(implode("\n", $lines)) + ($lines === [] ? 0 : 1);

            IssueBuffer::maybeAdd(new RatifyIssue($error['message'], new Raw($code, $Source->getFilePath(), $Source->getFileName(), $start, $start + 1)));
        }
    }
}
```

</details>

```php
<?php

namespace Tools;

use Psalm\Issue\PluginIssue;

final class RatifyIssue extends PluginIssue {}
```

Next, list Psalm in your `ratify.php` file:

```php
new ExternalTool('psalm', checks: FileChecker::checks, in: ['src']),
```

Finally, register the plugin in the `plugins` section of your project's `psalm.xml` file and run Psalm:

```xml
<plugins>
    <pluginClass class="Tools\RatifyPlugin"/>
</plugins>
```

```shell
vendor/bin/psalm
```

<a name="mago"></a>
### Mago

Mago's analyzer is able to run plugins that are written in PHP. First, create the [`FileChecker`](#generic-tools) class if you have not already done so. Then, create a `tools/mago.php` script that contains the plugin and the worker that runs it:

<details>
<summary><code>tools/mago.php</code></summary>

```php
<?php

use Mago\Sdk\Analyzer\AfterAnalysisContext;
use Mago\Sdk\Analyzer\AfterAnalysisHook;
use Mago\Sdk\Analyzer\Plugin;
use Mago\Sdk\Analyzer\PluginDefinition;
use Mago\Sdk\Analyzer\PluginRegistry;
use Mago\Sdk\Extension;
use Mago\Sdk\Reporting\Issue;
use Mago\Sdk\Reporting\Level;
use Mago\Sdk\SourceLocation;
use Mago\Sdk\Span;
use Mago\Sdk\Worker;
use Tools\FileChecker;
use Zerotoprod\Ratify\Ratify;

require __DIR__.'/../vendor/autoload.php';

$Plugin = new class(Ratify::load(__DIR__.'/../ratify.php')) implements AfterAnalysisHook, Plugin
{
    public function __construct(private readonly Ratify $Ratify) {}

    public function getDefinition(): PluginDefinition
    {
        return new PluginDefinition('ratify', 'Ratify', 'Checks the rules of ratify.php.');
    }

    public function register(PluginRegistry $registry): void
    {
        $registry->registerAfterAnalysisHook($this);
    }

    public function afterAnalysis(AfterAnalysisContext $context): void
    {
        $FileChecker = new FileChecker($this->Ratify, tool: 'mago');

        foreach ($this->Ratify->Source->files() as $path) {
            $code = file_get_contents("{$this->Ratify->root}/$path");

            foreach ($FileChecker->errorsIn($path, $code) as $error) {
                // Mago locates an issue by its offset within the file.
                $lines = array_slice(explode("\n", $code), 0, $error['line'] - 1);
                $start = strlen(implode("\n", $lines)) + ($lines === [] ? 0 : 1);

                $context->report(Level::Error, 'broken', Issue::at($error['message'], new SourceLocation($path, new Span($start, $start + 1))));
            }
        }
    }
};

new Worker(new Extension('acme/ratify', 'Ratify', '1.0.0', analyzerPlugins: [$Plugin]))->run();
```

</details>

Next, list Mago in your `ratify.php` file:

```php
new ExternalTool('mago', checks: FileChecker::checks, in: ['src']),
```

Finally, add the worker to your project's `mago.toml` file and run the analyzer:

```toml
[extension-hosts.ratify]
command = ["php", "tools/mago.php"]
workers = 1
```

```shell
vendor/bin/mago analyze
```

<a name="php-codesniffer"></a>
### PHP_CodeSniffer

PHP_CodeSniffer may be connected to Ratify using a custom standard that contains a single sniff. First, create the [`FileChecker`](#generic-tools) class if you have not already done so. Then, create the sniff in your project's `tools/Ratify/Sniffs/Classes/RulesSniff.php` file:

<details>
<summary><code>tools/Ratify/Sniffs/Classes/RulesSniff.php</code></summary>

```php
<?php

namespace Tools\Ratify\Sniffs\Classes;

use PHP_CodeSniffer\Files\File;
use PHP_CodeSniffer\Sniffs\Sniff;
use Tools\FileChecker;
use Zerotoprod\Ratify\Ratify;

final class RulesSniff implements Sniff
{
    private ?FileChecker $FileChecker = null;

    public function register(): array
    {
        return [T_OPEN_TAG];
    }

    public function process(File $phpcsFile, int $stackPtr): int
    {
        $this->FileChecker ??= new FileChecker(Ratify::load(dirname(__DIR__, 4).'/ratify.php'), tool: 'phpcs');

        $code = $phpcsFile->getTokensAsString(0, $phpcsFile->numTokens);

        foreach ($this->FileChecker->errorsIn($phpcsFile->getFilename(), $code) as $error) {
            $phpcsFile->addErrorOnLine('%s', $error['line'], 'Broken', [$error['message']]);
        }

        // The entire file has been checked, so skip the rest of its tokens.
        return $phpcsFile->numTokens;
    }
}
```

</details>

The standard also needs a `tools/Ratify/ruleset.xml` file:

```xml
<?xml version="1.0"?>
<ruleset name="Ratify" namespace="Tools\Ratify">
    <description>Checks the rules of ratify.php.</description>
</ruleset>
```

Next, list PHP_CodeSniffer in your `ratify.php` file:

```php
new ExternalTool('phpcs', checks: FileChecker::checks, in: ['src']),
```

Then, reference the standard from your project's `phpcs.xml` file:

```xml
<?xml version="1.0"?>
<ruleset name="Acme">
    <file>src</file>
    <autoload>vendor/autoload.php</autoload>
    <rule ref="./tools/Ratify"/>
</ruleset>
```

If your project uses PHP 8.4, PHP_CodeSniffer and PHP-Parser will each attempt to define the same tokens. To prevent this conflict, create a `tools/parser.php` file that loads PHP-Parser first:

```php
<?php

// Before PHP 8.5, PHP-Parser has to define its tokens before PHP_CodeSniffer does.
class_exists(PhpParser\Lexer::class);
```

This file should be added to the `autoload-dev` section of your project's `composer.json` file. After doing so, run the `composer dump-autoload` command:

```json
{
  "autoload-dev": {
    "psr-4": {
      "Tools\\": "tools/"
    },
    "files": ["tools/parser.php"]
  }
}
```

Finally, run PHP_CodeSniffer:

```shell
vendor/bin/phpcs
```

> [!WARNING]
> PHP_CodeSniffer's cache does not detect changes to your `ratify.php` file. If you use the `--cache` option, you should delete the cache after changing your rules.

<a name="pest"></a>
### Pest

When using Pest, each rule of each class may be a test of its own. To get started, list Pest in your `ratify.php` file:

```php
new ExternalTool('pest', checks: [BeFinal::class, HaveSuffix::class], in: ['src']),
```

Then, create a `tests/ArchitectureTest.php` file:

```php
<?php

use Zerotoprod\Ratify\Expectations\BeFinal;
use Zerotoprod\Ratify\Expectations\HaveSuffix;
use Zerotoprod\Ratify\ExternalTool;
use Zerotoprod\Ratify\Ratify;
use Zerotoprod\Ratify\Requirement;

$Ratify = Ratify::load(dirname(__DIR__).'/ratify.php');
$Checks = $Ratify->allChecksFor($Ratify->tool(ExternalTool::class, named: 'pest'));

test('the class follows the rule', function (Requirement $Requirement) {
    $Class = new ReflectionClass($Requirement->Subject->class);
    $Expectation = $Requirement->Expectation;

    $isKept = match (true) {
        $Expectation instanceof BeFinal => $Class->isFinal(),
        $Expectation instanceof HaveSuffix => str_ends_with($Class->getShortName(), $Expectation->value),
        default => throw new LogicException($Expectation::class.' is not checked.'),
    };

    expect($isKept)->toBeTrue($Requirement->message);
})->with(function () use ($Checks) {
    foreach ($Checks->requirements as $Requirement) {
        yield "{$Requirement->Subject->class} $Requirement->rule" => [$Requirement];
    }
});

test('every rule is decided', function () use ($Checks) {
    expect(array_column($Checks->undecided, 'message'))->toBe([]);
});
```

```shell
vendor/bin/pest tests/ArchitectureTest.php
```

> [!NOTE]
> You may also use Pest's own architecture expectations, such as `toBeFinal`. However, these expectations pass when Pest does not find the class. The `tests/Interop/Pest/Expects.php` file in the Ratify repository demonstrates how to guard against this.

<a name="phpunit"></a>
### PHPUnit

The PHPUnit integration is similar to that of Pest. First, list PHPUnit in your `ratify.php` file:

```php
new ExternalTool('phpunit', checks: [BeFinal::class, HaveSuffix::class], in: ['src']),
```

Then, create a `tests/RatifyTest.php` file that uses a data provider to test each rule of each class:

<details>
<summary><code>tests/RatifyTest.php</code></summary>

```php
<?php

namespace Tests;

use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Zerotoprod\Ratify\Checks;
use Zerotoprod\Ratify\Expectations\BeFinal;
use Zerotoprod\Ratify\Expectations\HaveSuffix;
use Zerotoprod\Ratify\ExternalTool;
use Zerotoprod\Ratify\Ratify;
use Zerotoprod\Ratify\Requirement;

final class RatifyTest extends TestCase
{
    public static function requirements(): iterable
    {
        foreach (self::checks()->requirements as $Requirement) {
            yield "{$Requirement->Subject->class} $Requirement->rule" => [$Requirement];
        }
    }

    #[DataProvider('requirements')]
    public function test_the_class_follows_the_rule(Requirement $Requirement): void
    {
        $Class = new ReflectionClass($Requirement->Subject->class);
        $Expectation = $Requirement->Expectation;

        $isKept = match (true) {
            $Expectation instanceof BeFinal => $Class->isFinal(),
            $Expectation instanceof HaveSuffix => str_ends_with($Class->getShortName(), $Expectation->value),
            default => throw new LogicException($Expectation::class.' is not checked.'),
        };

        $this->assertTrue($isKept, $Requirement->message);
    }

    public function test_every_rule_is_decided(): void
    {
        $this->assertSame([], array_column(self::checks()->undecided, 'message'));
    }

    private static function checks(): Checks
    {
        $Ratify = Ratify::load(dirname(__DIR__).'/ratify.php');

        return $Ratify->allChecksFor($Ratify->tool(ExternalTool::class, named: 'phpunit'));
    }
}
```

</details>

```shell
vendor/bin/phpunit tests/RatifyTest.php
```

<a name="deptrac"></a>
### Deptrac

Deptrac checks which classes your code uses, making it a great fit for the `NotUse` expectation. The following class creates a Deptrac layer for each class that has a rule, as well as a layer for what each rule forbids:

<details>
<summary><code>tools/DeptracLayers.php</code></summary>

```php
<?php

namespace Tools;

use Deptrac\Deptrac\Contract\Config\AnalyserConfig;
use Deptrac\Deptrac\Contract\Config\CollectorConfig;
use Deptrac\Deptrac\Contract\Config\CollectorType;
use Deptrac\Deptrac\Contract\Config\DeptracConfig;
use Deptrac\Deptrac\Contract\Config\EmitterType;
use Deptrac\Deptrac\Contract\Config\Layer;
use Deptrac\Deptrac\Contract\Config\Ruleset;
use LogicException;
use Zerotoprod\Ratify\Expectations\NotUse;
use Zerotoprod\Ratify\ExternalTool;
use Zerotoprod\Ratify\Ratify;

final class DeptracLayers
{
    /** The expectations that configure() can check. */
    public const array checks = [NotUse::class];

    public static function configure(DeptracConfig $Config, Ratify $Ratify): void
    {
        $Checks = $Ratify->allChecksFor($Ratify->tool(ExternalTool::class, named: 'deptrac'));

        // Deptrac cannot report these, and leaving them out would be a pass.
        $Checks->undecided === [] || throw new LogicException(implode("\n", array_column($Checks->undecided, 'message')));

        $layers = [];
        $denied = [];

        // Create a layer for each class that has a rule, and a layer for what the rule forbids.
        foreach ($Checks->requirements as $Requirement) {
            $class = $Requirement->Subject->class ?? throw new LogicException("{$Requirement->Subject->path} does not declare a class.");
            $names = implode('|', array_map(fn (string $name): string => str_replace('\*', '[^\\\\]*', preg_quote($name, '/')), $Requirement->Expectation->values));

            $layers[$class] ??= Layer::withName($class)->collectors(self::collector(CollectorType::TYPE_CLASS_NAME_REGEX, '/^'.preg_quote($class, '/').'$/'));
            $layers[$Requirement->rule] ??= Layer::withName($Requirement->rule)->collectors(
                self::collector(CollectorType::TYPE_CLASS_NAME_REGEX, "/^(?:$names)(?:$|\\\\)/i"),
                self::collector(CollectorType::TYPE_FUNCTION_NAME, "^(?:$names)(?:$|\\\\)"),
            );
            $denied[$class][] = $Requirement->rule;
        }

        // Each layer may use every layer, except for those that its rules forbid.
        $rulesets = array_map(
            fn (Layer $Layer): Ruleset => Ruleset::forLayer($Layer)->accesses(...array_values(array_diff_key($layers, array_flip($denied[$Layer->name] ?? [])))),
            $layers,
        );

        $Config->paths(...array_map(fn (string $path): string => "$Ratify->root/$path", array_values($Ratify->Source->roots)))
            ->analyser(AnalyserConfig::create([EmitterType::CLASS_TOKEN, EmitterType::FUNCTION_CALL, EmitterType::FUNCTION_TOKEN]))
            ->layers(...array_values($layers))
            ->rulesets(...array_values($rulesets));
    }

    /** Deptrac's own collectors escape backslashes, which breaks a regular expression that contains a namespace. */
    private static function collector(CollectorType $Type, string $value): CollectorConfig
    {
        return new class($Type, $value) extends CollectorConfig
        {
            public function __construct(CollectorType $Type, private readonly string $value)
            {
                $this->collectorType = $Type;
            }

            public function toArray(): array
            {
                return ['value' => $this->value, 'type' => $this->collectorType->value, 'private' => $this->private];
            }
        };
    }
}
```

</details>

Next, list Deptrac in your `ratify.php` file:

```php
new ExternalTool('deptrac', checks: DeptracLayers::checks, in: ['src']),
```

Finally, create a `deptrac.php` file in the root directory of your project and provide it to Deptrac. Since this file is written in PHP, your layers will always match your `ratify.php` file:

```php
<?php

use Deptrac\Deptrac\Contract\Config\DeptracConfig;
use Tools\DeptracLayers;
use Zerotoprod\Ratify\Ratify;

return static function (DeptracConfig $Config): void {
    DeptracLayers::configure($Config, Ratify::load(__DIR__.'/ratify.php'));
};
```

```shell
vendor/bin/deptrac analyse --config-file=deptrac.php
```

Deptrac displays its own message instead of Ratify's, but the message will include the name of the rule, such as `Acme\Orders.notUse`.

> [!WARNING]
> Deptrac considers a class that is named in a docblock to be used, while Ratify [does not](#what-counts-as-a-use). If you would like Deptrac to ignore docblocks, please consult the `tests/Interop/Deptrac/OnlyUses.php` file in the Ratify repository.

<a name="fixing-code"></a>
#### Fixing Code

The remaining integrations change your code instead of checking it. Rector and PHP-CS-Fixer may share the following `FixerTool` class, which describes a tool that is able to fix some of your rules:

<details>
<summary><code>tools/FixerTool.php</code></summary>

```php
<?php

namespace Tools;

use Zerotoprod\Ratify\Expectation;
use Zerotoprod\Ratify\Fixer;
use Zerotoprod\Ratify\Paths;
use Zerotoprod\Ratify\Ratify;
use Zerotoprod\Ratify\Subject;

final readonly class FixerTool implements Fixer
{
    private Paths $Paths;

    public function __construct(private string $name, private array $fixes, array $in)
    {
        $this->Paths = new Paths($in);
    }

    public function key(): string
    {
        return $this->name;
    }

    public function reads(): array
    {
        return [];
    }

    public function settings(Ratify $Ratify): array
    {
        return $this->Paths->settings();
    }

    public function canFix(Expectation $Expectation, Ratify $Ratify): bool
    {
        return in_array($Expectation::class, $this->fixes, true);
    }

    public function looksAt(string $path): bool
    {
        return $this->Paths->contains($path);
    }

    /** A class that is extended cannot be made final. */
    public static function isExtended(Ratify $Ratify, string $class): bool
    {
        return array_any($Ratify->Subjects->all(), fn (Subject $Subject): bool => in_array($class, $Subject->parents(), true));
    }
}
```

</details>

> [!NOTE]
> A tool that fixes a rule does not count as a tool that checks it. Therefore, your `ratify.php` file must also contain a tool that checks the rule, such as PHPStan.

<a name="rector"></a>
### Rector

First, create the [`FixerTool`](#fixing-code) class if you have not already done so. Then, create a Rector rule that makes a class `final` when your rules require it. Classes that are abstract or extended by another class are left for you to fix:

<details>
<summary><code>tools/RatifyRector.php</code></summary>

```php
<?php

namespace Tools;

use PhpParser\Modifiers;
use PhpParser\Node;
use PhpParser\Node\Stmt\Class_;
use Rector\Contract\Rector\ConfigurableRectorInterface;
use Rector\Rector\AbstractRector;
use Symplify\RuleDocGenerator\ValueObject\RuleDefinition;
use Zerotoprod\Ratify\Expectations\BeFinal;
use Zerotoprod\Ratify\Ratify;

final class RatifyRector extends AbstractRector implements ConfigurableRectorInterface
{
    /** The expectations that refactor() can fix. */
    public const array fixes = [BeFinal::class];

    private Ratify $Ratify;

    public function configure(array $configuration): void
    {
        $this->Ratify = Ratify::load($configuration['definition']);
    }

    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Fixes the classes that break a rule of ratify.php', []);
    }

    public function getNodeTypes(): array
    {
        return [Class_::class];
    }

    /** @param  Class_  $node */
    public function refactor(Node $node): ?Node
    {
        $class = (string) $node->namespacedName;
        $Subject = $this->Ratify->Subjects->of($class);

        if ($Subject === null || $node->isFinal() || $node->isAbstract() || FixerTool::isExtended($this->Ratify, $class)) {
            return null;
        }

        foreach ($this->Ratify->fixesFor($this->Ratify->tool(FixerTool::class, named: 'rector'), on: $Subject) as $Requirement) {
            if ($Requirement->Expectation instanceof BeFinal) {
                $node->flags |= Modifiers::FINAL;

                return $node;
            }
        }

        return null;
    }
}
```

</details>

Next, list Rector in your `ratify.php` file:

```php
new FixerTool('rector', fixes: RatifyRector::fixes, in: ['src']),
```

Finally, register the rule in your project's `rector.php` file and run Rector:

```php
<?php

use Rector\Config\RectorConfig;
use Tools\RatifyRector;
use Zerotoprod\Ratify\Ratify;

$definition = __DIR__.'/ratify.php';

return RectorConfig::configure()
    ->withPaths([__DIR__.'/src'])
    ->withConfiguredRule(RatifyRector::class, [
        'definition' => $definition,
        // Rector caches its results. This makes it look again after ratify.php changes.
        'fingerprint' => Ratify::load($definition)->fingerprint(),
    ]);
```

```shell
vendor/bin/rector process
```

<a name="php-cs-fixer"></a>
### PHP-CS-Fixer

First, create the [`FixerTool`](#fixing-code) class if you have not already done so. Then, create a custom fixer that makes a class `final` when your rules require it:

<details>
<summary><code>tools/RatifyFixer.php</code></summary>

```php
<?php

namespace Tools;

use PhpCsFixer\Fixer\ConfigurableFixerInterface;
use PhpCsFixer\FixerConfiguration\FixerConfigurationResolver;
use PhpCsFixer\FixerConfiguration\FixerConfigurationResolverInterface;
use PhpCsFixer\FixerConfiguration\FixerOptionBuilder;
use PhpCsFixer\FixerDefinition\FixerDefinition;
use PhpCsFixer\FixerDefinition\FixerDefinitionInterface;
use PhpCsFixer\Tokenizer\Token;
use PhpCsFixer\Tokenizer\Tokens;
use SplFileInfo;
use Zerotoprod\Ratify\Expectations\BeFinal;
use Zerotoprod\Ratify\Ratify;

final class RatifyFixer implements ConfigurableFixerInterface
{
    /** The expectations that fix() can fix. */
    public const array fixes = [BeFinal::class];

    private Ratify $Ratify;

    public function configure(array $configuration): void
    {
        $this->Ratify = Ratify::load($configuration['definition']);
    }

    public function getConfigurationDefinition(): FixerConfigurationResolverInterface
    {
        return new FixerConfigurationResolver([
            new FixerOptionBuilder('definition', 'The path of ratify.php.')->setAllowedTypes(['string'])->getOption(),
            new FixerOptionBuilder('fingerprint', 'The fingerprint of the definition.')->setAllowedTypes(['string'])->getOption(),
        ]);
    }

    public function getName(): string
    {
        return 'Acme/ratify';
    }

    public function getDefinition(): FixerDefinitionInterface
    {
        return new FixerDefinition('Fixes the classes that break a rule of ratify.php.', []);
    }

    public function isCandidate(Tokens $tokens): bool
    {
        return $tokens->isTokenKindFound(T_CLASS);
    }

    public function isRisky(): bool
    {
        return true;
    }

    public function getPriority(): int
    {
        return 0;
    }

    public function supports(SplFileInfo $file): bool
    {
        return true;
    }

    public function fix(SplFileInfo $file, Tokens $tokens): void
    {
        $Tool = $this->Ratify->tool(FixerTool::class, named: 'php-cs-fixer');

        foreach ($this->Ratify->subjectsIn($file->getRealPath(), $tokens->generateCode()) as $Subject) {
            if ($Subject->class === null || FixerTool::isExtended($this->Ratify, $Subject->class)) {
                continue;
            }

            foreach ($this->Ratify->fixesFor($Tool, on: $Subject) as $Requirement) {
                if ($Requirement->Expectation instanceof BeFinal) {
                    $this->makeFinal($tokens, $Subject->class);
                }
            }
        }
    }

    private function makeFinal(Tokens $tokens, string $class): void
    {
        $name = substr((string) strrchr("\\$class", '\\'), 1);

        foreach ($tokens->findGivenKind(T_CLASS) as $index => $Token) {
            if ($tokens[$tokens->getNextMeaningfulToken($index)]->getContent() !== $name) {
                continue;
            }

            // The class may have other modifiers, such as `readonly`.
            for ($first = $index; $tokens[$previous = $tokens->getPrevMeaningfulToken($first)]->isGivenKind([T_ABSTRACT, T_FINAL, T_READONLY]); $first = $previous) {
                if (! $tokens[$previous]->isGivenKind(T_READONLY)) {
                    return;
                }
            }

            $tokens->insertAt($first, [new Token([T_FINAL, 'final']), new Token([T_WHITESPACE, ' '])]);

            return;
        }
    }
}
```

</details>

Next, list PHP-CS-Fixer in your `ratify.php` file:

```php
new FixerTool('php-cs-fixer', fixes: RatifyFixer::fixes, in: ['src']),
```

Finally, register the fixer in your project's `.php-cs-fixer.php` file and run PHP-CS-Fixer:

```php
<?php

use PhpCsFixer\Config;
use PhpCsFixer\Finder;
use Tools\RatifyFixer;
use Zerotoprod\Ratify\Ratify;

$definition = __DIR__.'/ratify.php';

return new Config()
    ->setRiskyAllowed(true)
    ->registerCustomFixers([new RatifyFixer])
    ->setRules([
        'Acme/ratify' => [
            'definition' => $definition,
            // PHP-CS-Fixer caches its results. This makes it look again after ratify.php changes.
            'fingerprint' => Ratify::load($definition)->fingerprint(),
        ],
    ])
    ->setFinder(Finder::create()->in(__DIR__.'/src'));
```

```shell
vendor/bin/php-cs-fixer fix
```

<a name="laravel-pint"></a>
### Laravel Pint

Pint does not check any of your rules, and it is not able to read PHP configuration files. However, Ratify can write its `pint.json` file for you, allowing you to manage the files that Pint should skip alongside the rest of your exemptions. To accomplish this, create a tool that implements the `WritesFiles` interface:

<details>
<summary><code>tools/PintTool.php</code></summary>

```php
<?php

namespace Tools;

use Zerotoprod\Ratify\DisabledRule;
use Zerotoprod\Ratify\OwnsRules;
use Zerotoprod\Ratify\Ratify;
use Zerotoprod\Ratify\WritesFiles;

final readonly class PintTool implements OwnsRules, WritesFiles
{
    public function __construct(private string $preset) {}

    public function key(): string
    {
        return 'pint';
    }

    public function reads(): array
    {
        return [];
    }

    public function settings(Ratify $Ratify): array
    {
        return ['preset' => $this->preset];
    }

    /** Pint skips a file as a whole, so an Exempt may only name Pint itself. */
    public function owns(string $rule, Ratify $Ratify): bool
    {
        return $rule === 'pint';
    }

    public function files(Ratify $Ratify): array
    {
        $skipped = array_map(
            fn (DisabledRule $DisabledRule): string => '#^'.preg_quote($DisabledRule->path, '#').'(/|$)#',
            $Ratify->disabledRulesFor($this),
        );

        return ['pint.json' => json_encode(['preset' => $this->preset, 'notPath' => $skipped], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n"];
    }
}
```

</details>

Next, list Pint in your `ratify.php` file, as well as anything that it should skip:

```php
new PintTool(preset: 'laravel'),

new Exempt('src/Generated', from: 'pint', because: 'It is written by a generator.'),
```

Finally, run Ratify to write the `pint.json` file before running Pint:

```shell
vendor/bin/ratify

vendor/bin/pint
```

> [!WARNING]
> Ratify will overwrite your existing `pint.json` file. Before running Ratify, you should move any custom Pint configuration into the `files` method of your `PintTool` class.

You may use the same approach for any other tool that reads a static configuration file.

<a name="connecting-tools"></a>
## Connecting Tools

Each tool that checks your code should be listed in your definition. Most tools may be described using the `ExternalTool` class, which accepts the name of the tool, the expectations that the tool is able to check, and the folders that it reads:

```php
new ClassesIn('Acme\Http', must: [new BeFinal, new HaveSuffix('Controller')], because: 'The router finds a controller by its name.'),

new ExternalTool('phpstan', checks: RatifyRule::checks, in: ['src']),
new ExternalTool('phpcs', checks: [BeFinal::class], in: ['src', 'tests']),
```

In this example, both PHPStan and PHP_CodeSniffer check the same `BeFinal` expectation. When you change the `ClassesIn`, the rule changes for both tools.

Each tool also needs an [adapter](#writing-adapters). The [integrations](#integrations) documentation contains an adapter for each of the most popular tools, while the `tests/Interop` directory of the Ratify repository contains more complete examples.

<a name="tools-written-in-other-languages"></a>
### Tools Written in Other Languages

A tool that is not written in PHP cannot read your `ratify.php` file. Instead, it may read your rules as JSON. First, add the tool to your definition:

```php
new ExternalTool('depcheck', checks: [NotUse::class], in: ['src']),
```

Then, use the `--show` option to print your definition as JSON. In this example, we will use [`jq`](https://jqlang.org) to retrieve only the rules that are checked by `depcheck`:

```shell
vendor/bin/ratify --show | jq '.checks | map_values(map_values(map(select(.tools | index("depcheck")))))'
```

The output contains the rules for each file and class. If a class does not have any rules, its list will be empty:

```json
{
  "src/Orders/PlaceOrder.php": {
    "Acme\\Orders\\PlaceOrder": [
      {
        "rule": "Acme\\Orders.notUse",
        "must": { "notUse": ["Acme\\Database"] },
        "because": "Order code must run without a database.",
        "message": "Acme\\Orders\\PlaceOrder must not use Acme\\Database, because: Order code must run without a database. [Acme\\Orders.notUse]",
        "line": 7,
        "mayAutoFix": true,
        "tools": ["depcheck", "phpstan"]
      }
    ]
  }
}
```

When a class breaks a rule, the tool should display the rule's `message`. The complete structure of the JSON is described by the `schema/definition.json` file.

> [!WARNING]
> The JSON also contains an `undecided` list, which holds each rule that Ratify could not decide. Your tool must report these rules, as well as any expectation that it does not recognize.

<a name="writing-tool-classes"></a>
### Writing Tool Classes

If a tool needs settings or rules of its own, you may write your own class instead of using `ExternalTool`. Your class should implement one or more of the following interfaces:

<div class="overflow-auto">

| Interface      | Description                                                                                                                         |
| -------------- | ----------------------------------------------------------------------------------------------------------------------------------- |
| `Tool`         | A tool that reads settings. The `reads` method lists the types of settings, and `settings` returns only the tool's own settings.    |
| `Contribution` | A setting that is read by a tool. The setting must have a `key` method, and its other properties should be public.                  |
| `Checker`      | A tool that checks classes. The `canCheck` method determines which expectations it checks, and `looksAt` which files it reads.      |
| `LooksAt`      | A tool that does not read every file. The `looksAt` method determines which files it reads. A `Checker` is one.                     |
| `NamesPlaces`  | A setting that is about places. Ratify reports a place that is not there, or that no tool which reads the setting looks at.         |
| `SelectsClasses` | A setting that holds selectors. Ratify reports one that is empty, selects no class, or names what is not there.                  |
| `Fixer`        | A tool that changes code. The `canFix` method determines which expectations it fixes.                                               |
| `OwnsRules`    | A tool that has its own rules. These rules may be named by an `Exempt`.                                                             |
| `WritesFiles`  | A tool that cannot read PHP. The `files` method returns the tool's configuration files, which are written by `vendor/bin/ratify`.   |

</div>

When working with settings, Ratify treats two equal settings as one, and will refuse two settings that share a key but are otherwise different.

A `Fixer` is not considered to be a tool that checks your code, so another tool must check the rules that it fixes. If your tool does both, it should implement both interfaces.

> [!NOTE]
> When implementing the `looksAt` method, you may use `new Paths($in, $skipping)` to do the work for you.

<a name="writing-adapters"></a>
### Writing Adapters

An adapter asks Ratify for the classes in a file, and then for the rules of each class:

```php
$Ratify = Ratify::load(__DIR__.'/ratify.php');
// When the definition has two tools of this class, add `named:` with the name of yours.
$MyChecker = $Ratify->tool(MyChecker::class);

// $code is the text of the file. Leave it out, and Ratify reads the file.
foreach ($Ratify->subjectsIn($path, $code) as $Subject) {
    $Checks = $Ratify->checksFor($MyChecker, on: $Subject);

    foreach ($Checks->requirements as $Requirement) {
        // Check $Requirement->Expectation. When the class breaks it, report $Requirement->message.
        // For UseOnly, NotUse and BeUsedOnlyBy, ask $Requirement->allows($symbol).
    }

    foreach ($Checks->undecided as $Undecided) {
        // Ratify could not decide. Report $Undecided->message. It is not a pass.
    }
}
```

A file that does not declare a class also has a `Subject`. In this case, the subject's `class` property will be `null`.

<a name="lazy-rule-checks"></a>
#### Lazy Rule Checks

A tool that registers one check for each rule may list the candidate rule names without reading the project, and ask for the checks of one rule only when that check runs:

```php
foreach ($Ratify->rulesFor($MyChecker) as $rule) {
    $Checks = $Ratify->checksForRule($MyChecker, $rule);

    // $Checks has the same requirements and undecided rows as filtering allChecksFor() to $rule.
}
```

`rulesFor()` reads no project files. `checksForRule()` reads only the namespace prefix of a `ClassesIn` folder, plus any files needed to resolve the ancestors of the classes in it. An `EveryClass` selector can match any class, so it still reads all configured `namespaces` in this version. Files read by one rule are parsed at most once for the whole definition, so a later rule or a full `allChecksFor()` reuses the shared parse cache. `checksForRule()` throws an `InvalidArgumentException` for a rule that is not in the definition or that the tool cannot check; a rule that matches nothing or is wholly exempt returns empty `Checks`.

<a name="creating-subjects-manually"></a>
#### Creating Subjects Manually

If your tool already knows the parents of a class, you may create the `Subject` yourself so that Ratify does not need to read the file:

```php
new Subject($path, 'Acme\Rules\OpenRule', Kind::Class_, parents: $parents, interfaces: $interfaces, traits: $traits, attributes: $attributes, unresolved: $notFound)
```

If you omit one of the lists, Ratify will consider it to be unknown, and an exception will be thrown when a rule needs it.

<a name="available-methods"></a>
#### Available Methods

The `Ratify` class provides a variety of methods that are helpful when writing a tool:

<div class="overflow-auto">

| Method                                  | Description                                                                                                                              |
| --------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------- |
| `all($type)`                            | Get the settings of the given type. This is the only method that may be called within `canCheck`, `canFix`, and `owns`.                  |
| `allChecksFor($Checker)`                | Get the rules for all of the classes in the project.                                                                                     |
| `checksForRule($Checker, $rule)`        | Get the rules for one rule, reading only the folder prefix of a `ClassesIn` rule when possible.                                         |
| `disabledRulesFor($Tool)`               | Get the places where the tool's own rules are turned off, and why.                                                                       |
| `pathsOf($name)`                        | Get the files and folders of a namespace, class, or path.                                                                                |
| `skippedPaths()`                        | Get the files and folders of `skipping`, for a tool that must be told what to leave out.                                                 |
| `Source->classOf($path)`                | Get the name that a file or folder has in `namespaces`, or `null` when it is in none of them.                                            |
| `fingerprint()`                         | Get a string that changes when the definition changes. If your tool caches its results, you should store this string alongside them.     |
| `fixesFor($Fixer, on: $Subject)`        | Get the rules that a tool may fix in a class. Undecided rules, exempt rules, and rules with `mayAutoFix: false` are not included.        |
| `Ratify::nameMatches($name, $symbol)`   | Determine if a name given to `UseOnly`, `NotUse`, or `BeUsedOnlyBy` matches a class or function.                                         |
| `problems()`                            | Get the problems with the definition. You should report these in one place instead of in each tool.                                      |
| `rulesFor($Checker)`                    | Get the names of the rules that the definition gives and the tool can check, without reading the project.                                 |
| `tool($class, named: $name)`            | Get a tool from the definition.                                                                                                          |

</div>

<a name="custom-expectations"></a>
### Custom Expectations

If none of the [available expectations](#available-expectations) fit your needs, you may write your own. An expectation should implement the `Expectation` interface, use the `HoldsValue` trait, and define the `appliesTo` and `name` methods.

The expectation's name should begin with the name of your company or tool, such as `acme.haveDocblock`. When Ratify builds a message, the rest of the name is placed after the word "must", resulting in "must have docblock". If this does not form a proper sentence, you may define a `describe` method.

> [!WARNING]
> The properties of an expectation must be exactly the values that were given to its constructor. You should not compute one property from another, since Ratify prints, compares, and fills in these properties.

An expectation whose values name classes, namespaces or functions may also implement the `NamesSymbols` interface. Ratify then reports each name in one of your `namespaces` that is not there, so that a typo or rename does not leave the rule asking nothing.

Of course, a tool must support your expectation in order to check it. If you are writing a tool and anticipate that others will add their own expectations to it, you should allow them to add a setting that is read by your tool's `canCheck` method.

<a name="custom-selectors"></a>
### Custom Selectors

To write your own selector, implement the `Selector` interface, use the `HoldsData` trait, and define the `name`, `captures`, and `match` methods. Like expectations, the properties of a selector must be exactly the values that were given to its constructor.

<a name="moving-folders"></a>
## Moving Folders

Renaming a folder that has rules requires you to change the folder's files, their namespaces, and your `ratify.php` file. The `FolderMove` class can assist you with this process. To get started, ensure that the folder is [named by an enum](#naming-folders-with-enums) and that your `ratify.php` file uses the enum's case instead of a string.

Next, create a `FolderMove` instance and invoke its `move` method. In this example, we will rename `Acme\Http` to `Acme\Web`:

```php
$FolderMove = new FolderMove(Layer::http, to: 'Acme\Web', in: Ratify::load(__DIR__.'/ratify.php'));
$FolderMove->move();

print_r($FolderMove->renamedClasses);
```

The `move` method will move the folder, update the namespace of each moved file, and update the value of the enum's case. It will also update the folder's paths in your `composer.json` file.

<a name="updating-references"></a>
#### Updating References

The `move` method does not update the other files that use the moved classes. However, the `FolderMove` class offers the following property and methods to help you update them:

<div class="overflow-auto">

| Name                    | Description                                                                                                                       |
| ----------------------- | --------------------------------------------------------------------------------------------------------------------------------- |
| `renamedClasses`        | The old and new name of each class. You may provide this list to a tool that renames classes, such as Rector.                     |
| `filesToUpdate($files)` | Get the PHP files that use the old name. These are the only files that you need to provide to that tool.                          |
| `linesLeft($files)`     | Get each line that still contains the old name. You should review these lines yourself.                                           |

</div>

<a name="documentation-publishing"></a>
## Documentation Publishing

You may publish this documentation to your project so that it is available to your AI agents. By default, it will be placed in the `docs/zero-to-prod/ratify` directory:

```shell
vendor/bin/zero-to-prod-ratify
```

If you would like to publish the documentation to a different directory, you may provide its path to the command:

```shell
vendor/bin/zero-to-prod-ratify /path/to/your/docs
```

You may also automate this process by adding the command to the `scripts` section of your project's `composer.json` file:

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

<a name="local-development"></a>
## Local Development

When contributing to Ratify, you should run its checks using PHP 8.4, which is the oldest version that Ratify supports. To get started, build the Docker image and install Ratify's dependencies:

```shell
docker build --target composer --tag ratify-8.4 docker/8.4

docker run --rm --volume "$PWD":/app ratify-8.4 composer update
```

Once the dependencies have been installed, you may use the `check` script to run all of the checks without changing any files:

```shell
docker run --rm --volume "$PWD":/app ratify-8.4 composer check
```

To fix any issues that can be fixed automatically, you may use the `fix` script:

```shell
docker run --rm --volume "$PWD":/app ratify-8.4 composer fix
```

> [!NOTE]
> The `tests/ExampleTest.php` file verifies that the [complete definition](#a-full-ratifyphp) in this documentation matches the `tests/Fixtures/example/ratify.php` file. If you change one, be sure to change the other.

<a name="contributing"></a>
## Contributing

Thank you for considering contributing to Ratify! Contributions, issues, and feature requests are welcome. If you are looking for a place to start, feel free to check the [issues](https://github.com/zero-to-prod/ratify/issues) page.

To submit a change:

1. Fork the repository.
2. Create a new branch (`git checkout -b feature-branch`).
3. Commit your changes (`git commit -m 'Add some feature'`).
4. Push to the branch (`git push origin feature-branch`).
5. Create a new pull request.
