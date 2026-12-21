<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Stage 10 (design §1): the work center and the time norm of an operation
     * — the stages are routed by them — and the four flags of the order
     * statuses (the load and the auto transitions, D7).
     */
    public function up(): void
    {
        if (Schema::getConnection()->getDriverName() === 'sqlite') {
            // A plain ADD COLUMN keeps the table in place: the rebuild that
            // Laravel makes for a foreign key would cascade the rows of the
            // child tables away (the pragma that disables the foreign keys is
            // a no-op inside the transaction of the test run). SQLite allows
            // a nullable REFERENCES clause in ADD COLUMN by itself.
            DB::statement('alter table "operations" add column "work_center_id" integer references "work_centers"("id") on delete set null');
            DB::statement('alter table "operations" add column "minutes_per_unit" decimal(10, 3) null');
        } else {
            Schema::table('operations', function (Blueprint $table): void {
                $table->foreignId('work_center_id')->nullable()->constrained()->nullOnDelete();
                $table->decimal('minutes_per_unit', 10, 3)->nullable();
            });
        }

        Schema::table('order_statuses', function (Blueprint $table): void {
            $table->boolean('counts_for_load')->default(false);
            $table->boolean('in_queue')->default(false);
            $table->boolean('auto_on_first_stage_start')->default(false);
            $table->boolean('auto_on_all_stages_done')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('operations', function (Blueprint $table): void {
            // The foreign key goes first: SQLite rebuilds the table and
            // refuses to drop a column a foreign key still names.
            $table->dropForeign(['work_center_id']);
            $table->dropColumn(['work_center_id', 'minutes_per_unit']);
        });

        Schema::table('order_statuses', function (Blueprint $table): void {
            $table->dropColumn(['counts_for_load', 'in_queue', 'auto_on_first_stage_start', 'auto_on_all_stages_done']);
        });
    }
};
