<?php

namespace Database\Seeders;

use App\Models\Vehicle;
use Illuminate\Database\Seeder;

class VehicleSeeder extends Seeder
{
    /**
     * The real vehicle lists, by type: registration number => make / model.
     *
     * @var array<string, array<string, string>>
     */
    private const VEHICLES = [
        'company' => [
            'DD 58759' => 'NISSAN NAVARA',
            'DD 87626' => 'LEXUS GS300',
            'EE 20174' => 'TOYOTA RAV4',
            'GG 51273' => 'TOYOTA HILUX',
            'L 62742' => 'NISSAN NAVARA',
            'S 94611' => 'HONDA CRV',
        ],
        'non_company' => [
            '0 91735' => 'VOLKSWAGEN TOUAREG',
            'AA 87910' => 'RAV 4',
            'AD 15-53984' => 'COROLLA',
            'AD 7-17786' => 'FJ CRUIZER',
            'B 73915' => 'NISSAN JUKE',
            'C 66482' => 'TOYOTA COROLLA',
            'CC 27529' => 'MERCEDES BENZ E400',
            'DD 14291' => 'TOYOTA LC300',
            'E 2680' => 'MERCEDES BENZ E400',
            'E 74750' => 'TOYOTA COROLLA',
            'FF 70464' => 'LEXUS IS250',
            'I 23850' => 'TOYOTA COROLLA',
        ],
    ];

    /**
     * Adds the missing vehicles; ones already registered are left as they are, so it is safe to run again.
     */
    public function run(): void
    {
        foreach (self::VEHICLES as $ownership => $vehicles) {
            foreach ($vehicles as $registrationNumber => $makeModel) {
                Vehicle::firstOrCreate(
                    ['registration_number' => $registrationNumber],
                    [
                        'name' => $registrationNumber,
                        'ownership' => $ownership,
                        'make_model' => $makeModel,
                        'is_active' => true,
                    ],
                );
            }
        }
    }
}
