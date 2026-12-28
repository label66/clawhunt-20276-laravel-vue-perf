<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Deterministic synthetic dataset: 2,000 customers, 200 products,
 * 10,000 orders, ~35,000 order items, ~7,000 shipments.
 * Fixed PRNG seed (20261228) so every run reproduces byte-identical data.
 * All names/emails are synthetic; no real production data or credentials.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        mt_srand(20261228);
        $now = '2026-12-01 00:00:00';
        $statuses = ['pending', 'paid', 'shipped', 'delivered', 'cancelled'];
        $carriers = ['SF Express', 'JD Logistics', 'YTO', 'ZTO', 'EMS'];

        $customers = [];
        for ($i = 1; $i <= 2000; $i++) {
            $customers[] = [
                'id' => $i,
                'name' => 'Customer ' . $i,
                'email' => 'customer' . $i . '@example.test',
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        foreach (array_chunk($customers, 500) as $chunk) {
            DB::table('customers')->insert($chunk);
        }

        $products = [];
        for ($i = 1; $i <= 200; $i++) {
            $products[] = [
                'id' => $i,
                'sku' => 'SKU-' . str_pad((string) $i, 5, '0', STR_PAD_LEFT),
                'name' => 'Product ' . $i,
                'price_cents' => mt_rand(199, 99999),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        DB::table('products')->insert($products);
        $priceById = array_column($products, 'price_cents', 'id');

        $orders = [];
        $items = [];
        $shipments = [];
        $itemId = 1;
        $shipmentId = 1;
        $baseTs = strtotime('2026-01-01 00:00:00');

        for ($i = 1; $i <= 10000; $i++) {
            $status = $statuses[mt_rand(0, 4)];
            $created = date('Y-m-d H:i:s', $baseTs + mt_rand(0, 330 * 86400));
            $lineCount = mt_rand(1, 6);
            $total = 0;
            for ($j = 0; $j < $lineCount; $j++) {
                $productId = mt_rand(1, 200);
                $qty = mt_rand(1, 5);
                $unit = $priceById[$productId];
                $total += $qty * $unit;
                $items[] = [
                    'id' => $itemId++,
                    'order_id' => $i,
                    'product_id' => $productId,
                    'quantity' => $qty,
                    'unit_price_cents' => $unit,
                    'created_at' => $created,
                    'updated_at' => $created,
                ];
            }
            $orders[] = [
                'id' => $i,
                'customer_id' => mt_rand(1, 2000),
                'order_number' => 'ORD-' . str_pad((string) $i, 6, '0', STR_PAD_LEFT),
                'status' => $status,
                'total_cents' => $total,
                // Wide audit blob the list API should never ship.
                'metadata' => json_encode([
                    'audit' => str_repeat('synthetic-audit-trail;', 40),
                    'source' => 'seed',
                    'flags' => ['synthetic' => true],
                ]),
                'created_at' => $created,
                'updated_at' => $created,
            ];
            if (in_array($status, ['shipped', 'delivered'], true)) {
                $shipments[] = [
                    'id' => $shipmentId++,
                    'order_id' => $i,
                    'carrier' => $carriers[mt_rand(0, 4)],
                    'status' => $status === 'delivered' ? 'delivered' : 'in_transit',
                    'created_at' => $created,
                    'updated_at' => $created,
                ];
            }
            if ($i % 1000 === 0) {
                DB::table('orders')->insert($orders);
                $orders = [];
                foreach (array_chunk($items, 1000) as $chunk) {
                    DB::table('order_items')->insert($chunk);
                }
                $items = [];
                if ($shipments) {
                    DB::table('shipments')->insert($shipments);
                    $shipments = [];
                }
            }
        }
        if ($orders) {
            DB::table('orders')->insert($orders);
        }
        foreach (array_chunk($items, 1000) as $chunk) {
            DB::table('order_items')->insert($chunk);
        }
        if ($shipments) {
            DB::table('shipments')->insert($shipments);
        }
    }
}
