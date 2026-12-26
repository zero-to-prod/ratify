<?php

use Tests\TestCase;
use Zerotoprod\Ratify\ComposerLocator;
use Zerotoprod\Ratify\Resolution;
use Zerotoprod\Ratify\ScannedSubjects;
use Zerotoprod\Ratify\Shapes;

pest()->extend(TestCase::class)->in(__DIR__);

/**
 * What the rules of the shapes ask of one class.
 *
 * @return array<string, array<string, mixed>> the values of each expectation, by its short name
 */
function askedOfClass(Shapes $Shapes, string $class): array
{
    $subjects = new ScannedSubjects($Shapes->root, [$Shapes->path], new ComposerLocator(dirname(__DIR__).'/vendor'))->all();
    $asked = [];

    foreach (new Resolution($Shapes->rules(), $subjects)->bound() as $Bound) {
        if ($Bound->Subject->class === $class) {
            $values = $Bound->Expectation->jsonSerialize();
            assert(is_array($values) && is_string($values['expectation']));
            $asked[substr((string) strrchr($values['expectation'], '\\'), 1)] = array_diff_key($values, ['expectation' => true]);
        }
    }

    ksort($asked);

    return $asked;
}
