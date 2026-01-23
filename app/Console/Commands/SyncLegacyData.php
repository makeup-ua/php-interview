<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use App\Models\User;

class SyncLegacyData extends Command
{
    protected $signature = 'legacy:sync';
    protected $description = 'Sync data from old database';

    public function handle()
    {
        $this->info("Starting sync...");

        $oldUsers = DB::connection('legacy_db')->select("SELECT * FROM old_users");

        foreach ($oldUsers as $old) {
            try {
                $exists = User::where('email', $old->email)->exists();
                
                if (!$exists) {
                    DB::table('users')->insert([
                        'name' => $old->fname . ' ' . $old->lname,
                        'email' => $old->email,
                        'password' => bcrypt('123456'),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            } catch (\Exception $e) {
                // ...
            }
        }

        $this->info("Done.");
    }
}