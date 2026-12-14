<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Create the shared idempotency registry using only dictionary-approved fields and indexes.
     * ينشئ سجل منع التكرار المشترك بالأعمدة والفهارس المعتمدة في قاموس البيانات فقط.
     */
    public function up(): void
    {
        Schema::create('idempotency_keys', function (Blueprint $table): void {
            $table->id();
            $table->string('scope_type', 50);
            $table->unsignedBigInteger('scope_id');
            $table->string('operation', 100);
            $table->string('key', 100);
            $table->char('request_hash', 64);
            $table->string('status', 20);
            $table->unsignedSmallInteger('response_code')->nullable();
            $table->json('response_json')->nullable();
            $table->dateTime('expires_at', 6);
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);

            $table->unique(
                ['scope_type', 'scope_id', 'operation', 'key'],
                'idempotency_scope_operation_key_unique',
            );
            $table->index('expires_at', 'idempotency_expires_at_index');
            $table->index(['status', 'created_at'], 'idempotency_status_created_index');
        });
    }

    /**
     * Preserve idempotency history unless an explicit retention and rollback plan is approved.
     * يحافظ على سجل منع التكرار ما لم تعتمد خطة صريحة للاحتفاظ والتراجع.
     */
    public function down(): void
    {
        throw new LogicException('Dropping idempotency_keys requires an approved retention plan.');
    }
};
