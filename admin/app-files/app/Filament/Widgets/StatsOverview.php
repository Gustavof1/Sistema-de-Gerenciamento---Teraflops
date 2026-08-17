<?php

namespace App\Filament\Widgets;

use App\Models\FinanceEntry;
use App\Models\Part;
use App\Models\ServiceOrder;
use App\Support\Money;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class StatsOverview extends StatsOverviewWidget
{
    protected ?string $pollingInterval = null;   // 1 vCPU: não fica repolling à toa
    protected static ?int $sort = 1;

    protected function getStats(): array
    {
        $open = ServiceOrder::whereIn('status', ServiceOrder::OPEN_STATUSES)->count();

        $late = ServiceOrder::whereIn('status', ServiceOrder::OPEN_STATUSES)
            ->whereNotNull('promised_at')
            ->where('promised_at', '<', now())
            ->count();

        $ready = ServiceOrder::where('status', 'pronta')->count();

        $monthRevenue = (int) FinanceEntry::where('kind', 'receita')
            ->where('status', 'pago')
            ->whereBetween('paid_on', [now()->startOfMonth(), now()->endOfMonth()])
            ->sum('amount_cents');

        $monthExpense = (int) FinanceEntry::where('kind', 'despesa')
            ->where('status', 'pago')
            ->whereBetween('paid_on', [now()->startOfMonth(), now()->endOfMonth()])
            ->sum('amount_cents');

        $lowStock = Part::lowStock()->count();

        return [
            Stat::make('OS em aberto', $open)
                ->description($late > 0 ? "{$late} com prazo estourado" : 'Nenhuma atrasada')
                ->descriptionIcon($late > 0 ? 'heroicon-m-exclamation-triangle' : 'heroicon-m-check-circle')
                ->color($late > 0 ? 'danger' : 'success'),

            Stat::make('Prontas para retirada', $ready)
                ->description('Avisar o cliente')
                ->descriptionIcon('heroicon-m-bell-alert')
                ->color($ready > 0 ? 'warning' : 'gray'),

            Stat::make('Recebido no mês', Money::brl($monthRevenue))
                ->description('Despesas: ' . Money::brl($monthExpense))
                ->descriptionIcon('heroicon-m-banknotes')
                ->color($monthRevenue > $monthExpense ? 'success' : 'danger'),

            Stat::make('Peças a repor', $lowStock)
                ->description('Abaixo do estoque mínimo')
                ->descriptionIcon('heroicon-m-cube')
                ->color($lowStock > 0 ? 'warning' : 'gray'),
        ];
    }
}
