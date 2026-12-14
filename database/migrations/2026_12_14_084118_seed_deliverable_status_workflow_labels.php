<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Seed editable English and Spanish labels for deliverable_status (board columns).
     */
    public function up(): void
    {
        $english = require lang_path('en/enums.php');
        $spanish = require lang_path('es/enums.php');
        $now = now();

        $sort = 0;
        foreach ($english['deliverable_status'] ?? [] as $code => $label) {
            $sort++;

            $exists = DB::table('workflow_labels')
                ->where('kind', 'deliverable_status')
                ->where('code', $code)
                ->exists();

            if (! $exists) {
                DB::table('workflow_labels')->insert([
                    'kind' => 'deliverable_status',
                    'code' => $code,
                    'label_en' => $label,
                    'label_es' => $spanish['deliverable_status'][$code] ?? $label,
                    'active' => true,
                    'sort' => $sort,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        DB::table('workflow_labels')->where('kind', 'deliverable_status')->delete();
    }
};
