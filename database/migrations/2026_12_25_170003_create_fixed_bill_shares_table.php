<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fixed_bill_shares', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fixed_bill_id')->constrained('fixed_bills')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->decimal('expected_amount', 12, 2)->default(0.00);
            $table->decimal('paid_amount', 12, 2)->default(0.00);
            $table->unsignedTinyInteger('payment_status')->default(2)->comment('1: Paid, 2: Pending, 3: Partial, 4: Covered by Pool');
            $table->unsignedTinyInteger('payment_mode')->nullable()->comment('1: Cash, 2: UPI, 3: Card, 4: Bank Transfer');
            $table->string('transaction_reference', 120)->nullable();
            $table->date('payment_date')->nullable();
            $table->text('notes')->nullable();
            $table->unsignedTinyInteger('status')->default(1)->comment('1: Active, 2: Inactive, 3: Deleted');
            $table->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['fixed_bill_id', 'user_id']);
            $table->index(['fixed_bill_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fixed_bill_shares');
    }
};
