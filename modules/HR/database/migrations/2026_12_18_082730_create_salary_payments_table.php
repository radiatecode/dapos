<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('salary_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('cycle', 20);
            $table->string('amount_mode', 20);
            $table->date('period_start');
            $table->date('period_end');
            $table->unsignedSmallInteger('period_year')->nullable();
            $table->unsignedTinyInteger('period_month')->nullable();
            $table->unsignedTinyInteger('period_week')->nullable();
            $table->integer('period_payable_days')->default(0);
            $table->integer('period_deducted_days')->default(0);
            $table->decimal('amount', 15, 4);
            $table->decimal('payable_amount', 15, 4)->default(0);
            $table->date('paid_on');
            $table->text('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['tenant_id', 'user_id', 'period_start', 'period_end'], 'salary_payments_period_unique');
            $table->index(['tenant_id', 'paid_on'], 'salary_payments_paid_on_index');
            $table->index(['tenant_id', 'user_id', 'period_start'], 'salary_payments_user_period_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('salary_payments');
    }
};
