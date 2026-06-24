<?php

namespace Database\Seeders;

use App\Enums\ProductCode;
use App\Models\Product;
use Illuminate\Database\Seeder;

class ProductScenarioSeeder extends Seeder
{
    public function run(): void
    {
        Product::updateOrCreate(
            ['code' => ProductCode::CF->value],
            [
                'name' => 'Corporate Finance',
                'subdomain' => 'cf',
                'description' => 'Corporate Finance simulation products',
                'active' => true,
            ],
        );

        Product::updateOrCreate(
            ['code' => ProductCode::SCM->value],
            [
                'name' => 'Supply Chain Management',
                'subdomain' => 'scm',
                'description' => 'Supply Chain Management simulation products',
                'active' => true,
            ],
        );
    }
}
