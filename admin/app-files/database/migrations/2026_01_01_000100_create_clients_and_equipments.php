<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clients', function (Blueprint $table) {
            $table->id();
            $table->string('type')->default('pf');          // pf | pj
            $table->string('name')->index();
            $table->string('trade_name')->nullable();
            $table->string('document')->nullable();          // CPF/CNPJ, só dígitos
            $table->string('state_registration')->nullable();
            $table->string('email')->nullable();
            $table->string('phone')->nullable()->index();
            $table->string('whatsapp')->nullable();
            $table->string('zip_code')->nullable();
            $table->string('street')->nullable();
            $table->string('number')->nullable();
            $table->string('complement')->nullable();
            $table->string('district')->nullable();
            $table->string('city')->default('Belo Horizonte');
            $table->string('state', 2)->default('MG');
            $table->string('source')->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['city', 'district']);
        });

        // Índice único parcial: impede CPF/CNPJ duplicado, mas permite
        // vários cadastros sem documento e não conflita com excluídos.
        DB::statement(
            'CREATE UNIQUE INDEX idx_clients_document ON clients(document)
             WHERE document IS NOT NULL AND deleted_at IS NULL'
        );

        Schema::create('equipments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->string('type')->default('desktop');
            $table->string('brand')->nullable();
            $table->string('model')->nullable();
            $table->string('serial_number')->nullable()->index();
            $table->text('specs')->nullable();
            $table->text('accessories')->nullable();
            $table->text('condition_notes')->nullable();   // avarias na entrada
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('equipments');
        Schema::dropIfExists('clients');
    }
};
