<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vehicles', function (Blueprint $table): void {
            $table->index('customer_id');
        });

        Schema::table('service_orders', function (Blueprint $table): void {
            $table->index('customer_id');
            $table->index('vehicle_id');
        });

        DB::statement("create index service_orders_operational_queue_index on service_orders (received_at, id) where status in ('received', 'in_diagnosis', 'awaiting_approval', 'in_execution')");
        DB::statement("create index service_orders_delivered_at_index on service_orders (delivered_at) where status = 'delivered'");

        Schema::table('stock_movements', function (Blueprint $table): void {
            $table->index(['inventory_item_id', 'id']);
        });

        Schema::table('service_order_services', function (Blueprint $table): void {
            $table->index('service_id');
        });

        Schema::table('service_order_inventory_items', function (Blueprint $table): void {
            $table->index('inventory_item_id');
        });
    }

    public function down(): void
    {
        Schema::table('service_order_inventory_items', function (Blueprint $table): void {
            $table->dropIndex(['inventory_item_id']);
        });

        Schema::table('service_order_services', function (Blueprint $table): void {
            $table->dropIndex(['service_id']);
        });

        Schema::table('stock_movements', function (Blueprint $table): void {
            $table->dropIndex(['inventory_item_id', 'id']);
        });

        DB::statement('drop index service_orders_delivered_at_index');
        DB::statement('drop index service_orders_operational_queue_index');

        Schema::table('service_orders', function (Blueprint $table): void {
            $table->dropIndex(['vehicle_id']);
            $table->dropIndex(['customer_id']);
        });

        Schema::table('vehicles', function (Blueprint $table): void {
            $table->dropIndex(['customer_id']);
        });
    }
};
