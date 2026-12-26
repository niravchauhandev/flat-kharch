<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chore_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('chore_id')->constrained('chores')->cascadeOnDelete();
            $table->foreignId('assigned_user_id')->constrained('users')->cascadeOnDelete();
            $table->date('duty_date');
            $table->unsignedTinyInteger('duty_status')->default(1)->comment('1: Pending, 2: Done, 3: Swapped, 4: Fined');
            $table->string('proof_image', 255)->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('swapped_with_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->integer('karma_awarded')->default(0)->comment('Karma delta applied for this duty outcome');
            $table->string('notes', 255)->nullable();
            $table->unsignedTinyInteger('status')->default(1)->comment('1: Active, 2: Inactive, 3: Deleted');
            $table->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['chore_id', 'duty_date'], 'chore_logs_chore_date_unique');
            $table->index(['duty_date', 'duty_status', 'status']);
            $table->index(['assigned_user_id', 'duty_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chore_logs');
    }
};
