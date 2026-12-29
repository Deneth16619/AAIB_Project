<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_category_id')->constrained('item_categories')->restrictOnDelete();
            $table->foreignId('office_id')->constrained()->restrictOnDelete(); // where the asset is now
            $table->string('code', 30)->unique();
            $table->string('name', 150)->index();
            $table->string('serial_no', 100)->nullable()->index();
            $table->string('status', 20)->default('available')->index(); // App\Models\Inventory\AssetStatus
            $table->date('purchase_date')->nullable();
            $table->decimal('purchase_cost', 12, 2)->nullable();
            $table->date('warranty_until')->nullable();
            $table->text('description')->nullable();
            $table->timestamps();
        });

        Schema::create('asset_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('asset_id')->constrained()->restrictOnDelete();
            // Same as asset_id while active, empty after return. Unique, so the database allows one active assignment.
            $table->unsignedBigInteger('active_asset_id')->nullable()->unique();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('assigned_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('assigned_at')->useCurrent();
            $table->string('note')->nullable();
            $table->foreignId('returned_to')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('returned_at')->nullable();
            $table->string('return_note')->nullable();
        });

        Schema::create('asset_transfers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('asset_id')->constrained()->restrictOnDelete();
            $table->foreignId('from_office_id')->constrained('offices')->restrictOnDelete();
            $table->foreignId('to_office_id')->constrained('offices')->restrictOnDelete();
            $table->foreignId('transferred_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('transferred_at')->useCurrent();
            $table->string('note')->nullable();
        });

        Schema::create('asset_maintenance', function (Blueprint $table) {
            $table->id();
            $table->foreignId('asset_id')->constrained()->restrictOnDelete();
            $table->string('problem');
            $table->string('vendor', 150)->nullable();
            $table->date('started_on');
            $table->foreignId('started_by')->constrained('users')->restrictOnDelete();
            $table->date('completed_on')->nullable();
            $table->foreignId('completed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('result')->nullable();
            $table->decimal('cost', 12, 2)->nullable();
            $table->timestamps();
        });

        Schema::create('asset_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('asset_id')->constrained()->restrictOnDelete();
            $table->string('name'); // the file name people see
            $table->string('path'); // on the private disk
            $table->unsignedInteger('size');
            $table->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('asset_documents');
        Schema::dropIfExists('asset_maintenance');
        Schema::dropIfExists('asset_transfers');
        Schema::dropIfExists('asset_assignments');
        Schema::dropIfExists('assets');
    }
};
