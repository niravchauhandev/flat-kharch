<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('inventory_items')) {
            Schema::create('inventory_items', function (Blueprint $table) {
                $table->id();
                $table->string('item_name', 150);
                $table->unsignedBigInteger('category_id')->nullable();
                $table->unsignedTinyInteger('stock_status')->default(1)->comment('1: Available, 2: Running Low, 3: Out of Stock');
                $table->unsignedTinyInteger('priority')->default(1)->comment('1: Normal, 2: Urgent');
                $table->string('suggested_quantity', 80)->nullable();
                $table->decimal('estimated_cost', 10, 2)->nullable();
                $table->date('last_bought_at')->nullable();
                $table->unsignedBigInteger('last_bought_by')->nullable();
                $table->unsignedBigInteger('last_expense_id')->nullable();
                $table->string('notes', 255)->nullable();
                $table->unsignedTinyInteger('status')->default(1)->comment('1: Active, 2: Inactive, 3: Deleted');
                $table->unsignedBigInteger('added_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();

                $table->foreign('category_id')->references('id')->on('expense_categories')->nullOnDelete();
                $table->foreign('last_bought_by')->references('id')->on('users')->nullOnDelete();
                $table->foreign('last_expense_id')->references('id')->on('expenses')->nullOnDelete();
                $table->foreign('added_by')->references('id')->on('users')->nullOnDelete();
                $table->foreign('updated_by')->references('id')->on('users')->nullOnDelete();

                $table->index(['stock_status', 'status']);
                $table->index(['category_id', 'status']);
                $table->index(['priority', 'stock_status']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_items');
    }
};
