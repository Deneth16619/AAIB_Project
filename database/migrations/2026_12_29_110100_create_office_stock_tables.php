<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The quantity each office has now.
        Schema::create('office_stock', function (Blueprint $table) {
            $table->id();
            $table->foreignId('office_id')->constrained()->restrictOnDelete();
            $table->foreignId('inventory_item_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('quantity')->default(0);
            $table->timestamps();

            $table->unique(['office_id', 'inventory_item_id']);
        });

        // Every change to office_stock. Rows are never edited or deleted.
        Schema::create('stock_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('office_id')->constrained()->restrictOnDelete();
            $table->foreignId('inventory_item_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('type', 20)->index(); // App\Models\Inventory\StockTransactionType
            $table->integer('quantity'); // positive adds stock, negative removes it
            $table->unsignedInteger('balance_after');
            $table->string('note')->nullable();
            $table->nullableMorphs('reference'); // e.g. the stock request or transfer behind it
            $table->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_transactions');
        Schema::dropIfExists('office_stock');
    }
};
