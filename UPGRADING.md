# Upgrading from version 5.5 to 5.6

An allowance that the project does not need is now reported, as an `unusedExemption` problem. Remove its argument:

- `mayMatchNothing` on an `EveryClass`, when its selector now selects a class.
- `mayBeMissing` on a `ClassesIn`, when its folder now holds a PHP file. Or on a `CodeLivesIn`, when its folders now have classes.
- `mayChangeNothing` on an `Exempt`, when the exemption now turns something off.

Run `vendor/bin/ratify --test` to list them.

A removed item of an exclusion, such as an `except:` entry, is now `Stronger`, and an added one is `Weaker`. Before, both were `May be weaker`. `--compare-to` therefore no longer fails for a removal alone.

An `eachFolder` rule asks of a class only when the folder of that class is there and is not in `exceptFolders`. A class with no folder, or in an excepted folder, is no longer asked. Remove an `Exempt` that existed only for such a class.

# Upgrading from version 3 to version 4

Version 4 refuses `**` in a name or a path. It was accepted, but meant no more than `*`, which is one part of a name. So `new NotUse('Acme\**\Read')` let a class use `Acme\A\B\Read\Find`.

Write a name for each depth that you mean:

```php
// Version 3
new NotUse('Acme\**\Read'),

// Version 4
new NotUse('Acme\*\Read', 'Acme\*\*\Read'),
```

It is refused in `skipping`, `Exempt` and `Except`, in the selectors and expectations of a `ClassesIn` and an `EveryClass`, and in the places and selectors of a tool's settings. A selector or expectation of your own may still have it, and so may the settings that a tool reads itself, such as `excludePaths`.

# Upgrading from version 2 to version 3

Version 3 renames most of the API, so that `ratify.php` reads as sentences. Your rules mean the same as before.

```php
// Version 2
new Shape('Acme\Http', [new IsFinal, new HasSuffix('Controller')], because: 'The router finds a controller by its name.'),

// Version 3: "Classes in Acme\Http must be final, have suffix Controller, because ..."
new ClassesIn('Acme\Http', must: [new BeFinal, new HaveSuffix('Controller')], because: 'The router finds a controller by its name.'),
```

1. Change `ratify.php` and your presets, with the tables below.
2. Change your [adapters and tools](#tools).
3. Run `vendor/bin/ratify --test`. It lists what is still wrong.
4. Make your [saved files](#saved-files) again.

**Rename a class and change its arguments in one step.** `Rule`, `Covers`, `Exemption` and `FolderMove` take their arguments in another order now.

## Rules

| Version 2 | Version 3 |
|---|---|
| `new Shape($folder, $expect, because: ...)` | `new ClassesIn($folder, must: $expect, because: ...)` |
| `new Rule($name, $selector, $expect, because: ...)` | `new EveryClass($selector, must: $expect, because: ..., name: $name)` |
| `new Rule($name, 'Acme\Http', ...)` | `new EveryClass(new In('Acme\Http'), ...)` |
| `new Rule($name, new AllOf($one, $two), ...)` | `new EveryClass([$one, $two], ...)`. `AllOf` still works |
| `new Covers($folders)` | `new CodeLivesIn($folders)` |
| `new Covers($folders, below: false, classes: $names)` | `new CodeLivesIn($folders, eachContaining: $names, includingSubfolders: false)` |

## Turning off a rule

| Version 2 | Version 3 |
|---|---|
| `new Exemption(IsFinal::class, in: $class, because: ...)` | `new Exempt($class, from: BeFinal::class, because: ...)` |
| `new Except($class, because: ..., of: MayUse::class)` | `new Except($class, from: UseOnly::class, because: ...)` |
| `new Shape($folder, without: new Without(IsFinal::class, because: ...))` | `new ClassesIn($folder, needNot: BeFinal::class, because: ...)` |
| Two `Without` with different reasons | `needNot: [BeFinal::class => '...', BeReadonly::class => '...']` |
| `optional: true` of `Without` | Gone. Leave out a `needNot` that turns off nothing |

## `optional` and `fix`

| On | Version 2 | Version 3 |
|---|---|---|
| `ClassesIn`, `CodeLivesIn` | `optional: true` | `mayBeMissing: true` |
| `EveryClass` | `optional: true` | `mayMatchNothing: true` |
| `Exempt` | `optional: true` | `mayChangeNothing: true` |
| `ClassesIn`, `EveryClass` | `fix: false` | `mayAutoFix: false` |

## Expectations

| Version 2 | Version 3 |
|---|---|
| `IsFinal`, `IsReadonly`, `IsInvokable` | `BeFinal`, `BeReadonly`, `BeInvokable` |
| `IsKind(Kind::Enum, backing: 'string')` | `BeOfKind(Kind::Enum, backedBy: 'string')` |
| `MayNotBeKind` | `NotBeOfKind` |
| `HasSuffix`, `LacksSuffix` | `HaveSuffix`, `NotHaveSuffix` |
| `HasAttributes`, `LacksAttributes` | `HaveAttributes`, `NotHaveAttributes` |
| `HasMethods` | `HaveMethods` |
| `HasNoConstructor` | `HaveNoConstructor` |
| `NoPublicMethodsBesides` | `HaveNoPublicMethodsBesides` |
| `Returns($type, of: $methods)` | `HaveReturnType($type, on: $methods)` |
| `MustExtend($class)`, `MustExtend(null)` | `Extend($class)`, `ExtendNothing` |
| `MayNotExtend` | `NotExtend` |
| `MustImplement`, `MayNotImplement` | `Implement`, `NotImplement` |
| `UsesTraits` | `UseTraits` |
| `ParametersInjected` | `HaveParameterAttributes` |
| `ParametersOrdered` | `OrderParametersBy` |
| `MayUse`, `MayNotUse` | `UseOnly`, `NotUse` |
| `UsedOnlyBy` | `BeUsedOnlyBy` |

The selector `HasAttribute` is `HavingAttribute`. The other selectors have the same names.

## The definition, presets and moving a folder

| Version 2 | Version 3 |
|---|---|
| `new Ratify(source: ..., planted: ...)` | `new Ratify(namespaces: ..., skipping: ...)` |
| `new ExternalTool($name, supports: ..., paths: ..., skip: ...)` | `new ExternalTool($name, checks: ..., in: ..., skipping: ...)` |
| `new Replace($setting, because: ...)` | `new Replace(with: $setting, because: ...)`. Without `with:` it still works |
| `ForTool` | `WhenUsing` |
| `new FolderMove($Ratify, Layer::class, 'http', 'Acme\Web')` | `new FolderMove(Layer::http, to: 'Acme\Web', in: $Ratify)` |
| `$FolderMove->classes`, `->folders` | `->renamedClasses`, `->movedFolders` |
| `$FolderMove->naming($files)`, `->left($files)` | `->filesToUpdate($files)`, `->linesLeft($files)` |

## Tools

| Version 2 | Version 3 |
|---|---|
| `Adapter`, `supports()`, `reaches()` | `Checker`, `canCheck()`, `looksAt()` |
| `Fixer::fixes()`, `reaches()` | `Fixer::canFix()`, `looksAt()` |
| `$Ratify->checks($Tool)` | `$Ratify->allChecksFor($Tool)` |
| `Asked`, `->bounds` | `Checks`, `->requirements` |
| `Bound`, `->fix` | `Requirement`, `->mayAutoFix` |
| `$Ratify->read($type)` | `$Ratify->all($type)` |
| Finding one of several `ExternalTool` yourself | `$Ratify->tool(ExternalTool::class, named: 'phpstan')` |
| `$Ratify->off($Tool)`, `Off`, `->optional` | `$Ratify->disabledRulesFor($Tool)`, `DisabledRule`, `->mayChangeNothing` |
| `$Ratify->planted` | `$Ratify->skipping` |
| `Ratify::names()` | `Ratify::nameMatches()` |
| `new Paths($paths, skip: ...)`, `->reach($path)` | `new Paths($in, skipping: ...)`, `->contains($path)` |
| `Expectation::kinds()` | `Expectation::appliesTo()` |
| `Returns::is()` | `HaveReturnType::matches()` |
| `UnsaidSubject` | `IncompleteSubject` |

- A tool that checked `MustExtend` must list both `Extend` and `ExtendNothing`. If it does not, Ratify says that no tool checks the missing one.
- `Expectation` has a new method, `describe()`. With the trait `HoldsValue` you get one that is made from the name. Read how it sounds after "must", and write your own when it
  is not a sentence.

## Command line

| Version 2 | Version 3 |
|---|---|
| `--baseline=before.json` | `--compare-to=before.json` |
| `--no-asked` | `--definition-only` |
| The problems `uncovered`, `unreached`, `unusedWithout` | `strayFile`, `unchecked`, `unusedNeedNot` |

## Saved files

- **A `before.json` of version 2 cannot be compared.** Make it again with version 3, from the branch that you compare with.
- **PHPStan baselines and ignored messages stop matching.** The names of rules changed, such as `Acme\Http.isFinal` to `Acme\Http.beFinal`. The messages are sentences now, and
  each names its class: `Acme\Http\Orders must be final, because: ... [Acme\Http.beFinal]`.

## JSON

The version of the JSON is 4. `schema/definition.json` describes it.

| Version 2 | Version 3 |
|---|---|
| `source`, `planted` | `namespaces`, `skipping` |
| `shapes`, `rules`, `covers`, `exemptions` | `classesIn`, `everyClass`, `codeLivesIn`, `exempt` |
| `asked`, `off`, `skipped` | `checks`, `disabledRules`, `notUsing` |
| `expect`, `fix` | `must`, `mayAutoFix` |
| `optional` | `mayBeMissing`, `mayMatchNothing` or `mayChangeNothing` |
| `below`, `classes` of `covers` | `includingSubfolders`, `eachContaining` of `codeLivesIn` |
| `of`, `in` of `exemptions` | `from`, `subjects` of `exempt` |
| `isFinal`, `mayNotUse`, ... | `beFinal`, `notUse`, ... |
