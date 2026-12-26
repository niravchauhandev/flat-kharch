<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('expense_splits')) {
            Schema::create('expense_splits', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('expense_id');
                $table->unsignedBigInteger('user_id');
                $table->decimal('share_amount', 10, 2)->default(0.00);
                $table->unsignedTinyInteger('settlement_status')->default(1)->comment('1: Pending, 2: Settled');
                $table->timestamp('settled_at')->nullable();
                $table->unsignedTinyInteger('status')->default(1)->comment('1: Active, 2: Inactive, 3: Deleted');
                $table->unsignedBigInteger('added_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();

                $table->foreign('expense_id')->references('id')->on('expenses')->cascadeOnDelete();
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
                $table->foreign('added_by')->references('id')->on('users')->nullOnDelete();
                $table->foreign('updated_by')->references('id')->on('users')->nullOnDelete();

                $table->unique(['expense_id', 'user_id']);
                $table->index(['user_id', 'settlement_status', 'status']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('expense_splits');
    }
};
