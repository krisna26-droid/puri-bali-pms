<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            Wave1DemoSeeder::class,
            Wave2DemoSeeder::class,
            Wave3DemoSeeder::class,
            Wave4DemoSeeder::class,
            Wave5DemoSeeder::class,
        ]);
    }
}
