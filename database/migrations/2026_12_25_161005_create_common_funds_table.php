<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('common_funds', function (Blueprint $table) {
            $table->id();
            $table->unsignedTinyInteger('transaction_type')->default(1)->comment('1: Penalty Inflow, 2: Party Spend, 3: Deep Cleaning Expense');
            $table->decimal('amount', 10, 2);
            $table->foreignId('reference_penalty_id')->nullable()->constrained('penalties')->nullOnDelete();
            $table->date('transaction_date');
            $table->string('notes', 255)->nullable();
            $table->foreignId('logged_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedTinyInteger('status')->default(1)->comment('1: Active, 2: Inactive, 3: Deleted');
            $table->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['transaction_type', 'transaction_date', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('common_funds');
    }
};
