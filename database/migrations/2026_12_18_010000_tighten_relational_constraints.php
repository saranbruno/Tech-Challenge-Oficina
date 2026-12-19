<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("alter table customers add constraint customers_document_digits_check check (document ~ '^[0-9]+$')");
        DB::statement("alter table customers add constraint customers_document_type_length_check check ((document_type = 'cpf' and char_length(document) = 11) or (document_type = 'cnpj' and char_length(document) = 14))");
        DB::statement('alter table customers drop constraint customers_document_length_check');

        DB::statement('alter table stock_movements add constraint stock_movements_quantity_before_check check (quantity_before >= 0)');

        DB::statement(<<<'SQL'
            alter table service_orders add constraint service_orders_status_timestamps_check check (
                (status <> 'in_diagnosis' or diagnosis_started_at is not null)
                and (status <> 'awaiting_approval' or awaiting_approval_at is not null)
                and (status <> 'in_execution' or execution_started_at is not null)
                and (status <> 'finalized' or finalized_at is not null)
                and (status <> 'delivered' or (finalized_at is not null and delivered_at is not null))
                and ((status = 'cancelled') = (cancelled_at is not null))
                and ((status = 'delivered') = (delivered_at is not null))
            )
            SQL);
    }

    public function down(): void
    {
        DB::statement('alter table service_orders drop constraint service_orders_status_timestamps_check');
        DB::statement('alter table stock_movements drop constraint stock_movements_quantity_before_check');
        DB::statement('alter table customers add constraint customers_document_length_check check (char_length(document) in (11, 14))');
        DB::statement('alter table customers drop constraint customers_document_type_length_check');
        DB::statement('alter table customers drop constraint customers_document_digits_check');
    }
};
