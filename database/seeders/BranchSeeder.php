<?php

namespace Database\Seeders;

use App\Models\Branch;
use Illuminate\Database\Seeder;

class BranchSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $branches = [
            [
                'id' => 1,
                'name' => 'Head Office',
                'short_name' => 'Head Office',
                'code' => 'RMC',
                'number_prefix' => 'RMC',
                'country' => 'UAE',
                'quote_format' => 'format_1',
                'trn_number' => '100 234 567 800 001',
                'address' => 'Business Bay, Tower A, Suite 1402, Dubai, UAE',
                'phone' => '+971 4 234 5678',
                'email' => 'dubai@richmount.ae',
                'is_active' => true,
            ],
            [
                'id' => 2,
                'name' => 'Branch 1 (R & A)',
                'short_name' => 'Branch 1 (R & A)',
                'code' => 'RMW',
                'number_prefix' => 'RMW',
                'country' => 'UAE',
                'quote_format' => 'format_2',
                'trn_number' => '100 234 567 800 002',
                'address' => 'Al Reem Island, Sky Tower, Floor 18, Abu Dhabi, UAE',
                'phone' => '+971 2 345 6789',
                'email' => 'abudhabi@richmount.ae',
                'is_active' => true,
            ],
            [
                'id' => 3,
                'name' => 'Branch 2 (N & R)',
                'short_name' => 'Branch 2 (N & R)',
                'code' => 'RMA',
                'number_prefix' => 'RMA',
                'country' => 'UAE',
                'quote_format' => 'format_3',
                'trn_number' => '100 234 567 800 003',
                'address' => 'Industrial Area 12, Rich Mount Complex, Sharjah, UAE',
                'phone' => '+971 6 456 7890',
                'email' => 'sharjah@richmount.ae',
                'is_active' => true,
            ],
        ];

        foreach ($branches as $branch) {
            Branch::updateOrCreate(['id' => $branch['id']], $branch);
        }
    }
}
