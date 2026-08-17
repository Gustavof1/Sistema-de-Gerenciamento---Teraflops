<?php

namespace App\Filament\Resources\Clients;

use App\Filament\Resources\Clients\Pages;
use App\Models\Client;
use App\Models\Equipment;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class ClientResource extends Resource
{
    protected static ?string $model = Client::class;

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-users';
    protected static ?string $navigationLabel  = 'Clientes';
    protected static ?string $modelLabel       = 'cliente';
    protected static ?string $pluralModelLabel = 'clientes';
    protected static ?string $navigationGroup  = 'Cadastros';
    protected static ?int    $navigationSort   = 1;
    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Dados principais')
                ->columns(2)
                ->schema([
                    Select::make('type')
                        ->label('Tipo')
                        ->options(Client::TYPES)
                        ->default('pf')
                        ->required()
                        ->live(),

                    TextInput::make('name')
                        ->label(fn (callable $get) => $get('type') === 'pj' ? 'Razão social' : 'Nome completo')
                        ->required()
                        ->maxLength(255),

                    TextInput::make('trade_name')
                        ->label('Nome fantasia')
                        ->visible(fn (callable $get) => $get('type') === 'pj'),

                    TextInput::make('document')
                        ->label(fn (callable $get) => $get('type') === 'pj' ? 'CNPJ' : 'CPF')
                        ->helperText('Só números.')
                        ->unique(ignoreRecord: true)
                        ->maxLength(18),

                    TextInput::make('state_registration')
                        ->label('Inscrição estadual')
                        ->visible(fn (callable $get) => $get('type') === 'pj'),

                    TextInput::make('phone')->label('Telefone')->tel(),
                    TextInput::make('whatsapp')->label('WhatsApp')->tel(),
                    TextInput::make('email')->label('E-mail')->email(),
                ]),

            Section::make('Endereço')
                ->columns(3)
                ->collapsed()
                ->schema([
                    TextInput::make('zip_code')->label('CEP'),
                    TextInput::make('street')->label('Logradouro')->columnSpan(2),
                    TextInput::make('number')->label('Número'),
                    TextInput::make('complement')->label('Complemento'),
                    TextInput::make('district')->label('Bairro'),
                    TextInput::make('city')->label('Cidade')->default('Belo Horizonte'),
                    TextInput::make('state')->label('UF')->default('MG')->maxLength(2),
                ]),

            Section::make('Equipamentos')
                ->description('O histórico de serviços fica ligado a cada máquina.')
                ->collapsed()
                ->schema([
                    Repeater::make('equipments')
                        ->relationship()
                        ->label('')
                        ->addActionLabel('Adicionar equipamento')
                        ->columns(4)
                        ->defaultItems(0)
                        ->itemLabel(fn (array $state) => trim(($state['brand'] ?? '') . ' ' . ($state['model'] ?? '')) ?: 'Novo equipamento')
                        ->collapsed()
                        ->schema([
                            Select::make('type')
                                ->label('Tipo')
                                ->options(Equipment::TYPES)
                                ->default('desktop')
                                ->required(),
                            TextInput::make('brand')->label('Marca'),
                            TextInput::make('model')->label('Modelo'),
                            TextInput::make('serial_number')->label('Nº de série'),
                            Textarea::make('specs')
                                ->label('Configuração')
                                ->rows(2)
                                ->columnSpanFull(),
                            Textarea::make('condition_notes')
                                ->label('Avarias na entrada')
                                ->helperText('Descreva riscos, trincas e amassados. Protege os dois lados.')
                                ->rows(2)
                                ->columnSpanFull(),
                        ]),
                ]),

            Section::make('Outros')
                ->columns(2)
                ->collapsed()
                ->schema([
                    TextInput::make('source')
                        ->label('Como nos conheceu')
                        ->datalist(['Google', 'Site', 'Instagram', 'Indicação', 'Passou em frente', 'Cliente antigo']),
                    Toggle::make('is_active')->label('Ativo')->default(true),
                    Textarea::make('notes')->label('Observações')->rows(3)->columnSpanFull(),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')
                    ->label('Nome')
                    ->searchable()
                    ->sortable()
                    ->weight('bold')
                    ->description(fn (Client $r) => $r->trade_name),

                TextColumn::make('type')
                    ->label('Tipo')
                    ->badge()
                    ->formatStateUsing(fn ($state) => Client::TYPES[$state] ?? $state)
                    ->color(fn ($state) => $state === 'pj' ? 'info' : 'gray'),

                TextColumn::make('document_formatted')->label('CPF/CNPJ')->searchable(query: fn ($query, $search) => $query->where('document', 'like', "%{$search}%")),
                TextColumn::make('phone')->label('Telefone')->searchable(),
                TextColumn::make('district')->label('Bairro')->searchable()->toggleable(),

                TextColumn::make('service_orders_count')
                    ->label('OS')
                    ->counts('serviceOrders')
                    ->alignCenter()
                    ->badge(),

                TextColumn::make('created_at')
                    ->label('Cadastro')
                    ->date('d/m/Y')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('type')->label('Tipo')->options(Client::TYPES),
                SelectFilter::make('district')
                    ->label('Bairro')
                    ->options(fn () => Client::whereNotNull('district')
                        ->distinct()
                        ->orderBy('district')
                        ->pluck('district', 'district')
                        ->all()),
            ])
            ->recordActions([EditAction::make()])
            ->toolbarActions([
                BulkActionGroup::make([DeleteBulkAction::make()]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index'  => Pages\ListClients::route('/'),
            'create' => Pages\CreateClient::route('/criar'),
            'edit'   => Pages\EditClient::route('/{record}/editar'),
        ];
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'trade_name', 'document', 'phone', 'email'];
    }
}
