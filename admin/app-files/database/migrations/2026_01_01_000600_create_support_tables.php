<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('appointments', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('type')->default('atendimento');      // coleta|entrega|visita|...
            $table->string('status')->default('agendado');
            $table->foreignId('client_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('service_order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('starts_at')->index();
            $table->timestamp('ends_at')->nullable();
            $table->text('address')->nullable();
            $table->text('description')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['user_id', 'starts_at']);
        });

        Schema::create('attachments', function (Blueprint $table) {
            $table->id();
            $table->string('attachable_type');                   // service_order|client|part...
            $table->unsignedBigInteger('attachable_id');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('filename');
            $table->string('path');
            $table->string('mime_type')->nullable();
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->string('description')->nullable();
            $table->timestamps();

            $table->index(['attachable_type', 'attachable_id']);
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->string('type')->default('string');
            $table->string('group_name')->default('geral');
            $table->timestamps();
        });

        Schema::create('activity_log', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action');                            // created|updated|deleted|login
            $table->string('subject_type')->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->text('description')->nullable();
            $table->text('changes_json')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['user_id', 'created_at']);
            $table->index(['subject_type', 'subject_id']);
        });

        // --- Views de apoio aos relatórios ---
        DB::statement("
            CREATE VIEW v_low_stock AS
            SELECT p.id, p.sku, p.name, p.stock_qty, p.min_stock_qty,
                   (p.min_stock_qty - p.stock_qty) AS missing_qty,
                   s.name AS supplier_name
            FROM parts p
            LEFT JOIN suppliers s ON s.id = p.supplier_id
            WHERE p.is_active = 1 AND p.deleted_at IS NULL
              AND p.stock_qty <= p.min_stock_qty
        ");

        DB::statement("
            CREATE VIEW v_service_order_margin AS
            SELECT so.id, so.number, so.status, so.total_cents,
                   COALESCE(SUM(i.unit_cost_cents * i.quantity), 0) AS cost_cents,
                   so.total_cents - COALESCE(SUM(i.unit_cost_cents * i.quantity), 0) AS margin_cents,
                   so.delivered_at
            FROM service_orders so
            LEFT JOIN service_order_items i ON i.service_order_id = so.id
            WHERE so.deleted_at IS NULL
            GROUP BY so.id
        ");
    }

    public function down(): void
    {
        DB::statement('DROP VIEW IF EXISTS v_service_order_margin');
        DB::statement('DROP VIEW IF EXISTS v_low_stock');
        Schema::dropIfExists('activity_log');
        Schema::dropIfExists('settings');
        Schema::dropIfExists('attachments');
        Schema::dropIfExists('appointments');
    }
};
