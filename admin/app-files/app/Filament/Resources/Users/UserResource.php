<?php

namespace App\Filament\Resources\Users;

use App\Filament\Resources\Users\Pages;
use App\Models\User;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-identification';
    protected static ?string $navigationLabel  = 'Colaboradores';
    protected static ?string $modelLabel       = 'colaborador';
    protected static ?string $pluralModelLabel = 'colaboradores';
    protected static ?string $navigationGroup  = 'Sistema';
    protected static ?int    $navigationSort   = 1;
    protected static ?string $recordTitleAttribute = 'name';

    /** Só admin e gerente administram contas. */
    public static function canAccess(): bool
    {
        return auth()->user()?->isAdmin() ?? false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(2)->schema([
                TextInput::make('name')->label('Nome')->required(),
                TextInput::make('email')->label('E-mail')->email()->required()->unique(ignoreRecord: true),

                TextInput::make('password')
                    ->label('Senha')
                    ->password()
                    ->revealable()
                    ->required(fn (string $operation) => $operation === 'create')
                    ->minLength(10)
                    ->helperText('Mínimo de 10 caracteres. Em branco na edição mantém a senha atual.')
                    ->dehydrated(fn ($state) => filled($state)),

                Select::make('role')
                    ->label('Papel')
                    ->options(User::ROLES)
                    ->default('tecnico')
                    ->required(),

                TextInput::make('phone')->label('Telefone')->tel(),
                TextInput::make('document')->label('CPF'),

                TextInput::make('hourly_rate_cents')
                    ->label('Custo/hora')
                    ->numeric()->prefix('R$')->default(0)
                    ->helperText('Usado só no relatório de rentabilidade.')
                    ->formatStateUsing(fn ($state) => Money::toDecimal((int) $state))
                    ->dehydrateStateUsing(fn ($state) => Money::toCents($state)),

                Toggle::make('is_active')
                    ->label('Ativo')
                    ->default(true)
                    ->helperText('Desativado perde o acesso ao sistema imediatamente.'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label('Nome')->searchable()->sortable()->weight('bold'),
                TextColumn::make('email')->label('E-mail')->searchable()->copyable(),
                TextColumn::make('role')
                    ->label('Papel')->badge()
                    ->formatStateUsing(fn ($state) => User::ROLES[$state] ?? $state)
                    ->color(fn ($state) => $state === 'admin' ? 'danger' : 'gray'),
                IconColumn::make('is_active')->label('Ativo')->boolean(),
                TextColumn::make('service_orders_count')->label('OS')->counts('serviceOrders')->badge()->alignCenter(),
                TextColumn::make('last_login_at')->label('Último acesso')->dateTime('d/m/Y H:i')->placeholder('nunca'),
            ])
            ->filters([
                SelectFilter::make('role')->label('Papel')->options(User::ROLES),
            ])
            ->recordActions([EditAction::make()])
            ->toolbarActions([BulkActionGroup::make([DeleteBulkAction::make()])]);
    }

    public static function getPages(): array
    {
        return [
            'index'  => Pages\ListUsers::route('/'),
            'create' => Pages\CreateUser::route('/criar'),
            'edit'   => Pages\EditUser::route('/{record}/editar'),
        ];
    }
}
