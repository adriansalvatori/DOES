<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * A work order's promised date is the delivery date typed in the Overview (owner, 2026-12-12). The first backfill
     * also took the Trello card's due date and moved stale promises after the last activity; this puts every work
     * order back on the delivery date of its most recently updated card that has one, or no promise at all.
     * Runs before the rebuild goes live, so no promise entered in the new app is overwritten.
     */
    public function up(): void
    {
        DB::statement(<<<'SQL'
            UPDATE work_orders SET promised_date = (
                SELECT substr(orders.delivery_due_date, 1, 10)
                FROM orders
                WHERE orders.work_order_id = work_orders.id AND orders.delivery_due_date IS NOT NULL
                ORDER BY orders.updated_at DESC, orders.id DESC
                LIMIT 1
            )
        SQL);
    }

    /**
     * The previous dates were derived, not entered: nothing to restore.
     */
    public function down(): void {}
};
