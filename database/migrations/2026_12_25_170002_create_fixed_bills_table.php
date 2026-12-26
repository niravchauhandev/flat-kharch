<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fixed_bills', function (Blueprint $table) {
            $table->id();
            $table->string('bill_code', 40)->unique();
            $table->foreignId('template_id')->nullable()->constrained('fixed_bill_templates')->nullOnDelete();
            $table->foreignId('monthly_pool_id')->nullable()->constrained('monthly_pools')->nullOnDelete();
            $table->foreignId('expense_id')->nullable()->constrained('expenses')->nullOnDelete();
            $table->foreignId('expense_category_id')->nullable()->constrained('expense_categories')->nullOnDelete();
            $table->string('bill_name', 120);
            $table->unsignedTinyInteger('bill_type')->default(1)->comment('1: Fixed Amount, 2: Metered Electricity, 3: Variable Amount');
            $table->unsignedTinyInteger('payment_source')->default(1)->comment('1: Monthly Pool, 2: Personal Out-of-Pocket, 3: Direct Member Shares');
            $table->unsignedTinyInteger('payment_mode')->nullable()->comment('1: Cash, 2: UPI, 3: Card, 4: Bank Transfer');
            $table->unsignedTinyInteger('target_month')->comment('Calendar month 1 to 12');
            $table->unsignedSmallInteger('target_year');
            $table->decimal('total_amount', 12, 2)->default(0.00);
            $table->decimal('meter_previous_reading', 12, 2)->nullable();
            $table->decimal('meter_current_reading', 12, 2)->nullable();
            $table->decimal('units_consumed', 12, 2)->nullable();
            $table->decimal('per_unit_rate', 10, 2)->nullable();
            $table->decimal('per_head_share', 12, 2)->default(0.00);
            $table->unsignedTinyInteger('member_count')->default(1);
            $table->date('due_date');
            $table->foreignId('paid_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('paid_at')->nullable();
            $table->string('bill_image', 255)->nullable();
            $table->unsignedTinyInteger('bill_status')->default(2)->comment('1: Draft, 2: Scheduled, 3: Partially Collected, 4: Paid');
            $table->text('notes')->nullable();
            $table->unsignedTinyInteger('status')->default(1)->comment('1: Active, 2: Inactive, 3: Deleted');
            $table->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['target_year', 'target_month', 'status']);
            $table->index(['bill_status', 'due_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fixed_bills');
    }
};
