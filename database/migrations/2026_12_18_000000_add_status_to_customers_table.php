<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table): void {
            $table->string('status', 16)->default('active');
        });

        DB::statement("alter table customers add constraint customers_status_check check (status in ('active', 'inactive'))");
    }

    public function down(): void
    {
        DB::statement('alter table customers drop constraint customers_status_check');

        Schema::table('customers', function (Blueprint $table): void {
            $table->dropColumn('status');
        });
    }
};
