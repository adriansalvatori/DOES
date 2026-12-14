<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('work_orders', 'assignee_id')) {
            Schema::table('work_orders', function (Blueprint $table): void {
                $table->foreignId('assignee_id')->nullable()->after('contact_id')->constrained('users')->nullOnDelete();
            });
        }

        DB::table('work_orders')
            ->where(function ($query): void {
                $query->whereNull('description')->orWhereRaw("TRIM(description) = ''");
            })
            ->orderBy('id')
            ->select(['id'])
            ->chunkById(200, function ($workOrders): void {
                $ids = $workOrders->pluck('id')->all();

                $deliverablesByOrder = DB::table('orders')
                    ->whereIn('work_order_id', $ids)
                    ->whereNull('deleted_at')
                    ->orderBy('id')
                    ->get(['work_order_id', 'task_name'])
                    ->groupBy('work_order_id');

                foreach ($ids as $workOrderId) {
                    $names = ($deliverablesByOrder->get($workOrderId) ?? collect())
                        ->pluck('task_name')
                        ->map(fn (?string $name): string => trim((string) $name))
                        ->filter(fn (string $name): bool => $name !== '')
                        ->values()
                        ->all();

                    if ($names !== []) {
                        DB::table('work_orders')
                            ->where('id', $workOrderId)
                            ->update(['description' => implode(' - ', $names)]);
                    }
                }
            });
    }

    public function down(): void
    {
        Schema::table('work_orders', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('assignee_id');
        });
    }
};
