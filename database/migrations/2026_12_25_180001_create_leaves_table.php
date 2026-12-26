<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('leaves')) {
            Schema::create('leaves', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id');
                $table->date('start_date');
                $table->date('end_date');
                $table->string('destination', 150)->nullable();
                $table->string('reason', 255)->nullable();
                $table->unsignedTinyInteger('approval_status')->default(1)->comment('1: Approved, 2: Pending, 3: Rejected');
                $table->unsignedBigInteger('approved_by')->nullable();
                $table->timestamp('approved_at')->nullable();
                $table->unsignedTinyInteger('status')->default(1)->comment('1: Active, 2: Cancelled, 3: Deleted');
                $table->unsignedBigInteger('added_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();

                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
                $table->foreign('approved_by')->references('id')->on('users')->nullOnDelete();
                $table->foreign('added_by')->references('id')->on('users')->nullOnDelete();
                $table->foreign('updated_by')->references('id')->on('users')->nullOnDelete();

                $table->index(['user_id', 'start_date', 'end_date']);
                $table->index(['start_date', 'end_date', 'status', 'approval_status']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('leaves');
    }
};
