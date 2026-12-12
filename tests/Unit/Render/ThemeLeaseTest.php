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

    public function testOneHolderAloneKeepsEveryoneElseOut(): void
    {
        $dir = $this->version('aurora', self::A);
        $reader = ThemeLease::hold($dir);
        self::assertNull(ThemeLease::takeAlone($dir), 'it is being read, and it does not wait');
        $reader?->release();
        $alone = ThemeLease::takeAlone($dir);
        self::assertNotNull($alone);
        self::assertNull(ThemeLease::takeAlone($dir));
        self::assertTrue(ThemeLease::heldByAnyone($dir));
        $alone->release();
        self::assertFalse(ThemeLease::heldByAnyone($dir));
    }

    public function testTakingItAloneMakesAMissingLeaseFile(): void
    {
        $dir = $this->version('aurora', self::A);
        unlink($dir . '.lease');
        $umask = umask(0077);
        try {
            $alone = ThemeLease::takeAlone($dir);
        } finally {
            umask($umask);
        }
        self::assertNotNull($alone);
        self::assertSame(0644, fileperms($dir . '.lease') & 0777, 'a reader under another user can open it');
        self::assertTrue(ThemeLease::heldByAnyone($dir));
        $alone->release();

        $this->forbid($dir . '.lease', 0, is_readable(...));
        self::assertNull(ThemeLease::takeAlone($dir), 'one that cannot be opened is not taken');
        self::assertNull(ThemeLease::takeAlone($this->themes . '/.installed/nobody/' . self::A));
    }

    /** It had the file open, and waited for it; cleanup removed the version and the file meanwhile. */
    public function testAReaderWaitingForAFileThatIsRemovedHoldsNothing(): void
    {
        $dir = $this->version('aurora', self::A);
        $child = $this->startChild('theme_store_child.php', ['remove', $dir, '300']);
        $child->waitFor('alone');
        $lease = ThemeLease::hold($dir);
        $child->finish();
        self::assertNull($lease);
    }

    public function testASignalWhileWaitingDoesNotCostTheLease(): void
    {
        if (!function_exists('pcntl_signal') || !function_exists('posix_kill')) {
            self::markTestSkipped('This PHP has no signals.');
        }
        $dir = $this->version('aurora', self::A);
        $signals = 0;
        $async = pcntl_async_signals(true);
        $before = pcntl_signal_get_handler(SIGALRM);
        pcntl_signal(SIGALRM, static function () use (&$signals): void {
            $signals++;
        });
        $child = $this->startChild('theme_store_child.php', ['alone', $dir, '400', (string) getmypid()]);
        try {
            $child->waitFor('alone');
            $lease = ThemeLease::hold($dir);
        } finally {
            $child->finish();
            pcntl_signal(SIGALRM, $before);
            pcntl_async_signals($async);
        }
        self::assertGreaterThan(1, $signals);
        self::assertNotNull($lease);
        $lease->release();
    }
}
