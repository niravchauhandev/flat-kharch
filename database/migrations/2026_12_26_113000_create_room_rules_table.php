<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('room_rules', function (Blueprint $table) {
            $table->id();
            $table->string('title', 150);
            $table->text('description');
            $table->unsignedInteger('display_order')->default(1)->comment('Display sequence starting from 1');
            $table->unsignedTinyInteger('approval_status')->default(1)->comment('1 = Pending, 2 = Accepted, 3 = Rejected');
            $table->foreignId('suggested_by')->constrained('users')->cascadeOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('rejection_reason', 255)->nullable();
            $table->unsignedTinyInteger('status')->default(1)->comment('1 = Active, 2 = Inactive, 3 = Deleted');
            $table->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'approval_status']);
            $table->index(['suggested_by', 'approval_status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('room_rules');
    }
};
