<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Installation tags mix three things; each type now says which (owner, 2026-12-12). Fulfillment types also name
     * the work order fulfillment method they stand for, so the Overview tag and the work order agree.
     */
    private const KINDS = [
        'CLIENTE' => ['fulfillment', 'pickup'],
        'INSTALACION' => ['fulfillment', 'installation'],
        'ENVIAR CURRIER' => ['fulfillment', 'shipping'],
        'BUSCAR FEDEX-ALPHA' => ['fulfillment', 'shipping'],
        'PRODUCCION KUDOS' => ['producer', null],
        'PICASSO' => ['producer', null],
        '4OVER' => ['producer', null],
        'INTERPRINT' => ['producer', null],
        '4IMPRINT' => ['producer', null],
        'PRIMA' => ['producer', null],
        'DENT' => ['producer', null],
        'TRAVIS' => ['producer', null],
        'C-MAGNETIC' => ['producer', null],
        'JHONAL' => ['producer', null],
        'FALTA ALGO' => ['heads_up', null],
        'ENTREGA PARCIAL' => ['heads_up', null],
    ];

    public function up(): void
    {
        Schema::table('installation_types', function (Blueprint $table): void {
            $table->string('kind')->nullable()->after('name');
            $table->string('fulfillment_method')->nullable()->after('kind');
        });

        $methods = [];
        foreach (DB::table('installation_types')->get(['id', 'name']) as $type) {
            [$kind, $method] = self::KINDS[mb_strtoupper(trim((string) $type->name))] ?? [null, null];
            DB::table('installation_types')->where('id', $type->id)->update(['kind' => $kind, 'fulfillment_method' => $method]);

            if ($method !== null) {
                $methods[mb_strtoupper(trim((string) $type->name))] = $method;
            }
        }

        // Work orders without a fulfillment method take it from their "how it gets there" tag.
        DB::table('work_orders')->whereNull('fulfillment_method')->whereNotNull('installation_types')->orderBy('id')
            ->each(function (object $workOrder) use ($methods): void {
                foreach ((array) json_decode((string) $workOrder->installation_types, true) as $tag) {
                    if (is_string($tag) && isset($methods[mb_strtoupper(trim($tag))])) {
                        DB::table('work_orders')->where('id', $workOrder->id)->update(['fulfillment_method' => $methods[mb_strtoupper(trim($tag))]]);

                        return;
                    }
                }
            });
    }

    public function down(): void
    {
        Schema::table('installation_types', function (Blueprint $table): void {
            $table->dropColumn(['kind', 'fulfillment_method']);
        });
    }
};
