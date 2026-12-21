<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\AccountDeletionService;
use Illuminate\Console\Command;

class PurgeSoftDeletedAccounts extends Command
{
    protected $signature = 'accounts:purge-soft-deleted {--force : Run without asking for confirmation}';

    protected $description = 'Permanently delete accounts that were soft-deleted by the previous account deletion flow';

    public function handle(AccountDeletionService $deletionService): int
    {
        $count = User::onlyTrashed()->count();

        if ($count === 0) {
            $this->info('No soft-deleted accounts to purge.');

            return self::SUCCESS;
        }

        if (! $this->option('force') && ! $this->confirm("Permanently delete {$count} soft-deleted accounts?")) {
            return self::FAILURE;
        }

        User::onlyTrashed()->lazyById()->each(function (User $user) use ($deletionService) {
            $deletionService->delete($user, 'legacy_soft_delete', $user->deletion_reason);
        });

        $this->info("Permanently deleted {$count} accounts.");

        return self::SUCCESS;
    }
}
