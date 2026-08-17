<?php

namespace App\Filament\Resources\ServiceOrders;

use App\Filament\Resources\ServiceOrders\Pages;
use App\Models\Client;
use App\Models\Equipment;
use App\Models\Part;
use App\Models\ServiceOrder;
use App\Models\User;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ServiceOrderResource extends Resource
{
    protected static ?string $model = ServiceOrder::class;

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-wrench-screwdriver';
    protected static ?string $navigationLabel   = 'Ordens de serviço';
    protected static ?string $modelLabel        = 'ordem de serviço';
    protected static ?string $pluralModelLabel  = 'ordens de serviço';
    protected static ?string $navigationGroup   = 'Operação';
    protected static ?int    $navigationSort    = 1;
    protected static ?string $recordTitleAttribute = 'number';

    /** Contador de OS abertas na navegação. */
    public static function getNavigationBadge(): ?string
    {
        $open = static::getModel()::whereIn('status', ServiceOrder::OPEN_STATUSES)->count();

        return $open > 0 ? (string) $open : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        $late = static::getModel()::whereIn('status', ServiceOrder::OPEN_STATUSES)
            ->whereNotNull('promised_at')
            ->where('promised_at', '<', now())
            ->count();

        return $late > 0 ? 'danger' : 'primary';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Cliente e equipamento')
                ->columns(2)
                ->schema([
                    Select::make('client_id')
                        ->label('Cliente')
                        ->relationship('client', 'name')
                        ->searchable()
                        ->preload()
                        ->required()
                        ->live()
                        ->createOptionForm([
                            TextInput::make('name')->label('Nome')->required(),
                            TextInput::make('phone')->label('Telefone')->tel(),
                            TextInput::make('document')->label('CPF/CNPJ'),
                        ]),

                    Select::make('equipment_id')
                        ->label('Equipamento')
                        ->options(fn (callable $get) => $get('client_id')
                            ? Equipment::where('client_id', $get('client_id'))
                                ->get()
                                ->mapWithKeys(fn ($e) => [$e->id => $e->label . ' — ' . ($e->serial_number ?: 's/ série')])
                                ->all()
                            : [])
                        ->searchable()
                        ->helperText('Cadastre o equipamento na ficha do cliente para aparecer aqui.'),

                    Select::make('service_type')
                        ->label('Tipo de serviço')
                        ->options(ServiceOrder::SERVICE_TYPES)
                        ->default('manutencao')
                        ->required(),

                    Select::make('technician_id')
                        ->label('Técnico responsável')
                        ->options(User::where('is_active', true)->pluck('name', 'id'))
                        ->searchable(),
                ]),

            Section::make('Problema e diagnóstico')
                ->schema([
                    Textarea::make('reported_problem')
                        ->label('Problema relatado pelo cliente')
                        ->required()
                        ->rows(3)
                        ->columnSpanFull(),

                    Textarea::make('diagnosis')
                        ->label('Laudo técnico')
                        ->rows(3)
                        ->columnSpanFull(),

                    Textarea::make('solution')
                        ->label('Solução aplicada')
                        ->rows(3)
                        ->columnSpanFull(),

                    Textarea::make('internal_notes')
                        ->label('Observações internas')
                        ->helperText('Não aparece em nenhum documento entregue ao cliente.')
                        ->rows(2)
                        ->columnSpanFull(),
                ]),

            Section::make('Peças e serviços')
                ->schema([
                    Repeater::make('items')
                        ->relationship()
                        ->label('')
                        ->addActionLabel('Adicionar item')
                        ->columns(5)
                        ->defaultItems(0)
                        ->schema([
                            Select::make('type')
                                ->label('Tipo')
                                ->options(\App\Models\ServiceOrderItem::TYPES)
                                ->default('peca')
                                ->required()
                                ->live(),

                            Select::make('part_id')
                                ->label('Peça do estoque')
                                ->options(fn () => Part::where('is_active', true)
                                    ->orderBy('name')
                                    ->pluck('name', 'id'))
                                ->searchable()
                                ->visible(fn (callable $get) => $get('type') === 'peca')
                                ->live()
                                // Puxa nome, preço e custo da peça escolhida.
                                ->afterStateUpdated(function ($state, callable $set) {
                                    if (! $state) {
                                        return;
                                    }
                                    $part = Part::find($state);
                                    if ($part) {
                                        $set('description', $part->name);
                                        $set('unit_price_cents', Money::toDecimal($part->price_cents));
                                        $set('unit_cost_cents', Money::toDecimal($part->cost_cents));
                                    }
                                }),

                            TextInput::make('description')
                                ->label('Descrição')
                                ->required()
                                ->columnSpan(fn (callable $get) => $get('type') === 'peca' ? 1 : 2),

                            TextInput::make('quantity')
                                ->label('Qtd')
                                ->numeric()
                                ->default(1)
                                ->minValue(1)
                                ->required(),

                            TextInput::make('unit_price_cents')
                                ->label('Preço un.')
                                ->numeric()
                                ->prefix('R$')
                                ->required()
                                ->formatStateUsing(fn ($state) => Money::toDecimal((int) $state))
                                ->dehydrateStateUsing(fn ($state) => Money::toCents($state)),

                            TextInput::make('unit_cost_cents')
                                ->label('Custo un.')
                                ->numeric()
                                ->prefix('R$')
                                ->helperText('Usado só no relatório de margem.')
                                ->formatStateUsing(fn ($state) => Money::toDecimal((int) $state))
                                ->dehydrateStateUsing(fn ($state) => Money::toCents($state)),
                        ]),
                ]),

            Grid::make(2)->schema([
                Section::make('Situação e prazos')
                    ->schema([
                        Select::make('status')
                            ->label('Status')
                            ->options(ServiceOrder::STATUSES)
                            ->default('aberta')
                            ->required(),

                        Select::make('priority')
                            ->label('Prioridade')
                            ->options(ServiceOrder::PRIORITIES)
                            ->default('normal')
                            ->required(),

                        DateTimePicker::make('promised_at')
                            ->label('Prazo prometido')
                            ->seconds(false)
                            ->displayFormat('d/m/Y H:i'),

                        TextInput::make('warranty_days')
                            ->label('Garantia (dias)')
                            ->numeric()
                            ->default(90)
                            ->helperText('90 dias é o mínimo do CDC para mão de obra.'),

                        Toggle::make('pickup_required')
                            ->label('Leva e traz')
                            ->live(),

                        Textarea::make('pickup_address')
                            ->label('Endereço de coleta')
                            ->rows(2)
                            ->visible(fn (callable $get) => (bool) $get('pickup_required')),
                    ]),

                Section::make('Valores')
                    ->schema([
                        TextInput::make('discount_cents')
                            ->label('Desconto')
                            ->numeric()
                            ->prefix('R$')
                            ->default(0)
                            ->formatStateUsing(fn ($state) => Money::toDecimal((int) $state))
                            ->dehydrateStateUsing(fn ($state) => Money::toCents($state)),

                        TextInput::make('total_cents')
                            ->label('Total da OS')
                            ->prefix('R$')
                            ->disabled()
                            ->dehydrated(false)
                            ->helperText('Calculado a partir dos itens ao salvar.')
                            ->formatStateUsing(fn ($state) => Money::toDecimal((int) $state)),
                    ]),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('number')
                    ->label('OS')
                    ->searchable()
                    ->sortable()
                    ->weight('bold')
                    ->copyable(),

                TextColumn::make('client.name')
                    ->label('Cliente')
                    ->searchable()
                    ->sortable()
                    ->limit(28),

                TextColumn::make('equipment.label')
                    ->label('Equipamento')
                    ->limit(24)
                    ->toggleable(),

                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn ($state) => ServiceOrder::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => ServiceOrder::STATUS_COLORS[$state] ?? 'gray')
                    ->sortable(),

                TextColumn::make('technician.name')
                    ->label('Técnico')
                    ->limit(18)
                    ->toggleable(),

                TextColumn::make('promised_at')
                    ->label('Prazo')
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    // Prazo estourado em OS aberta fica vermelho.
                    ->color(fn ($record) => $record->isLate() ? 'danger' : null)
                    ->description(fn ($record) => $record->isLate() ? 'Atrasada' : null),

                TextColumn::make('total_cents')
                    ->label('Total')
                    ->formatStateUsing(fn ($state) => Money::brl((int) $state))
                    ->sortable()
                    ->alignEnd(),

                TextColumn::make('created_at')
                    ->label('Entrada')
                    ->date('d/m/Y')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Status')
                    ->options(ServiceOrder::STATUSES)
                    ->multiple(),

                SelectFilter::make('technician_id')
                    ->label('Técnico')
                    ->options(fn () => User::where('is_active', true)->pluck('name', 'id')),

                SelectFilter::make('service_type')
                    ->label('Tipo')
                    ->options(ServiceOrder::SERVICE_TYPES),

                Filter::make('abertas')
                    ->label('Somente em aberto')
                    ->query(fn (Builder $q) => $q->whereIn('status', ServiceOrder::OPEN_STATUSES))
                    ->default(),

                Filter::make('atrasadas')
                    ->label('Somente atrasadas')
                    ->query(fn (Builder $q) => $q
                        ->whereIn('status', ServiceOrder::OPEN_STATUSES)
                        ->whereNotNull('promised_at')
                        ->where('promised_at', '<', now())),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index'  => Pages\ListServiceOrders::route('/'),
            'create' => Pages\CreateServiceOrder::route('/criar'),
            'view'   => Pages\ViewServiceOrder::route('/{record}'),
            'edit'   => Pages\EditServiceOrder::route('/{record}/editar'),
        ];
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['number', 'client.name', 'reported_problem'];
    }
}
