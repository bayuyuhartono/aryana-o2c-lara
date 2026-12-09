<?php

namespace App\Domains\Shared\Console;

use App\Domains\Shared\Support\PreflightRunner;
use Illuminate\Console\Command;

class PreflightCommand extends Command
{
    protected $signature = 'app:preflight';

    protected $description = 'Check that the environment is ready to run the application (deploy preflight)';

    public function handle(PreflightRunner $runner): int
    {
        $failed = 0;

        foreach ($runner->run() as $check) {
            $failed += $check->passed ? 0 : 1;
            $detail = $check->detail === '' ? '' : " ({$check->detail})";

            $this->line(($check->passed ? 'OK    ' : 'GAGAL ').$check->name.$detail);
        }

        if ($failed > 0) {
            $this->newLine();
            $this->error("{$failed} check(s) failed. Fix them before going live.");

            return self::FAILURE;
        }

        $this->newLine();
        $this->info('All checks passed.');

        return self::SUCCESS;
    }
}
