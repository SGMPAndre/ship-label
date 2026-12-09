<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shipments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->index()->constrained()->restrictOnDelete();
            $table->string('easypost_shipment_id')->unique();
            $table->json('from_address');
            $table->json('to_address');
            $table->decimal('weight', 10, 3);
            $table->decimal('length', 10, 3);
            $table->decimal('width', 10, 3);
            $table->decimal('height', 10, 3);
            $table->string('easypost_rate_id');
            $table->string('carrier', 50);
            $table->string('service', 100);
            $table->decimal('rate_amount', 10, 2);
            $table->char('currency', 3);
            $table->unsignedInteger('quote_revision')->default(1);
            $table->string('status', 30)->default('pending');
            $table->timestamp('expires_at');
            $table->timestamp('purchased_at')->nullable();
            $table->timestamp('created_at');
            $table->timestamp('updated_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shipments');
    }
};
