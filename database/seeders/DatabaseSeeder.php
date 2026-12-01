<?php

namespace Database\Seeders;

use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $accounts = [
            ['name' => 'Admin User', 'email' => 'admin@pos.test', 'role' => 'admin'],
            ['name' => 'Cashier User', 'email' => 'cashier@pos.test', 'role' => 'pos'],
            ['name' => 'Inventory User', 'email' => 'inventory@pos.test', 'role' => 'inventory'],
            ['name' => 'Sales User', 'email' => 'sales@pos.test', 'role' => 'sales'],
        ];

        foreach ($accounts as $account) {
            User::updateOrCreate(
                ['email' => $account['email']],
                [...$account, 'password' => 'password']
            );
        }

        $products = [
            ['name' => 'Portland Cement 40kg', 'category' => 'Cement & Masonry', 'unit_type' => 'bag', 'price' => 245.00, 'stock' => 240, 'reorder_level' => 40],
            ['name' => 'Hollow Block 4"', 'category' => 'Cement & Masonry', 'unit_type' => 'pcs', 'price' => 18.00, 'stock' => 600, 'reorder_level' => 100],
            ['name' => 'Washed Sand', 'category' => 'Cement & Masonry', 'unit_type' => 'cu.m', 'price' => 950.00, 'stock' => 35, 'reorder_level' => 10],
            ['name' => 'Gravel 3/4"', 'category' => 'Cement & Masonry', 'unit_type' => 'cu.m', 'price' => 1100.00, 'stock' => 30, 'reorder_level' => 8],
            ['name' => 'Deformed Steel Bar 10mm', 'category' => 'Steel & Metal', 'unit_type' => 'length', 'price' => 185.00, 'stock' => 180, 'reorder_level' => 30],
            ['name' => 'Deformed Steel Bar 12mm', 'category' => 'Steel & Metal', 'unit_type' => 'length', 'price' => 265.00, 'stock' => 150, 'reorder_level' => 25],
            ['name' => 'GI Sheet #26', 'category' => 'Steel & Metal', 'unit_type' => 'sheet', 'price' => 520.00, 'stock' => 55, 'reorder_level' => 15],
            ['name' => 'Angle Bar 1/4 x 2"', 'category' => 'Steel & Metal', 'unit_type' => 'length', 'price' => 780.00, 'stock' => 70, 'reorder_level' => 12],
            ['name' => 'Marine Plywood 1/4"', 'category' => 'Lumber & Boards', 'unit_type' => 'sheet', 'price' => 560.00, 'stock' => 95, 'reorder_level' => 20],
            ['name' => 'Marine Plywood 3/4"', 'category' => 'Lumber & Boards', 'unit_type' => 'sheet', 'price' => 1650.00, 'stock' => 60, 'reorder_level' => 12],
            ['name' => 'Good Lumber 2x2x10', 'category' => 'Lumber & Boards', 'unit_type' => 'pcs', 'price' => 320.00, 'stock' => 120, 'reorder_level' => 25],
            ['name' => 'PVC Pipe 1/2"', 'category' => 'Plumbing', 'unit_type' => 'length', 'price' => 95.00, 'stock' => 160, 'reorder_level' => 30],
            ['name' => 'PVC Pipe 2"', 'category' => 'Plumbing', 'unit_type' => 'length', 'price' => 210.00, 'stock' => 110, 'reorder_level' => 20],
            ['name' => 'PVC Elbow 1/2"', 'category' => 'Plumbing', 'unit_type' => 'pcs', 'price' => 12.00, 'stock' => 300, 'reorder_level' => 50],
            ['name' => 'Brass Faucet', 'category' => 'Plumbing', 'unit_type' => 'pcs', 'price' => 350.00, 'stock' => 64, 'reorder_level' => 15],
            ['name' => 'THHN Wire #12', 'category' => 'Electrical', 'unit_type' => 'roll', 'price' => 2850.00, 'stock' => 45, 'reorder_level' => 10],
            ['name' => 'THHN Wire #14', 'category' => 'Electrical', 'unit_type' => 'roll', 'price' => 1950.00, 'stock' => 55, 'reorder_level' => 10],
            ['name' => 'Circuit Breaker 20A', 'category' => 'Electrical', 'unit_type' => 'pcs', 'price' => 420.00, 'stock' => 88, 'reorder_level' => 15],
            ['name' => 'LED Bulb 12W', 'category' => 'Electrical', 'unit_type' => 'pcs', 'price' => 150.00, 'stock' => 260, 'reorder_level' => 40],
            ['name' => 'Electrical Tape', 'category' => 'Electrical', 'unit_type' => 'roll', 'price' => 45.00, 'stock' => 200, 'reorder_level' => 30],
            ['name' => 'Latex Paint White 4L', 'category' => 'Paint & Finishing', 'unit_type' => 'gallon', 'price' => 780.00, 'stock' => 75, 'reorder_level' => 15],
            ['name' => 'Enamel Paint Black 1L', 'category' => 'Paint & Finishing', 'unit_type' => 'can', 'price' => 260.00, 'stock' => 90, 'reorder_level' => 20],
            ['name' => 'Paint Roller 7"', 'category' => 'Paint & Finishing', 'unit_type' => 'pcs', 'price' => 85.00, 'stock' => 140, 'reorder_level' => 25],
            ['name' => 'Common Nails 2"', 'category' => 'Hardware & Fasteners', 'unit_type' => 'kg', 'price' => 85.00, 'stock' => 500, 'reorder_level' => 60],
            ['name' => 'Common Nails 3"', 'category' => 'Hardware & Fasteners', 'unit_type' => 'kg', 'price' => 82.00, 'stock' => 450, 'reorder_level' => 60],
            ['name' => 'Wood Screw 1"', 'category' => 'Hardware & Fasteners', 'unit_type' => 'box', 'price' => 120.00, 'stock' => 180, 'reorder_level' => 30],
            ['name' => 'Door Hinges 3x3', 'category' => 'Hardware & Fasteners', 'unit_type' => 'pair', 'price' => 65.00, 'stock' => 130, 'reorder_level' => 25],
            ['name' => 'Padlock 50mm', 'category' => 'Hardware & Fasteners', 'unit_type' => 'pcs', 'price' => 280.00, 'stock' => 75, 'reorder_level' => 15],
            ['name' => 'Claw Hammer', 'category' => 'Tools', 'unit_type' => 'pcs', 'price' => 320.00, 'stock' => 48, 'reorder_level' => 10],
            ['name' => 'Cordless Drill 12V', 'category' => 'Tools', 'unit_type' => 'unit', 'price' => 3450.00, 'stock' => 22, 'reorder_level' => 5],
        ];

        foreach ($products as $product) {
            $product['cost'] = round($product['price'] * 0.6, 2);
            Product::updateOrCreate(['name' => $product['name']], $product);
        }

        if (Sale::exists()) {
            return;
        }

        $cashier = User::where('email', 'cashier@pos.test')->firstOrFail();
        $samples = [
            ['days' => 0, 'customer' => 'Walk-in Customer', 'discount' => 0, 'items' => [['Portland Cement 40kg', 5], ['Common Nails 2"', 2]]],
            ['days' => 0, 'customer' => 'Juan D.', 'discount' => 50, 'items' => [['Cordless Drill 12V', 1], ['LED Bulb 12W', 4]]],
            ['days' => 1, 'customer' => 'Walk-in Customer', 'discount' => 0, 'items' => [['Marine Plywood 1/4"', 3], ['Wood Screw 1"', 2]]],
            ['days' => 2, 'customer' => 'Maria S.', 'discount' => 100, 'items' => [['Latex Paint White 4L', 2], ['Paint Roller 7"', 2]]],
            ['days' => 3, 'customer' => 'Walk-in Customer', 'discount' => 0, 'items' => [['PVC Pipe 1/2"', 10], ['PVC Elbow 1/2"', 20]]],
            ['days' => 5, 'customer' => 'Kim P.', 'discount' => 0, 'items' => [['Deformed Steel Bar 10mm', 8], ['Hollow Block 4"', 50]]],
        ];

        foreach ($samples as $index => $sample) {
            $date = now()->subDays($sample['days'])->subMinutes($index * 37);
            $subtotal = 0;
            $lines = [];

            foreach ($sample['items'] as [$name, $quantity]) {
                $product = Product::where('name', $name)->firstOrFail();
                $lineSubtotal = (float) $product->price * $quantity;
                $subtotal += $lineSubtotal;
                $lines[] = [
                    'product' => $product,
                    'quantity' => $quantity,
                    'subtotal' => $lineSubtotal,
                ];
            }

            $discount = (float) $sample['discount'];
            $total = $subtotal - $discount;
            $cash = ceil($total / 100) * 100;

            $sale = new Sale([
                'invoice_number' => sprintf('INV-%s-%04d', $date->format('Ymd'), $index + 1),
                'user_id' => $cashier->id,
                'customer_name' => $sample['customer'],
                'subtotal' => $subtotal,
                'discount' => $discount,
                'total' => $total,
                'cash_amount' => $cash,
                'change_amount' => $cash - $total,
                'payment_method' => 'cash',
            ]);
            $sale->created_at = $date;
            $sale->updated_at = $date;
            $sale->save();

            foreach ($lines as $line) {
                SaleItem::create([
                    'sale_id' => $sale->id,
                    'product_id' => $line['product']->id,
                    'product_name' => $line['product']->name,
                    'quantity' => $line['quantity'],
                    'unit_price' => $line['product']->price,
                    'subtotal' => $line['subtotal'],
                ]);

                $line['product']->decrement('stock', $line['quantity']);
            }
        }
    }
}
