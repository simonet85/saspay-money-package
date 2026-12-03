<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Prevents a duplicate run when the migration is both published and
        // loaded from the package.
        if (Schema::hasTable('saspay_transactions')) {
            return;
        }

        Schema::create('saspay_transactions', function (Blueprint $table) {
            $table->id();

            $table->string('provider_id', 64)->unique();
            $table->string('kind', 16)->index();
            $table->string('status', 20)->index();
            $table->string('provider_status', 40)->nullable();

            $table->decimal('amount', 20, 4)->default(0);
            $table->decimal('fee', 20, 4)->nullable();
            $table->string('currency', 3);
            $table->string('country', 2)->nullable();
            $table->string('method', 64)->nullable();

            $table->string('customer_name')->nullable();
            $table->string('customer_email')->nullable();
            $table->string('customer_phone', 32)->nullable();
            $table->string('description')->nullable();
            $table->text('checkout_url')->nullable();

            $table->json('metadata')->nullable();
            $table->json('payload')->nullable();
            $table->json('response')->nullable();

            $table->string('idempotency_key', 128)->nullable()->unique();

            $table->string('error_code', 64)->nullable();
            $table->text('error_message')->nullable();

            $table->boolean('requires_verification')->default(false)->index();
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->timestamp('last_checked_at')->nullable();

            $table->nullableMorphs('payable');

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('saspay_transactions');
    }
};
