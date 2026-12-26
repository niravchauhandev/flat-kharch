<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('duty_swaps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('chore_log_id')->constrained('chore_logs')->cascadeOnDelete();
            $table->foreignId('requested_by')->constrained('users')->cascadeOnDelete();
            $table->foreignId('target_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('accepted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedTinyInteger('swap_status')->default(1)->comment('1: Open, 2: Accepted, 3: Rejected, 4: Cancelled');
            $table->string('reason', 255)->nullable();
            $table->timestamp('responded_at')->nullable();
            $table->unsignedTinyInteger('status')->default(1)->comment('1: Active, 2: Inactive, 3: Deleted');
            $table->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['chore_log_id', 'swap_status', 'status']);
            $table->index(['requested_by', 'swap_status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('duty_swaps');
    }
};
