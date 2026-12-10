<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class BrandSeeder extends Seeder
{
    public function run(): void
    {
        $brands = [
            'Thiên Long',
            'Deli',
            'Pentel',
            'Pilot',
            'Double A',
            'PaperOne',
            'ERAS',
            'Casio',
        ];

        $now = now();

        foreach ($brands as $brand) {
            $slug = Str::slug($brand);
            $logo = 'images/brands/'.$slug.'.png';

            if (DB::table('brands')->where('slug', $slug)->exists()) {
                DB::table('brands')
                    ->where('slug', $slug)
                    ->update([
                        'logo' => $logo,
                        'updated_at' => $now,
                    ]);

                continue;
            }

            DB::table('brands')->insert([
                'name' => $brand,
                'slug' => $slug,
                'logo' => $logo,
                'status' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }
}
