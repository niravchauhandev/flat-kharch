<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('tiffin_orders')) {
            Schema::create('tiffin_orders', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tiffin_plan_id');
                $table->unsignedBigInteger('user_id');
                $table->unsignedTinyInteger('order_status')->default(1)->comment('1: Needed, 2: Skip');
                $table->unsignedTinyInteger('override_flag')->default(1)->comment('1: Normal, 2: Admin Override');
                $table->string('notes', 255)->nullable();
                $table->unsignedTinyInteger('status')->default(1)->comment('1: Active, 2: Inactive, 3: Deleted');
                $table->unsignedBigInteger('added_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();

                $table->foreign('tiffin_plan_id')->references('id')->on('tiffin_plans')->cascadeOnDelete();
                $table->foreign('user_id')->references('id')->on('users')->restrictOnDelete();
                $table->foreign('added_by')->references('id')->on('users')->nullOnDelete();
                $table->foreign('updated_by')->references('id')->on('users')->nullOnDelete();

                $table->unique(['tiffin_plan_id', 'user_id'], 'tiffin_orders_plan_user_unique');
                $table->index(['user_id', 'order_status', 'status'], 'tiffin_orders_user_status_index');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tiffin_orders');
    }
};
