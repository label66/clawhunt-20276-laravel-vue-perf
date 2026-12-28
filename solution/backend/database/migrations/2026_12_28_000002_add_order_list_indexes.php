<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Reference solution: indexes the order list actually queries by.
 *  - (status, created_at): filtered list, newest first
 *  - (customer_id, created_at): per-customer history
 *  - order_number: prefix search
 *  - order_items(order_id) / shipments(order_id): eager loads + aggregates
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->index(['status', 'created_at'], 'orders_status_created_idx');
            $table->index(['customer_id', 'created_at'], 'orders_customer_created_idx');
            $table->index('order_number', 'orders_order_number_idx');
        });
        Schema::table('order_items', function (Blueprint $table) {
            $table->index('order_id', 'order_items_order_idx');
        });
        Schema::table('shipments', function (Blueprint $table) {
            $table->index('order_id', 'shipments_order_idx');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex('orders_status_created_idx');
            $table->dropIndex('orders_customer_created_idx');
            $table->dropIndex('orders_order_number_idx');
        });
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropIndex('order_items_order_idx');
        });
        Schema::table('shipments', function (Blueprint $table) {
            $table->dropIndex('shipments_order_idx');
        });
    }
};
