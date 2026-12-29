<?php

namespace Zerotoprod\Ratify;

use BackedEnum;
use InvalidArgumentException;
use JsonSerializable;
use Zerotoprod\Ratify\Selectors\AllOf;
use Zerotoprod\Ratify\Selectors\Named;
use Zerotoprod\Ratify\Selectors\Pattern;

/**
 * What every class that is selected is held to, wherever it is, and why. It only adds: no folder takes its place, and an Exempt has to name it.
 * Under Not, a selector may also mean a file that declares no class.
 */
final readonly class EveryClass implements Contribution, JsonSerializable
{
    public Selector $Select;

    /** @var list<Expectation> */
    public array $must;

    /**
     * What was given for an expectation and is none, which the definition refuses.
     *
     * @internal
     *
     * @var list<string>
     */
    public array $refused;

    /** The folders, with `<Name>`s, that each have a class of the selector, or null. */
    public ?string $eachFolder;

    /** @var list<string> the folders of `eachFolder` that need no such class */
    public array $exceptFolders;

    /** @internal the selector, as it names a class of each folder */
    private ?Named $Named;

    /**
     * @param  Selector|list<Selector>  $selectors  of a list, all that all of them mean
     * @param  Expectation|list<Expectation>  $must
     * @param  string  $name  stable, as an exemption may name it
     * @param  bool  $mayAutoFix  whether a tool may fix it. It has to be met either way
     * @param  bool  $mayMatchNothing  whether there may be nothing that is selected
     * @param  BackedEnum|string|null  $eachFolder  a folder with `<Name>`s, such as `Acme\Integrations\<System>`. Each folder that it selects has the class that the selector names, with the `<Name>`s of that folder. The selector is a Named
     * @param  BackedEnum|string|list<BackedEnum|string>  $exceptFolders  folders of `eachFolder` that have no such class
     *
     * @throws InvalidArgumentException when eachFolder is not given with a Named, or the Named has a `<Name>` that eachFolder does not
     */
    public function __construct(
        Selector|array $selectors,
        Expectation|array|string $must,
        public string $because,
        public string $name,
        public bool $mayAutoFix = true,
        public bool $mayMatchNothing = false,
        BackedEnum|string|null $eachFolder = null,
        BackedEnum|string|array $exceptFolders = [],
    ) {
        $this->Select = $selectors instanceof Selector ? $selectors : new AllOf(...$selectors);
        [$this->must, $this->refused] = Values::sorted(is_array($must) ? $must : [$must], Expectation::class);
        $this->eachFolder = $eachFolder === null ? null : Name::of($eachFolder);
        $this->exceptFolders = Name::all($exceptFolders);
        $this->Named = $selectors instanceof Named ? $selectors : null;

        if ($this->eachFolder !== null) {
            $this->Named !== null || throw new InvalidArgumentException("$name has an eachFolder, so it takes one Named, which names the class of each folder.");
            array_diff($this->Named->mentions(), Pattern::mentions($this->eachFolder)) === [] || throw new InvalidArgumentException("$name names a <Name> that its eachFolder, $this->eachFolder, does not have.");
        }
    }

    public function key(): string
    {
        return $this->name;
    }

    /**
     * The classes that the folder of eachFolder, with these `<Name>`s, has to have.
     *
     * @param  array<string, string>  $captures
     * @return list<string>
     */
    public function classesFor(array $captures): array
    {
        return $this->Named?->bind($captures)->jsonSerialize()[Named::name()] ?? [];
    }

    /** @return array{select: mixed, must: list<mixed>, because: string, mayAutoFix: bool, mayMatchNothing: bool, eachFolder?: string, exceptFolders?: list<string>} */
    public function jsonSerialize(): array
    {
        return [
            'select' => $this->Select->jsonSerialize(),
            'must' => array_map(fn (Expectation $Expectation): mixed => $Expectation->jsonSerialize(), $this->must),
            'because' => $this->because,
            'mayAutoFix' => $this->mayAutoFix,
            'mayMatchNothing' => $this->mayMatchNothing,
            // Only when it is used, so that a definition without it reads as it did.
            ...($this->eachFolder === null ? [] : ['eachFolder' => $this->eachFolder, 'exceptFolders' => $this->exceptFolders]),
        ];
    }
}
