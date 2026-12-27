<?php

namespace Tests\Interop\PhpUnit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Interop\Rows;
use Zerotoprod\Ratify\ExternalTool;
use Zerotoprod\Ratify\Ratify;
use Zerotoprod\Ratify\Requirement;
use Zerotoprod\Ratify\Undecided;

/** A test for each row, as a project would have it. It is run by InteropTest, on a project of its own. */
final class AskedRows extends TestCase
{
    /** @return iterable<string, array{Requirement}> */
    public static function rows(): iterable
    {
        foreach (self::ratify()->allChecksFor(self::ratify()->tool(ExternalTool::class))->requirements as $index => $Requirement) {
            yield "$index $Requirement->rule {$Requirement->Subject->path}" => [$Requirement];
        }
    }

    #[DataProvider('rows')]
    public function test_it_is_kept(Requirement $Requirement): void
    {
        self::assertSame([], Rows::brokenIn(self::ratify(), $Requirement), $Requirement->message);
    }

    public function test_all_is_decided(): void
    {
        $undecided = array_map(fn (Undecided $Undecided): string => $Undecided->Subject->path, self::ratify()->allChecksFor(self::ratify()->tool(ExternalTool::class))->undecided);

        self::assertSame([], $undecided);
    }

    private static function ratify(): Ratify
    {
        static $Ratify = null;

        return $Ratify ??= Ratify::load((string) getenv('RATIFY_DEFINITION'));
    }
}
