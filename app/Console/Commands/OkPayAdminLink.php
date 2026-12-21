<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\URL;

/**
 * Prints a signed one-time link to create an admin login for the panel (or
 * reset an admin's password: use the same email). The admin sets their own
 * email and password on that page.
 */
class OkPayAdminLink extends Command
{
    protected $signature = 'okpay:admin-link
        {--minutes=60 : How long the link stays valid}
        {--if-none : Only print a link when no admin exists yet}';

    protected $description = 'Print a one-time link to create (or reset) an admin login for the OKPAY panel';

    public function handle(): int
    {
        if ($this->option('if-none') && User::query()->exists()) {
            $this->line('An admin login already exists. Log in at '.$this->absolute(route('login', absolute: false)));

            return self::SUCCESS;
        }

        $minutes = max(1, (int) $this->option('minutes'));
        $path = URL::temporarySignedRoute('admin.setup', now()->addMinutes($minutes), absolute: false);

        $this->info("Open this link within {$minutes} minutes to set the admin email and password (it works once):");
        $this->line($this->absolute($path));

        return self::SUCCESS;
    }

    private function absolute(string $path): string
    {
        return rtrim((string) config('app.url'), '/').$path;
    }
}
