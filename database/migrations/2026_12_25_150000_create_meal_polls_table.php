<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('meal_polls')) {
            Schema::create('meal_polls', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id');
                $table->date('poll_date');
                $table->unsignedTinyInteger('meal_type')->comment('1: Lunch, 2: Dinner');
                $table->unsignedTinyInteger('meal_status')->default(1)->comment('1: Eating, 2: Out / Skipping, 3: Fasting');
                $table->unsignedTinyInteger('lock_status')->default(1)->comment('1: Open, 2: Locked');
                $table->timestamp('locked_at')->nullable();
                $table->unsignedBigInteger('locked_by')->nullable();
                $table->unsignedTinyInteger('override_flag')->default(1)->comment('1: Normal, 2: Admin Override');
                $table->string('notes', 255)->nullable();
                $table->unsignedTinyInteger('status')->default(1)->comment('1: Active, 2: Inactive, 3: Deleted');
                $table->unsignedBigInteger('added_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();

                $table->foreign('user_id')->references('id')->on('users')->restrictOnDelete();
                $table->foreign('locked_by')->references('id')->on('users')->nullOnDelete();
                $table->foreign('added_by')->references('id')->on('users')->nullOnDelete();
                $table->foreign('updated_by')->references('id')->on('users')->nullOnDelete();

                $table->unique(['user_id', 'poll_date', 'meal_type'], 'meal_polls_user_date_type_unique');
                $table->index(['poll_date', 'meal_type', 'status'], 'meal_polls_date_type_status_index');
                $table->index(['lock_status', 'status'], 'meal_polls_lock_status_index');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('meal_polls');
    }
};
