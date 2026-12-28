<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leads', function (Blueprint $table) {
            $table->id();
            // The website's own id for the request, so sending it twice makes one lead.
            $table->uuid('uuid')->unique();
            $table->string('source')->default('website');
            $table->string('name')->nullable();
            $table->string('company')->nullable();
            $table->string('phone')->nullable();
            $table->string('phone_digits')->nullable()->index();
            $table->string('email')->nullable()->index();
            $table->string('language', 5)->nullable();
            $table->text('message')->nullable();
            $table->string('status')->default('new')->index();
            $table->string('lost_reason')->nullable();
            $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('client_id')->nullable()->constrained('clients')->nullOnDelete();
            $table->foreignId('contact_id')->nullable()->constrained('contacts')->nullOnDelete();
            $table->foreignId('work_order_id')->nullable()->constrained('work_orders')->nullOnDelete();
            $table->string('form')->nullable();
            $table->boolean('consent')->default(false);
            $table->json('attribution')->nullable();
            $table->string('drive_folder_id')->nullable();
            $table->timestamp('submitted_at')->index();
            $table->timestamp('contacted_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('lead_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->constrained('leads')->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->string('name');
            $table->unsignedInteger('quantity')->nullable();
            // [{key, label, value}], in the order they were asked, in English.
            $table->json('answers')->nullable();
            // What the visitor typed that became this product.
            $table->text('said')->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('lead_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->constrained('leads')->cascadeOnDelete();
            $table->string('key');
            $table->string('label')->nullable();
            $table->string('name');
            $table->string('mime_type')->nullable();
            $table->unsignedBigInteger('size')->nullable();
            // Empty until the file itself arrives; the website keeps sending it until it does.
            $table->string('drive_file_id')->nullable();
            $table->timestamps();
            $table->unique(['lead_id', 'key']);
        });

        Schema::create('lead_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->constrained('leads')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('type');
            $table->json('data')->nullable();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lead_events');
        Schema::dropIfExists('lead_files');
        Schema::dropIfExists('lead_items');
        Schema::dropIfExists('leads');
    }
};
