<?php

namespace App\Filament\Resources\Parts;

use App\Filament\Resources\Parts\Pages;
use App\Models\Part;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class PartResource extends Resource
{
    protected static ?string $model = Part::class;

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-cpu-chip';
    protected static ?string $navigationLabel  = 'Estoque';
    protected static ?string $modelLabel       = 'peça';
    protected static ?string $pluralModelLabel = 'peças';
    protected static ?string $navigationGroup  = 'Operação';
    protected static ?int    $navigationSort   = 3;
    protected static ?string $recordTitleAttribute = 'name';

    /** Alerta de reposição direto na navegação. */
    public static function getNavigationBadge(): ?string
    {
        $low = static::getModel()::lowStock()->count();

        return $low > 0 ? (string) $low : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Identificação')
                ->columns(2)
                ->schema([
                    TextInput::make('name')->label('Nome da peça')->required()->columnSpanFull(),
                    TextInput::make('sku')->label('Código interno (SKU)')->unique(ignoreRecord: true),
                    TextInput::make('barcode')->label('Código de barras'),
                    Select::make('category_id')
                        ->label('Categoria')
                        ->relationship('category', 'name')
                        ->searchable()
                        ->preload()
                        ->createOptionForm([TextInput::make('name')->label('Nome')->required()]),
                    Select::make('supplier_id')
                        ->label('Fornecedor')
                        ->relationship('supplier', 'name')
                        ->searchable()
                        ->preload(),
                    TextInput::make('brand')->label('Marca'),
                    TextInput::make('model')->label('Modelo'),
                    Textarea::make('description')->label('Descrição')->rows(2)->columnSpanFull(),
                ]),

            Section::make('Valores')
                ->columns(3)
                ->schema([
                    TextInput::make('cost_cents')
                        ->label('Custo de compra')
                        ->numeric()->prefix('R$')->default(0)
                        ->formatStateUsing(fn ($state) => Money::toDecimal((int) $state))
                        ->dehydrateStateUsing(fn ($state) => Money::toCents($state)),

                    TextInput::make('price_cents')
                        ->label('Preço de venda')
                        ->numeric()->prefix('R$')->default(0)
                        ->formatStateUsing(fn ($state) => Money::toDecimal((int) $state))
                        ->dehydrateStateUsing(fn ($state) => Money::toCents($state)),

                    TextInput::make('warranty_months')
                        ->label('Garantia (meses)')->numeric()->default(12),
                ]),

            Section::make('Estoque')
                ->columns(4)
                ->schema([
                    TextInput::make('stock_qty')
                        ->label('Saldo atual')
                        ->numeric()
                        ->default(0)
                        ->disabled(fn (?Part $record) => $record !== null)
                        ->helperText(fn (?Part $record) => $record
                            ? 'Use o botão "Movimentar estoque" na listagem — assim fica registrado quem mexeu.'
                            : 'Saldo inicial.'),

                    TextInput::make('min_stock_qty')
                        ->label('Estoque mínimo')->numeric()->default(0)
                        ->helperText('Abaixo disso entra no alerta.'),

                    TextInput::make('location')->label('Localização')->placeholder('Prateleira A3'),
                    TextInput::make('unit')->label('Unidade')->default('un'),
                    Toggle::make('is_active')->label('Ativa')->default(true),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')
                    ->label('Peça')->searchable()->sortable()->weight('bold')
                    ->description(fn (Part $r) => trim("{$r->brand} {$r->model}") ?: null),

                TextColumn::make('sku')->label('SKU')->searchable()->toggleable(),
                TextColumn::make('category.name')->label('Categoria')->badge()->toggleable(),

                TextColumn::make('stock_qty')
                    ->label('Saldo')
                    ->sortable()
                    ->alignCenter()
                    ->badge()
                    ->color(fn (Part $r) => $r->stock_qty <= 0
                        ? 'danger'
                        : ($r->isLowStock() ? 'warning' : 'success'))
                    ->description(fn (Part $r) => 'mín ' . $r->min_stock_qty),

                TextColumn::make('cost_cents')
                    ->label('Custo')
                    ->formatStateUsing(fn ($state) => Money::brl((int) $state))
                    ->alignEnd()->toggleable(),

                TextColumn::make('price_cents')
                    ->label('Venda')
                    ->formatStateUsing(fn ($state) => Money::brl((int) $state))
                    ->alignEnd()->sortable(),

                TextColumn::make('margin_percent')
                    ->label('Margem')
                    ->formatStateUsing(fn ($state) => $state === null ? '—' : $state . '%')
                    ->color(fn ($state) => $state !== null && $state < 15 ? 'danger' : 'success')
                    ->alignEnd()->toggleable(),

                TextColumn::make('location')->label('Local')->toggleable(),
            ])
            ->filters([
                SelectFilter::make('category_id')->label('Categoria')->relationship('category', 'name'),
                SelectFilter::make('supplier_id')->label('Fornecedor')->relationship('supplier', 'name'),
                Filter::make('baixo_estoque')
                    ->label('Abaixo do mínimo')
                    ->query(fn (Builder $q) => $q->whereColumn('stock_qty', '<=', 'min_stock_qty')),
            ])
            ->recordActions([
                // Toda alteração de saldo passa por aqui, para gerar
                // o movimento correspondente no histórico.
                Action::make('movimentar')
                    ->label('Movimentar')
                    ->icon('heroicon-o-arrows-up-down')
                    ->color('warning')
                    ->schema([
                        Select::make('type')
                            ->label('Tipo de movimento')
                            ->options(\App\Models\StockMovement::TYPES)
                            ->default('entrada')
                            ->required(),
                        TextInput::make('quantity')
                            ->label('Quantidade')
                            ->numeric()->minValue(1)->default(1)->required()
                            ->helperText('No ajuste, informe o saldo real contado.'),
                        TextInput::make('reason')->label('Motivo'),
                        TextInput::make('invoice_number')->label('NF de compra'),
                    ])
                    ->action(function (Part $record, array $data) {
                        try {
                            $record->moveStock(
                                type: $data['type'],
                                quantity: (int) $data['quantity'],
                                reason: $data['reason'] ?? null,
                                invoiceNumber: $data['invoice_number'] ?? null,
                            );

                            Notification::make()
                                ->title('Estoque atualizado')
                                ->body("Novo saldo de \"{$record->name}\": {$record->stock_qty}.")
                                ->success()
                                ->send();
                        } catch (\Throwable $e) {
                            Notification::make()
                                ->title('Não foi possível movimentar')
                                ->body($e->getMessage())
                                ->danger()
                                ->send();
                        }
                    }),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([DeleteBulkAction::make()]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index'  => Pages\ListParts::route('/'),
            'create' => Pages\CreatePart::route('/criar'),
            'edit'   => Pages\EditPart::route('/{record}/editar'),
        ];
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'sku', 'brand', 'model', 'barcode'];
    }
}
