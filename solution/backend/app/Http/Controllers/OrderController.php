<?php

namespace App\Http\Controllers;

use App\Models\Order;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * REFERENCE SOLUTION for the order list endpoint.
 *
 * Fixes vs. the baseline:
 *  1. Server-side pagination in SQL (LIMIT/OFFSET via paginate()).
 *  2. Constrained eager loading: customer and shipment are fetched in two
 *     extra queries total, selecting only the columns the page renders.
 *  3. Aggregates in SQL: withCount('items') + withSum('items', 'quantity')
 *     instead of walking item rows in PHP.
 *  4. Index-friendly search: order numbers are stored upper-case, so a
 *     prefix LIKE on the raw column can use the order_number index
 *     (no LOWER() wrapper, no leading wildcard).
 *  5. Explicit column list — the wide `metadata` blob never leaves the DB.
 * Together with the index migration this keeps a page request at a small
 * constant query count (count + page + 2 eager loads + aggregates),
 * independent of page size. No caching is used, so results are always fresh.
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

        $paginator = Order::query()
            ->select(['id', 'customer_id', 'order_number', 'status', 'total_cents', 'created_at'])
            ->with([
                'customer:id,name,email',
                'shipment:id,order_id,carrier,status',
            ])
            ->withCount('items')
            ->withSum('items', 'quantity')
            ->when($request->query('status'), function ($q, $status) {
                $q->where('status', $status);
            })
            ->when($request->query('search'), function ($q, $search) {
                $q->where('order_number', 'like', strtoupper($search) . '%');
            })
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage, ['*'], 'page', $page);

        $data = [];
        foreach ($paginator->items() as $order) {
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
                'items_count' => (int) $order->items_count,
                'items_quantity' => (int) ($order->items_sum_quantity ?? 0),
            ];
        }

        return response()->json([
            'data' => $data,
            'meta' => [
                'total' => $paginator->total(),
                'per_page' => $paginator->perPage(),
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
            ],
        ])->header('X-Query-Count', (string) $queryCount);
    }
}
