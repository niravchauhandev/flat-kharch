<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chores', function (Blueprint $table) {
            $table->id();
            $table->string('chore_name', 120);
            $table->string('icon', 20)->nullable();
            $table->unsignedTinyInteger('frequency')->default(1)->comment('1: Daily, 2: Weekly');
            $table->decimal('default_fine_amount', 10, 2)->default(50.00);
            $table->unsignedInteger('order_seq')->default(1);
            $table->text('description')->nullable();
            $table->unsignedTinyInteger('status')->default(1)->comment('1: Active, 2: Inactive, 3: Deleted');
            $table->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'frequency', 'order_seq']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chores');
    }
};
