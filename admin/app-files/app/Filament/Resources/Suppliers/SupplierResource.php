<?php

namespace App\Filament\Resources\Suppliers;

use App\Filament\Resources\Suppliers\Pages;
use App\Models\Supplier;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class SupplierResource extends Resource
{
    protected static ?string $model = Supplier::class;

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-truck';
    protected static ?string $navigationLabel  = 'Fornecedores';
    protected static ?string $modelLabel       = 'fornecedor';
    protected static ?string $pluralModelLabel = 'fornecedores';
    protected static ?string $navigationGroup  = 'Cadastros';
    protected static ?int    $navigationSort   = 2;
    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(2)->schema([
                TextInput::make('name')->label('Nome')->required()->columnSpanFull(),
                TextInput::make('document')->label('CNPJ'),
                TextInput::make('contact_name')->label('Contato'),
                TextInput::make('phone')->label('Telefone')->tel(),
                TextInput::make('email')->label('E-mail')->email(),
                TextInput::make('website')->label('Site')->url(),
                TextInput::make('lead_time_days')
                    ->label('Prazo médio de entrega (dias)')
                    ->numeric()
                    ->helperText('Ajuda a decidir quando repor o estoque.'),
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
                TextColumn::make('name')->label('Nome')->searchable()->sortable()->weight('bold'),
                TextColumn::make('contact_name')->label('Contato')->searchable(),
                TextColumn::make('phone')->label('Telefone'),
                TextColumn::make('lead_time_days')->label('Prazo')->suffix(' dias')->alignCenter(),
                TextColumn::make('parts_count')->label('Peças')->counts('parts')->badge()->alignCenter(),
            ])
            ->recordActions([EditAction::make()])
            ->toolbarActions([BulkActionGroup::make([DeleteBulkAction::make()])]);
    }

    public static function getPages(): array
    {
        return [
            'index'  => Pages\ListSuppliers::route('/'),
            'create' => Pages\CreateSupplier::route('/criar'),
            'edit'   => Pages\EditSupplier::route('/{record}/editar'),
        ];
    }
}
