<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quotes', function (Blueprint $table) {
            $table->id();
            $table->string('number')->unique();                  // ORC-2026-0001
            $table->foreignId('client_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('created_by_id')->nullable()->constrained('users')->nullOnDelete();
            // lead que ainda não virou cadastro
            $table->string('lead_name')->nullable();
            $table->string('lead_phone')->nullable();
            $table->string('lead_email')->nullable();

            $table->string('title');
            $table->string('status')->default('rascunho')->index();
            $table->text('purpose')->nullable();                 // jogos, resolução, uso
            $table->text('notes')->nullable();

            $table->unsignedBigInteger('subtotal_cents')->default(0);
            $table->unsignedBigInteger('discount_cents')->default(0);
            $table->unsignedBigInteger('total_cents')->default(0);

            $table->date('valid_until')->nullable();             // preço de GPU muda toda semana
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('responded_at')->nullable();
            $table->foreignId('service_order_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('quote_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quote_id')->constrained()->cascadeOnDelete();
            $table->foreignId('part_id')->nullable()->constrained('parts')->nullOnDelete();
            $table->string('type')->default('peca');
            $table->string('description');
            $table->integer('quantity')->default(1);
            $table->unsignedBigInteger('unit_price_cents')->default(0);
            $table->unsignedBigInteger('unit_cost_cents')->default(0);
            $table->unsignedBigInteger('total_cents')->default(0);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('contracts', function (Blueprint $table) {
            $table->id();
            $table->string('number')->unique();                  // CTR-2026-0001
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('status')->default('ativo');
            $table->string('billing_cycle')->default('mensal');
            $table->unsignedBigInteger('amount_cents')->default(0);
            $table->unsignedTinyInteger('billing_day')->default(1);
            $table->unsignedSmallInteger('included_hours')->nullable();
            $table->unsignedSmallInteger('included_devices')->nullable();
            $table->unsignedSmallInteger('sla_hours')->nullable();
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->boolean('auto_renew')->default(true);
            $table->string('document_path')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['client_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contracts');
        Schema::dropIfExists('quote_items');
        Schema::dropIfExists('quotes');
    }
};
