<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fixed_bill_templates', function (Blueprint $table) {
            $table->id();
            $table->string('bill_name', 120);
            $table->unsignedTinyInteger('bill_type')->default(1)->comment('1: Fixed Amount, 2: Metered Electricity, 3: Variable Amount');
            $table->unsignedTinyInteger('default_payment_source')->default(1)->comment('1: Monthly Pool, 2: Personal Out-of-Pocket, 3: Direct Member Shares');
            $table->foreignId('expense_category_id')->nullable()->constrained('expense_categories')->nullOnDelete();
            $table->decimal('default_amount', 12, 2)->nullable();
            $table->decimal('default_per_unit_rate', 10, 2)->nullable();
            $table->unsignedTinyInteger('due_day')->default(1)->comment('Day of month 1 to 28');
            $table->string('icon', 30)->nullable();
            $table->text('notes')->nullable();
            $table->unsignedTinyInteger('status')->default(1)->comment('1: Active, 2: Inactive, 3: Deleted');
            $table->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'due_day']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fixed_bill_templates');
    }
};
