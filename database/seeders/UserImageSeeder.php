<?php

namespace Database\Seeders;

use App\Models\User;
use App\Models\UserImage;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Schema;

class UserImageSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        Schema::disableForeignKeyConstraints();
        UserImage::truncate();
        Schema::enableForeignKeyConstraints();

        $userIds = User::pluck('id')->all();

        $images = [];
        for ($i = 0; $i < 100000; $i++) {
            $images[] = [
                'user_id' => $userIds[array_rand($userIds)],
                'image' => fake()->imageUrl(),
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        // Insert in chunks to avoid memory issues
        foreach (array_chunk($images, 5000) as $chunk) {
            UserImage::insert($chunk);
        }
    }
}
