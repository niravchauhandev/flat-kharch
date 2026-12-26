<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('penalties', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('chore_log_id')->nullable()->constrained('chore_logs')->nullOnDelete();
            $table->string('reason', 255);
            $table->decimal('amount', 10, 2)->default(50.00);
            $table->date('fine_date');
            $table->unsignedTinyInteger('penalty_status')->default(1)->comment('1: Unpaid, 2: Settled');
            $table->timestamp('settled_at')->nullable();
            $table->foreignId('settled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedTinyInteger('status')->default(1)->comment('1: Active, 2: Inactive, 3: Deleted');
            $table->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['user_id', 'penalty_status', 'status']);
            $table->index(['fine_date', 'penalty_status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('penalties');
    }
};
