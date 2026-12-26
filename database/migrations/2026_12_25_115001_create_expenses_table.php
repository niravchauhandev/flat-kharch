<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('expenses')) {
            Schema::create('expenses', function (Blueprint $table) {
                $table->id();
                $table->string('expense_code', 50)->unique();
                $table->string('title', 255);
                $table->unsignedBigInteger('category_id');
                $table->unsignedBigInteger('monthly_pool_id')->nullable();
                $table->unsignedBigInteger('cash_advance_id')->nullable();
                $table->decimal('total_amount', 10, 2)->default(0.00);
                $table->unsignedBigInteger('paid_by');
                $table->date('expense_date');
                $table->unsignedTinyInteger('payment_source')->default(1)->comment('1: Monthly Pool, 2: Personal Out-of-Pocket, 3: Cash Advance');
                $table->unsignedTinyInteger('payment_mode')->default(1)->comment('1: Cash, 2: UPI, 3: Card, 4: Bank Transfer');
                $table->unsignedTinyInteger('split_type')->default(1)->comment('1: Equal Split, 2: Selective Equal, 3: Custom Amount');
                $table->string('bill_image', 255)->nullable();
                $table->text('notes')->nullable();
                $table->unsignedTinyInteger('status')->default(1)->comment('1: Active, 2: Inactive, 3: Deleted');
                $table->unsignedBigInteger('added_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();

                $table->foreign('category_id')->references('id')->on('expense_categories')->restrictOnDelete();
                $table->foreign('monthly_pool_id')->references('id')->on('monthly_pools')->nullOnDelete();
                $table->foreign('cash_advance_id')->references('id')->on('cash_advances')->nullOnDelete();
                $table->foreign('paid_by')->references('id')->on('users')->restrictOnDelete();
                $table->foreign('added_by')->references('id')->on('users')->nullOnDelete();
                $table->foreign('updated_by')->references('id')->on('users')->nullOnDelete();

                $table->index(['expense_date', 'status']);
                $table->index(['payment_source', 'status']);
                $table->index(['category_id', 'status']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('expenses');
    }
};
