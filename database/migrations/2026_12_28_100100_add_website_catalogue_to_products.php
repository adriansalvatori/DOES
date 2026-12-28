<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    private const PRODUCT_COLUMNS = [
        'slug', 'name_es', 'summary', 'summary_es', 'web_text', 'web_text_es', 'production_time', 'production_time_es',
        'web_specs', 'web_specs_es', 'gallery', 'preview',
        'is_popular', 'is_on_website',
    ];

    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            // The product's address on the website. Set once: renaming a product never moves its page.
            $table->string('slug')->nullable();
            $table->string('name_es')->nullable();
            $table->text('summary')->nullable();
            $table->text('summary_es')->nullable();
            $table->text('web_text')->nullable();
            $table->text('web_text_es')->nullable();
            $table->string('production_time')->nullable();
            $table->string('production_time_es')->nullable();
            $table->text('web_specs')->nullable();
            $table->text('web_specs_es')->nullable();
            $table->json('gallery')->nullable();
            $table->string('preview')->nullable();
            $table->boolean('is_popular')->default(false);
            $table->boolean('is_on_website')->default(false);
        });

        foreach (DB::table('products')->orderBy('id')->get(['id', 'name']) as $product) {
            $base = Str::slug($product->name) ?: 'product';
            $slug = $base;
            for ($n = 2; DB::table('products')->where('slug', $slug)->exists(); $n++) {
                $slug = "{$base}-{$n}";
            }
            DB::table('products')->where('id', $product->id)->update(['slug' => $slug]);
        }

        Schema::table('products', fn (Blueprint $table) => $table->unique('slug'));

        Schema::table('product_categories', function (Blueprint $table) {
            $table->string('name_es')->nullable();
            $table->text('web_text')->nullable();
            $table->text('web_text_es')->nullable();
        });

        Schema::create('product_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->string('key');
            $table->string('type')->default('choice');
            $table->string('label');
            $table->string('label_es')->nullable();
            $table->string('help')->nullable();
            $table->string('help_es')->nullable();
            // [{value, label_es, color}]
            $table->json('choices')->nullable();
            $table->boolean('is_required')->default(false);
            // Ask only after some answers to an earlier one: "design=Yes|Almost", "design!=No".
            $table->string('ask_when')->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
            $table->unique(['product_id', 'key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_options');
        Schema::table('product_categories', fn (Blueprint $table) => $table->dropColumn(['name_es', 'web_text', 'web_text_es']));
        Schema::table('products', fn (Blueprint $table) => $table->dropUnique(['slug']));
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn(self::PRODUCT_COLUMNS));
    }
};
