<?php

namespace App\Http\Controllers;

use App\Models\Order;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * BASELINE (slow) order list endpoint — this is the code under repair.
 *
 * Known performance problems, all intentional:
 *  1. Loads EVERY matching order with ->get() (no server-side pagination in
 *     SQL); the page is sliced in PHP after the fact.
 *  2. N+1: customer, shipment and items (plus each item's product) are lazy
 *     loaded inside the loop — query count grows linearly with row count.
 *  3. Aggregates (items_count / items_quantity) computed in PHP by walking
 *     every item row instead of in SQL.
 *  4. Search uses LOWER(order_number) LIKE '%...%' — a leading-wildcard,
 *     function-wrapped predicate no index can serve.
 *  5. SELECT * drags the wide `metadata` audit blob for every row.
 *
 * The X-Query-Count header is part of the API contract (see instruction.md)
 * so the verifier can observe query count black-box.
 */
class OrderController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $queryCount = 0;
        DB::listen(function () use (&$queryCount) {
            $queryCount++;
        });

        $perPage = max(1, min(500, (int) $request->query('per_page', 50)));
        $page = max(1, (int) $request->query('page', 1));

        $orders = Order::query()
            ->when($request->query('status'), function ($q, $status) {
                $q->where('status', $status);
            })
            ->when($request->query('search'), function ($q, $search) {
                $q->whereRaw('LOWER(order_number) LIKE ?', ['%' . strtolower($search) . '%']);
            })
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        $total = $orders->count();
        $pageOrders = $orders->slice(($page - 1) * $perPage, $perPage);

        $data = [];
        foreach ($pageOrders as $order) {
            $itemsCount = 0;
            $itemsQuantity = 0;
            foreach ($order->items as $item) {
                $itemsCount++;
                $itemsQuantity += $item->quantity;
                // Touch product like the real page did for its tooltip.
                $item->product?->name;
            }
            $data[] = [
                'id' => $order->id,
                'order_number' => $order->order_number,
                'status' => $order->status,
                'total_cents' => $order->total_cents,
                'created_at' => $order->created_at?->toISOString(),
                'customer' => $order->customer ? [
                    'id' => $order->customer->id,
                    'name' => $order->customer->name,
                    'email' => $order->customer->email,
                ] : null,
                'shipment' => $order->shipment ? [
                    'carrier' => $order->shipment->carrier,
                    'status' => $order->shipment->status,
                ] : null,
                'items_count' => $itemsCount,
                'items_quantity' => $itemsQuantity,
            ];
        }

        return response()->json([
            'data' => $data,
            'meta' => [
                'total' => $total,
                'per_page' => $perPage,
                'current_page' => $page,
                'last_page' => max(1, (int) ceil($total / $perPage)),
            ],
        ])->header('X-Query-Count', (string) $queryCount);
    }
}
