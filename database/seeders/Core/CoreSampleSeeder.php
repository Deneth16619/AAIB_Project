<?php

namespace Database\Seeders\Core;

use App\Enums\OfficeType;
use App\Models\Office;
use Illuminate\Database\Seeder;

/**
 * Sample data for development. Safe to run again:
 * php artisan db:seed --class="Database\Seeders\Core\CoreSampleSeeder"
 */
class CoreSampleSeeder extends Seeder
{
    /** Code => name, type, parent code. */
    private const OFFICES = [
        'CEN' => ['Central Regional Office', OfficeType::Regional, 'HO'],
        'STH' => ['Southern Regional Office', OfficeType::Regional, 'HO'],
        'KDY' => ['Kandy Branch', OfficeType::Branch, 'CEN'],
        'MTL' => ['Matale Branch', OfficeType::Branch, 'CEN'],
        'GLE' => ['Galle Branch', OfficeType::Branch, 'STH'],
    ];

    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->error('Sample data is not for production.');

            return;
        }

        foreach (self::OFFICES as $code => [$name, $type, $parent]) {
            Office::firstOrCreate(['code' => $code], [
                'name' => $name, 'type' => $type, 'parent_id' => Office::where('code', $parent)->sole()->id,
            ]);
        }
    }
}
