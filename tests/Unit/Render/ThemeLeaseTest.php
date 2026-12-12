<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Unit\Render;

use PHPUnit\Framework\TestCase;
use Thallo\Core\Tests\Support\ChildProcesses;
use Thallo\Core\Tests\Support\ThemeStoreFolder;
use Thallo\Render\Themes\Store\ThemeLease;

/** A process reading a version says so, and stops saying so however it ends. */
final class ThemeLeaseTest extends TestCase
{
    use ChildProcesses;
    use ThemeStoreFolder;

    private const A = 'aaaaaaaaaaaaaaaa';

    public function testALeaseIsSeenByAnotherProcessAndEndsWithIt(): void
    {
        $dir = $this->version('aurora', self::A);
        self::assertFalse(ThemeLease::heldByAnyone($dir));
        $proc = proc_open(
            [PHP_BINARY, dirname(__DIR__, 2) . '/fixtures/theme_store_child.php', 'hold', $dir],
            [['pipe', 'r'], ['pipe', 'w'], ['file', '/dev/null', 'w']],
            $pipes,
        );
        self::assertIsResource($proc);
        try {
            self::assertSame("held\n", fgets($pipes[1]));
            self::assertTrue(ThemeLease::heldByAnyone($dir));
        } finally {
            proc_terminate($proc, 9);
            proc_close($proc);
        }
        self::assertFalse(ThemeLease::heldByAnyone($dir), 'killed, with no chance to let go');
    }

    public function testReadersShareItAndEachLetsGoOfItsOwn(): void
    {
        $dir = $this->version('aurora', self::A);
        $one = ThemeLease::hold($dir);
        $two = ThemeLease::hold($dir);
        self::assertNotNull($one);
        self::assertNotNull($two);
        self::assertTrue(ThemeLease::heldByAnyone($dir), 'this process counts too');
        $one->release();
        $one->release();
        self::assertTrue(ThemeLease::heldByAnyone($dir));
        $two->release();
        self::assertFalse(ThemeLease::heldByAnyone($dir));
    }

    /** Asking whether anyone holds it takes it alone for a moment. A reader waits that moment out. */
    public function testAReaderArrivingDuringAProbeStillGetsItsLease(): void
    {
        $dir = $this->version('aurora', self::A);
        $child = $this->startChild('theme_store_child.php', ['alone', $dir, '300']);
        $child->waitFor('alone');
        $lease = ThemeLease::hold($dir);
        $child->finish();
        self::assertNotNull($lease);
        self::assertTrue(ThemeLease::heldByAnyone($dir));
        $lease->release();
    }

    public function testAProcessStartedInTheBackgroundDoesNotKeepIt(): void
    {
        $dir = $this->version('aurora', self::A);
        $lease = ThemeLease::hold($dir);
        $proc = proc_open(['/bin/sleep', '30'], [], $pipes);
        self::assertIsResource($proc);
        try {
            $lease?->release();
            self::assertFalse(ThemeLease::heldByAnyone($dir));
        } finally {
            proc_terminate($proc, 9);
            proc_close($proc);
        }
    }

    public function testItNeedsOnlyTheRightToRead(): void
    {
        $dir = $this->version('aurora', self::A);
        $this->forbid($dir . '.lease', 0444, is_writable(...));
        $lease = ThemeLease::hold($dir);
        self::assertNotNull($lease);
        self::assertTrue(ThemeLease::heldByAnyone($dir));
        $lease->release();
    }

    public function testWithNoLeaseFileThereIsNoLeaseAndNoneIsMade(): void
    {
        $dir = $this->version('aurora', self::A);
        unlink($dir . '.lease');
        self::assertNull(ThemeLease::hold($dir));
        self::assertFalse(ThemeLease::heldByAnyone($dir));
        self::assertFileDoesNotExist($dir . '.lease');
    }

    public function testALeaseFileThatCannotBeOpenedCountsAsHeld(): void
    {
        $dir = $this->version('aurora', self::A);
        $this->forbid($dir . '.lease', 0, is_readable(...));
        self::assertTrue(ThemeLease::heldByAnyone($dir), 'nobody can tell, so nothing is removed');
    }
}
