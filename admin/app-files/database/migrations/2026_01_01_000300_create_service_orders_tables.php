<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_orders', function (Blueprint $table) {
            $table->id();
            $table->string('number')->unique();                 // OS-2026-0001
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->foreignId('equipment_id')->nullable()->constrained('equipments')->nullOnDelete();
            $table->foreignId('technician_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by_id')->nullable()->constrained('users')->nullOnDelete();

            $table->string('status')->default('aberta')->index();
            $table->string('priority')->default('normal');
            $table->string('service_type')->default('manutencao');

            $table->text('reported_problem');                   // na palavra do cliente
            $table->text('diagnosis')->nullable();              // laudo técnico
            $table->text('solution')->nullable();
            $table->text('internal_notes')->nullable();

            $table->unsignedBigInteger('labor_cents')->default(0);
            $table->unsignedBigInteger('parts_cents')->default(0);
            $table->unsignedBigInteger('discount_cents')->default(0);
            $table->unsignedBigInteger('total_cents')->default(0);

            $table->timestamp('received_at')->nullable();
            $table->timestamp('diagnosed_at')->nullable();
            $table->timestamp('quoted_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->string('approved_by')->nullable();
            $table->timestamp('promised_at')->nullable()->index();
            $table->timestamp('finished_at')->nullable();
            $table->timestamp('delivered_at')->nullable();

            $table->unsignedSmallInteger('warranty_days')->default(90);
            $table->date('warranty_until')->nullable();
            $table->boolean('pickup_required')->default(false);
            $table->text('pickup_address')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->index(['technician_id', 'status']);
        });

        Schema::create('service_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('part_id')->nullable()->constrained('parts')->nullOnDelete();
            $table->string('type')->default('peca');            // peca|servico|deslocamento|outro
            $table->string('description');                       // congelado na data da venda
            $table->integer('quantity')->default(1);
            $table->unsignedBigInteger('unit_price_cents')->default(0);
            $table->unsignedBigInteger('unit_cost_cents')->default(0);
            $table->unsignedBigInteger('discount_cents')->default(0);
            $table->unsignedBigInteger('total_cents')->default(0);
            $table->unsignedSmallInteger('warranty_months')->default(0);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('service_order_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type')->default('nota');
            $table->string('from_status')->nullable();
            $table->string('to_status')->nullable();
            $table->text('description');
            $table->boolean('is_visible_to_client')->default(false);
            $table->timestamps();

            $table->index(['service_order_id', 'created_at']);
        });

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('part_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type');                              // entrada|saida|ajuste|devolucao|perda
            $table->integer('quantity');                         // sempre positivo
            $table->unsignedBigInteger('unit_cost_cents')->default(0);
            $table->integer('balance_after');                    // saldo após o movimento
            $table->string('reason')->nullable();
            $table->foreignId('service_order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete();
            $table->string('invoice_number')->nullable();
            $table->timestamps();

            $table->index(['part_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('service_order_events');
        Schema::dropIfExists('service_order_items');
        Schema::dropIfExists('service_orders');
    }
};
