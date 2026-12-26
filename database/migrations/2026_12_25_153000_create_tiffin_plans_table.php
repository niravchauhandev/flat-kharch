<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('tiffin_plans')) {
            Schema::create('tiffin_plans', function (Blueprint $table) {
                $table->id();
                $table->date('plan_date')->unique();
                $table->string('menu_name', 255);
                $table->time('ready_by_time')->default('08:00:00');
                $table->unsignedTinyInteger('needs_soaking')->default(1)->comment('1: No, 2: Yes');
                $table->string('soak_item_name', 150)->nullable();
                $table->unsignedBigInteger('soak_assigned_user_id')->nullable();
                $table->unsignedTinyInteger('soak_status')->default(1)->comment('1: Not Required, 2: Pending, 3: Soaked');
                $table->unsignedBigInteger('soaked_by')->nullable();
                $table->timestamp('soaked_at')->nullable();
                $table->unsignedTinyInteger('lock_status')->default(1)->comment('1: Open, 2: Locked');
                $table->timestamp('locked_at')->nullable();
                $table->unsignedBigInteger('locked_by')->nullable();
                $table->string('notes', 255)->nullable();
                $table->unsignedTinyInteger('status')->default(1)->comment('1: Active, 2: Inactive, 3: Deleted');
                $table->unsignedBigInteger('added_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();

                $table->foreign('soak_assigned_user_id')->references('id')->on('users')->nullOnDelete();
                $table->foreign('soaked_by')->references('id')->on('users')->nullOnDelete();
                $table->foreign('locked_by')->references('id')->on('users')->nullOnDelete();
                $table->foreign('added_by')->references('id')->on('users')->nullOnDelete();
                $table->foreign('updated_by')->references('id')->on('users')->nullOnDelete();

                $table->index(['plan_date', 'status'], 'tiffin_plans_date_status_index');
                $table->index(['soak_status', 'needs_soaking', 'status'], 'tiffin_plans_soak_status_index');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tiffin_plans');
    }
};
