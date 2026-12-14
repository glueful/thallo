<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Tenancy;

use Symfony\Component\Console\Tester\CommandTester;
use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Core\Setup\Console\DoctorCommand;
use Thallo\Tenancy\Console\TenancyDisableCommand;
use Thallo\Tenancy\Console\TenancyEnableCommand;
use Thallo\Tenancy\Console\TenancyStatusCommand;
use Thallo\Tenancy\Enablement\EnablementStep;
use Thallo\Tenancy\Enablement\EnablementStore;
use Thallo\Tenancy\System\SystemFlags;

/**
 * Enabling workspaces from a terminal had no way out of `failed`: retry and cancel existed in the
 * service and the admin only, and a failed run printed the state and stopped. `--owner` took a
 * uuid no shipped command printed.
 */
final class TenancyEnableCommandTest extends AppTestCase
{
    private function tester(): CommandTester
    {
        return new CommandTester(new TenancyEnableCommand($this->container(), self::$app));
    }

    private function store(): EnablementStore
    {
        return $this->container()->get(EnablementStore::class);
    }

    public function testAFailedRunSaysWhyAndHowToGoOn(): void
    {
        $this->store()->recordFailure(EnablementStep::MIGRATING_EXTENSION, 'the migration timed out');

        $tester = $this->tester();
        $exit = $tester->execute([]);

        self::assertSame(1, $exit);
        self::assertStringContainsString('the migration timed out', $tester->getDisplay());
        self::assertStringContainsString('--retry', $tester->getDisplay());
        self::assertStringContainsString('--cancel', $tester->getDisplay());
        self::assertSame(EnablementStep::FAILED, $this->store()->step(), 'nothing was attempted');
    }

    public function testRetryResumesFromTheFailedStep(): void
    {
        $this->store()->recordFailure(EnablementStep::MIGRATING_EXTENSION, 'the migration timed out');

        $exit = $this->tester()->execute(['--retry' => true]);

        self::assertSame(0, $exit);
        self::assertNotSame(EnablementStep::FAILED, $this->store()->step());
    }

    public function testCancelLeavesAFailedPreRetrofitRunOff(): void
    {
        $this->store()->recordFailure(EnablementStep::MIGRATING_EXTENSION, 'the migration timed out');

        $exit = $this->tester()->execute(['--cancel' => true]);

        self::assertSame(0, $exit);
        self::assertSame(EnablementStep::OFF, $this->store()->step());
    }

    public function testAnOwnerGivenByAnUnknownEmailIsRefusedBeforeTheRetrofit(): void
    {
        $this->store()->setPendingTenant('first', 'First');
        $this->store()->setStep(EnablementStep::AWAITING_CONFIRM);

        $tester = $this->tester();
        $exit = $tester->execute(['--slug' => 'first', '--name' => 'First', '--owner' => 'nobody@example.com']);

        self::assertSame(1, $exit);
        self::assertStringContainsString('nobody@example.com', $tester->getDisplay());
        self::assertSame(EnablementStep::AWAITING_CONFIRM, $this->store()->step());
    }

    /** As on a site whose extension cache is old: the tenancy extension is not loaded here. */
    public function testAnEnableThatCannotFinishSaysWhatIsMissing(): void
    {
        $this->store()->setStep(EnablementStep::RELOADING);

        $tester = $this->tester();
        $exit = $tester->execute([]);

        self::assertSame(1, $exit);
        self::assertStringContainsString('(glueful/tenancy) is not loaded yet', $tester->getDisplay());
        self::assertStringContainsString('extensions:cache', $tester->getDisplay());
        self::assertSame(EnablementStep::RELOADING, $this->store()->step());

        $status = new CommandTester(new TenancyStatusCommand($this->container(), self::$app));
        $status->execute([]);
        self::assertStringContainsString('waiting for', $status->getDisplay());
        self::assertStringContainsString('(glueful/tenancy) is not loaded yet', $status->getDisplay());
    }

    public function testPastTheConfirmCancelAndDisableSayTheWayOut(): void
    {
        $this->store()->setStep(EnablementStep::RELOADING);

        $cancel = $this->tester();
        self::assertSame(1, $cancel->execute(['--cancel' => true]));
        $disable = new CommandTester(new TenancyDisableCommand($this->container(), self::$app));
        self::assertSame(1, $disable->execute([]));

        foreach ([$cancel, $disable] as $tester) {
            $said = (string) preg_replace('/\s+/', ' ', $tester->getDisplay());
            self::assertStringContainsString('Nothing is lost.', $said);
            self::assertStringContainsString('Run php glueful thallo:tenancy:enable to finish', $said);
        }
        self::assertSame(EnablementStep::RELOADING, $this->store()->step());
    }

    /** --retry put a failed retrofit back at its step, and no run of the command could go on from it. */
    public function testAResumedRetrofitAsksForTheConfirmationAgain(): void
    {
        $this->store()->recordFailure(EnablementStep::RETROFITTING, 'payment work is still running');

        $tester = $this->tester();
        $tester->execute(['--retry' => true]);

        self::assertStringContainsString('--owner', $tester->getDisplay());

        $tester = $this->tester();
        $exit = $tester->execute(['--slug' => 'first', '--name' => 'First', '--owner' => 'nobody@example.com']);
        self::assertSame(1, $exit);
        self::assertStringContainsString('nobody@example.com', $tester->getDisplay());
    }

    public function testTheDoctorSaysThatContentCannotBeChanged(): void
    {
        $flags = $this->container()->get(SystemFlags::class);
        $doctor = fn (): string => $this->doctorRow();
        self::assertSame('', $doctor());

        $flags->put('tenancy.retrofit_active', '1');
        $this->store()->setStep(EnablementStep::RELOADING);
        try {
            $row = $doctor();
            self::assertStringContainsString('FAIL', $row);
            self::assertStringContainsString('(glueful/tenancy) is not loaded yet', $row);

            $this->store()->setStep(EnablementStep::ENABLING_ENFORCEMENT);
            self::assertStringContainsString('WARN', $doctor());
        } finally {
            $flags->forget('tenancy.retrofit_active');
        }
    }

    private function doctorRow(): string
    {
        $tester = new CommandTester(new DoctorCommand($this->container(), self::$app));
        $tester->execute([]);
        preg_match('/^.*  workspaces .*$/m', $tester->getDisplay(), $row);

        return $row[0] ?? '';
    }
}
