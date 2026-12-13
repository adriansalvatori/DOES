<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Who a template's tasks are for (client, reviewer, production; null is design work), which colors their pill on
     * Plan week. Seeded by the template's English name; editable in Settings → Task templates.
     */
    public function up(): void
    {
        Schema::table('task_templates', function (Blueprint $table) {
            $table->string('audience')->nullable()->after('advances_to');
        });

        $byName = [
            'client' => ['Request information from client', 'Send proof to client', 'Client adjustments', 'Follow up with client'],
            'reviewer' => ['Reviewer adjustments', 'Follow up with reviewer'],
            'production' => ['Prepare production files'],
        ];

        foreach ($byName as $audience => $names) {
            DB::table('task_templates')->whereIn('name_en', $names)->update(['audience' => $audience]);
        }
    }

    public function down(): void
    {
        Schema::table('task_templates', function (Blueprint $table) {
            $table->dropColumn('audience');
        });
    }
};
