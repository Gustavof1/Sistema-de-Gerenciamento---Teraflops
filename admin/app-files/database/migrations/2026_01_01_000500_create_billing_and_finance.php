<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->string('number')->unique();                  // FAT-2026-0001, controle interno
            $table->string('nfe_number')->nullable();            // NFS-e/NF-e emitida
            $table->string('nfe_key')->nullable();
            $table->string('nfe_url')->nullable();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->foreignId('service_order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('quote_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('contract_id')->nullable()->constrained()->nullOnDelete();

            $table->string('status')->default('aberta');
            $table->text('description')->nullable();
            $table->unsignedBigInteger('subtotal_cents')->default(0);
            $table->unsignedBigInteger('discount_cents')->default(0);
            $table->unsignedBigInteger('total_cents')->default(0);
            $table->unsignedBigInteger('paid_cents')->default(0);

            $table->date('issued_on')->nullable();
            $table->date('due_on')->nullable();
            $table->date('paid_on')->nullable();
            $table->unsignedTinyInteger('installments')->default(1);
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'due_on']);
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('amount_cents');
            $table->string('method');                            // pix|dinheiro|debito|credito|...
            $table->unsignedTinyInteger('installment_no')->default(1);
            $table->unsignedBigInteger('fee_cents')->default(0);  // taxa da maquininha
            $table->timestamp('paid_at')->index();
            $table->string('reference')->nullable();             // NSU / id da transação
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('finance_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('kind');                              // receita | despesa
            $table->string('slug')->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('finance_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->nullable()->constrained('finance_categories')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind');                              // receita | despesa
            $table->string('status')->default('previsto');
            $table->string('description');
            $table->unsignedBigInteger('amount_cents');
            $table->date('due_on');
            $table->date('paid_on')->nullable();
            $table->string('method')->nullable();
            $table->foreignId('client_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('is_recurring')->default(false);
            $table->string('recurrence')->nullable();            // aluguel, internet, salários
            $table->foreignId('parent_entry_id')->nullable()->constrained('finance_entries')->nullOnDelete();
            $table->string('attachment_path')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['due_on', 'status']);
            $table->index(['kind', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('finance_entries');
        Schema::dropIfExists('finance_categories');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('invoices');
    }
};
