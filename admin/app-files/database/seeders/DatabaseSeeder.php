<?php

namespace Database\Seeders;

use App\Models\FinanceCategory;
use App\Models\PartCategory;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // --- Conta inicial de administrador ---
        // A senha vem do .env e é obrigatória: nada de senha padrão
        // publicada num repositório.
        $adminPassword = env('ADMIN_INITIAL_PASSWORD');

        if (blank($adminPassword)) {
            $this->command->error('Defina ADMIN_INITIAL_PASSWORD no .env antes de rodar o seed.');
            return;
        }

        User::firstOrCreate(
            ['email' => env('ADMIN_EMAIL', 'admin@teraflops.com.br')],
            [
                'name'      => env('ADMIN_NAME', 'Administrador'),
                'password'  => $adminPassword,   // o cast 'hashed' faz o hash
                'role'      => 'admin',
                'is_active' => true,
            ]
        );

        // --- Categorias de peças ---
        $categorias = [
            'Processador', 'Placa-mãe', 'Memória RAM', 'Placa de vídeo',
            'SSD', 'HD', 'Fonte', 'Gabinete', 'Cooler / Water cooler',
            'Fonte de notebook', 'Tela de notebook', 'Teclado de notebook',
            'Bateria', 'Cabo / Adaptador', 'Pasta térmica / Insumos',
            'Periférico', 'Rede', 'Outros',
        ];
        foreach ($categorias as $i => $nome) {
            PartCategory::firstOrCreate(['name' => $nome], ['sort_order' => $i]);
        }

        // --- Plano de contas ---
        $receitas = ['Serviços', 'Venda de peças', 'Montagem de PC', 'Contrato mensal', 'Outras receitas'];
        $despesas = [
            'Compra de peças', 'Aluguel', 'Energia', 'Internet e telefonia',
            'Salários e pró-labore', 'Impostos', 'Ferramentas e equipamentos',
            'Marketing', 'Transporte', 'Taxas de cartão', 'Outras despesas',
        ];
        foreach ($receitas as $n) {
            FinanceCategory::firstOrCreate(['slug' => \Illuminate\Support\Str::slug("receita-{$n}")],
                ['name' => $n, 'kind' => 'receita']);
        }
        foreach ($despesas as $n) {
            FinanceCategory::firstOrCreate(['slug' => \Illuminate\Support\Str::slug("despesa-{$n}")],
                ['name' => $n, 'kind' => 'despesa']);
        }

        // --- Dados da empresa (saem nos documentos) ---
        $config = [
            'empresa.nome'      => 'TeraFlops',
            'empresa.cnpj'      => '',
            'empresa.telefone'  => '',
            'empresa.whatsapp'  => '',
            'empresa.email'     => 'contato@teraflops.com.br',
            'empresa.endereco'  => '',
            'empresa.cidade'    => 'Belo Horizonte',
            'empresa.uf'        => 'MG',
            'os.garantia_dias'  => '90',
            'os.prazo_padrao_dias' => '3',
        ];
        foreach ($config as $k => $v) {
            Setting::firstOrCreate(['key' => $k], ['value' => $v, 'group_name' => 'empresa']);
        }

        $this->command->info('Seed concluído: admin, categorias de peças e plano de contas criados.');
    }
}
