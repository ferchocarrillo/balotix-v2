<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Setting;

class SettingSeeder extends Seeder
{
    public function run(): void
    {
        Setting::firstOrCreate([
            'id' => 1,
        ], [
            'site_name' => 'SaaS Boilerplate Core',
            'colors' => [
                'primary' => '#D99A24',
                'secondary' => '#172A3D',
            ],
            'typography' => [
                'font_family' => 'Inter, sans-serif',
                'heading_font' => 'Inter, sans-serif',
            ],
            'modules_status' => [
                'pqr' => true,
                'legal' => true,
            ],
            'views_config' => [],
        ]);
    }
}
