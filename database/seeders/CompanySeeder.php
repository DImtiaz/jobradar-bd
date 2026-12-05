<?php

namespace Database\Seeders;

use App\Models\Company;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class CompanySeeder extends Seeder
{
    /** Fictional companies used by the demo data. */
    public const COMPANIES = [
        'Padma Softworks' => 'Uttara, Dhaka',
        'Shapla Digital Ltd' => 'Gulshan, Dhaka',
        'Meghna Cloud Systems' => 'Banani, Dhaka',
        'Karnaphuli Tech' => 'Agrabad, Chattogram',
        'Sundarban Labs' => 'Khulna',
        'Jamuna Data Works' => 'Mirpur, Dhaka',
        'Teesta Commerce' => 'Dhanmondi, Dhaka',
        'Rupsha AI' => 'Mohakhali, Dhaka',
        'Surma Apps' => 'Sylhet',
        'Bengal Pixel Studio' => 'Bashundhara, Dhaka',
        'Lalbagh FinTech' => 'Motijheel, Dhaka',
        'Sitalakshya Health IT' => 'Narayanganj',
    ];

    public function run(): void
    {
        foreach (self::COMPANIES as $name => $location) {
            Company::updateOrCreate(['slug' => Str::slug($name)], [
                'name' => $name,
                'location' => $location,
                'website' => 'https://'.Str::slug($name).'.example.com',
            ]);
        }
    }
}
