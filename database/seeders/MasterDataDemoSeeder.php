<?php

namespace Database\Seeders;

use App\Domains\Customer\Actions\CreateCustomer;
use App\Domains\Customer\Models\Customer;
use App\Domains\Material\Actions\CreateMaterial;
use App\Domains\Material\Enums\MaterialUnit;
use App\Domains\Material\Models\Material;
use App\Domains\Product\Actions\CreateProduct;
use App\Domains\Product\Models\Product;
use Illuminate\Database\Seeder;

/**
 * Development demo data: 3 customers, 10 materials, 2 products with BOM.
 * Not called from DatabaseSeeder. Run: php artisan db:seed --class=MasterDataDemoSeeder
 * Safe to re-run: records whose code already exists are skipped.
 */
class MasterDataDemoSeeder extends Seeder
{
    public function run(CreateCustomer $createCustomer, CreateMaterial $createMaterial, CreateProduct $createProduct): void
    {
        $customers = [
            ['code' => 'CUST-001', 'company_name' => 'PT Sinar Logistik Nusantara', 'npwp' => '012345678901000', 'pic_name' => 'Budi Santoso', 'pic_phone' => '081234567801', 'pic_email' => 'budi@sinarlogistik.test', 'address' => 'Jl. Raya Bekasi Km 21, Cakung, Jakarta Timur'],
            ['code' => 'CUST-002', 'company_name' => 'PT Maju Retail Indonesia', 'npwp' => '3174012345670001', 'pic_name' => 'Sari Wulandari', 'pic_phone' => '081234567802', 'pic_email' => 'sari@majuretail.test', 'address' => 'Jl. Gatot Subroto No. 12, Bandung'],
            ['code' => 'CUST-003', 'company_name' => 'CV Gudang Sejahtera', 'npwp' => null, 'pic_name' => 'Agus Prasetyo', 'pic_phone' => '081234567803', 'pic_email' => null, 'address' => 'Kawasan Industri Jababeka Blok C5, Cikarang'],
        ];

        foreach ($customers as $customer) {
            if (Customer::query()->where('code', $customer['code'])->exists()) {
                continue;
            }

            $address = $customer['address'];
            unset($customer['address']);

            $createCustomer->handle([...$customer, 'shipping_address' => $address, 'billing_address' => $address]);
        }

        $materials = [
            ['MAT-001', 'Pipa besi 1 inch', MaterialUnit::Bar, 85000],
            ['MAT-002', 'Plat besi 2 mm', MaterialUnit::Sheet, 450000],
            ['MAT-003', 'Roda karet 5 inch', MaterialUnit::Pcs, 65000],
            ['MAT-004', 'Roda karet 5 inch dengan rem', MaterialUnit::Pcs, 80000],
            ['MAT-005', 'Baut M10', MaterialUnit::Pcs, 1500],
            ['MAT-006', 'Mur M10', MaterialUnit::Pcs, 800],
            ['MAT-007', 'Cat besi abu-abu', MaterialUnit::Liter, 95000],
            ['MAT-008', 'Kawat las', MaterialUnit::Kg, 42000],
            ['MAT-009', 'Hollow besi 40x40', MaterialUnit::Bar, 120000],
            ['MAT-010', 'Handle grip karet', MaterialUnit::Set, 35000],
        ];

        foreach ($materials as [$code, $name, $unit, $price]) {
            if (Material::query()->where('code', $code)->exists()) {
                continue;
            }

            $createMaterial->handle(['code' => $code, 'name' => $name, 'unit' => $unit, 'stock' => '100', 'latest_price' => $price]);
        }

        $materialIds = Material::query()->pluck('id', 'code');

        $products = [
            [
                ['code' => 'TRL-STD-01', 'name' => 'Trolley Platform Standar', 'specification' => '120 x 60 cm, kapasitas 300 kg', 'standard_price' => 2750000],
                ['MAT-001' => '4', 'MAT-002' => '1', 'MAT-003' => '2', 'MAT-004' => '2', 'MAT-005' => '16', 'MAT-006' => '16', 'MAT-007' => '0.5', 'MAT-008' => '0.75'],
            ],
            [
                ['code' => 'TRL-HD-01', 'name' => 'Trolley Heavy Duty', 'specification' => '150 x 80 cm, kapasitas 800 kg', 'standard_price' => 5250000],
                ['MAT-009' => '6', 'MAT-002' => '2', 'MAT-004' => '4', 'MAT-005' => '24', 'MAT-006' => '24', 'MAT-007' => '1', 'MAT-008' => '1.5', 'MAT-010' => '1'],
            ],
        ];

        foreach ($products as [$product, $bom]) {
            if (Product::query()->where('code', $product['code'])->exists()) {
                continue;
            }

            $bomItems = collect($bom)
                ->map(fn (string $quantity, string $materialCode): array => ['material_id' => $materialIds[$materialCode], 'quantity' => $quantity])
                ->values()
                ->all();

            $createProduct->handle($product, $bomItems);
        }
    }
}
