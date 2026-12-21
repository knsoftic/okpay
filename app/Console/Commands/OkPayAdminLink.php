<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\URL;

/**
 * Prints a signed one-time link to set the admin PIN for the panel (first
 * time, or a forgotten PIN). The admin types the PIN on that page, so it is
 * never shown in the terminal.
 */
class OkPayAdminLink extends Command
{
    protected $signature = 'okpay:admin-link
        {--minutes=60 : How long the link stays valid}
        {--if-none : Only print a link when no admin PIN is set yet}';

    protected $description = 'Print a one-time link to set (or reset) the admin PIN for the OKPAY panel';

    public function handle(): int
    {
        if ($this->option('if-none') && User::query()->exists()) {
            $this->line('The admin PIN is already set. Log in at '.$this->absolute(route('login', absolute: false)));

            return self::SUCCESS;
        }

        $minutes = max(1, (int) $this->option('minutes'));
        $path = URL::temporarySignedRoute('admin.setup', now()->addMinutes($minutes), absolute: false);

        $this->info("Open this link within {$minutes} minutes to set the admin PIN (it works once):");
        $this->line($this->absolute($path));

        return self::SUCCESS;
    }

    private function absolute(string $path): string
    {
        return rtrim((string) config('app.url'), '/').$path;
    }
}
