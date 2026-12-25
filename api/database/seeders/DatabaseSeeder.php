<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /** The two people of the demo. Their password is no secret: it stands in the dashboard's code (session.ts). */
    public const string PASSWORD = 'wet-cat';

    public function run(): void
    {
        User::query()->create(['name' => 'Mira', 'email' => 'writer@wetcat.test', 'role' => Role::Writer, 'password' => self::PASSWORD]);
        User::query()->create(['name' => 'Tan', 'email' => 'editor@wetcat.test', 'role' => Role::Editor, 'password' => self::PASSWORD]);

        $this->call([PromptSeeder::class, ShopSeeder::class]);
        if (config('desk.with_gaps')) {
            $this->call(GapSeeder::class);
        }
    }
}
