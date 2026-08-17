<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\ServiceOrders\ServiceOrderResource;
use App\Models\ServiceOrder;
use App\Support\Money;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;

/** O que precisa de atenção hoje: atrasadas primeiro, depois as do dia. */
class LateServiceOrders extends TableWidget
{
    protected static ?int $sort = 2;
    protected int | string | array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        return $table
            ->heading('Precisa de atenção')
            ->emptyStateHeading('Nenhuma OS atrasada ou vencendo hoje')
            ->query(
                ServiceOrder::query()
                    ->with(['client', 'technician'])
                    ->whereIn('status', ServiceOrder::OPEN_STATUSES)
                    ->whereNotNull('promised_at')
                    ->where('promised_at', '<=', now()->endOfDay())
                    ->orderBy('promised_at')
            )
            ->columns([
                TextColumn::make('number')->label('OS')->weight('bold'),
                TextColumn::make('client.name')->label('Cliente')->limit(26),
                TextColumn::make('status')
                    ->label('Status')->badge()
                    ->formatStateUsing(fn ($state) => ServiceOrder::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => ServiceOrder::STATUS_COLORS[$state] ?? 'gray'),
                TextColumn::make('technician.name')->label('Técnico')->placeholder('sem técnico'),
                TextColumn::make('promised_at')
                    ->label('Prazo')
                    ->dateTime('d/m H:i')
                    ->color(fn ($record) => $record->isLate() ? 'danger' : 'warning')
                    ->description(fn ($record) => $record->isLate()
                        ? 'atrasada ' . $record->promised_at->diffForHumans(null, true)
                        : 'vence hoje'),
                TextColumn::make('total_cents')
                    ->label('Total')
                    ->formatStateUsing(fn ($state) => Money::brl((int) $state))
                    ->alignEnd(),
            ])
            ->recordUrl(fn (ServiceOrder $record) => ServiceOrderResource::getUrl('view', ['record' => $record]))
            ->paginated([5, 10, 25]);
    }
}
