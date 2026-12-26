<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('cash_advances')) {
            Schema::create('cash_advances', function (Blueprint $table) {
                $table->id();
                $table->string('advance_code', 50)->unique();
                $table->unsignedBigInteger('user_id');
                $table->unsignedBigInteger('monthly_pool_id')->nullable();
                $table->decimal('advance_amount', 10, 2)->default(0.00);
                $table->string('purpose', 255);
                $table->date('issued_date');
                $table->decimal('settled_spend_amount', 10, 2)->default(0.00);
                $table->decimal('unspent_returned_amount', 10, 2)->default(0.00);
                $table->decimal('reimbursement_due', 10, 2)->default(0.00);
                $table->date('settled_date')->nullable();
                $table->unsignedTinyInteger('advance_status')->default(1)->comment('1: Issued, 2: Partially Settled, 3: Fully Settled');
                $table->unsignedBigInteger('approved_by')->nullable();
                $table->text('notes')->nullable();
                $table->unsignedTinyInteger('status')->default(1)->comment('1: Active, 2: Inactive, 3: Deleted');
                $table->unsignedBigInteger('added_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();

                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
                $table->foreign('monthly_pool_id')->references('id')->on('monthly_pools')->nullOnDelete();
                $table->foreign('approved_by')->references('id')->on('users')->nullOnDelete();
                $table->foreign('added_by')->references('id')->on('users')->nullOnDelete();
                $table->foreign('updated_by')->references('id')->on('users')->nullOnDelete();

                $table->index(['advance_status', 'status']);
                $table->index('issued_date');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_advances');
    }
};
