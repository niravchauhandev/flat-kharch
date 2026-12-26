<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('app_notifications')) {
            Schema::create('app_notifications', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id');
                $table->unsignedTinyInteger('notification_type')->default(1)->comment('1: Tiffin Menu Reminder, 2: Kathol Soak Reminder, 3: Urgent Soak Reminder, 4: General');
                $table->string('title', 160);
                $table->string('message', 500);
                $table->string('action_url', 150)->nullable();
                $table->date('reference_date')->nullable();
                $table->unsignedBigInteger('reference_id')->nullable();
                $table->unsignedTinyInteger('read_status')->default(1)->comment('1: Unread, 2: Read');
                $table->timestamp('read_at')->nullable();
                $table->unsignedTinyInteger('status')->default(1)->comment('1: Active, 2: Inactive, 3: Deleted');
                $table->unsignedBigInteger('added_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();

                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
                $table->foreign('added_by')->references('id')->on('users')->nullOnDelete();
                $table->foreign('updated_by')->references('id')->on('users')->nullOnDelete();

                $table->index(['user_id', 'read_status', 'status'], 'app_notifications_user_read_index');
                $table->index(['notification_type', 'reference_date', 'reference_id'], 'app_notifications_ref_index');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('app_notifications');
    }
};
