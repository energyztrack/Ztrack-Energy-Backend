<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class GenerateUserCustomIds extends Command
{
    protected $signature = 'generate:user-custom-ids';
    protected $description = 'Generate custom IDs for existing Ztrack users';

    public function handle()
    {
        $this->info('Generating custom IDs for users...');

        $users = User::whereNull('custom_id')->get();

        foreach ($users as $user) {
            $prefix = match ($user->role) {
                'super_admin' => 'SRS',
                'admin' => 'SRA',
                default => 'SRE',
            };

            $lastUser = User::withTrashed()
                ->where('custom_id', 'like', $prefix . '%')
                ->orderBy('id', 'desc')
                ->first();

            $nextNumber = ($lastUser && $lastUser->custom_id)
                ? ((int) substr($lastUser->custom_id, 3)) + 1
                : 1;

            $user->custom_id = $prefix . str_pad((string) $nextNumber, 3, '0', STR_PAD_LEFT);
            $user->save();

            $this->info("Generated custom ID {$user->custom_id} for user: {$user->name} ({$user->effectiveRole()})");
        }

        $this->info('Custom IDs generated successfully for all users!');
    }
}
