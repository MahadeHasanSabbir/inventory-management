<?php

namespace App\Filament\App\Resources\ShopCoupons;

use App\Enums\ShopCouponType;
use App\Filament\App\Resources\ShopCoupons\Pages\ManageShopCoupons;
use App\Filament\App\Support\Forms\MoneyInput;
use App\Models\ShopCoupon;
use App\Support\Decimal;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ShopCouponResource extends Resource
{
    protected static ?string $model = ShopCoupon::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTicket;

    protected static ?int $navigationSort = 50;

    protected static ?string $slug = 'shop-coupons';

    public static function getNavigationGroup(): ?string
    {
        return __('navigation.online_shop');
    }

    public static function getModelLabel(): string
    {
        return __('shop.coupon');
    }

    public static function getPluralModelLabel(): string
    {
        return __('shop.coupons');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(['default' => 1, 'md' => 2])
            ->components([
                TextInput::make('code')
                    ->label(__('shop.fields.code'))
                    ->helperText(__('shop.help.code'))
                    ->required()
                    ->minLength(3)
                    ->maxLength(30)
                    ->regex('/^[A-Za-z0-9-]+$/')
                    ->scopedUnique(ignoreRecord: true),
                Radio::make('type')
                    ->label(__('shop.fields.gives'))
                    ->options(ShopCouponType::class)
                    ->default(ShopCouponType::Percent)
                    ->required()
                    ->live(),
                TextInput::make('percent')
                    ->label(__('shop.fields.percent'))
                    ->suffix('%')
                    ->inputMode('decimal')
                    ->rules(['numeric', 'gt:0', 'max:100', 'decimal:0,2'])
                    ->required()
                    ->visible(fn (Get $get): bool => $get('type') === ShopCouponType::Percent),
                MoneyInput::make('minimum')
                    ->label(__('shop.fields.minimum'))
                    ->helperText(__('shop.help.minimum'))
                    ->default(null),
                DateTimePicker::make('starts_at')->label(__('shop.fields.starts_at'))->seconds(false),
                DateTimePicker::make('ends_at')->label(__('shop.fields.ends_at'))->seconds(false)->after('starts_at'),
                TextInput::make('max_uses')
                    ->label(__('shop.fields.max_uses'))
                    ->helperText(__('shop.help.no_limit'))
                    ->integer()
                    ->inputMode('numeric')
                    ->minValue(1)
                    ->maxValue(1_000_000),
                TextInput::make('max_uses_per_phone')
                    ->label(__('shop.fields.max_uses_per_phone'))
                    ->helperText(__('shop.help.no_limit'))
                    ->integer()
                    ->inputMode('numeric')
                    ->minValue(1)
                    ->maxValue(1_000_000),
                Toggle::make('is_active')->label(__('catalog.fields.active'))->default(true)->inline(false),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->withCount('uses')->withExists('uses'))
            ->columns([
                TextColumn::make('code')
                    ->label(__('shop.fields.code'))
                    ->description(fn (ShopCoupon $record): string => $record->percent === null
                        ? $record->type->getLabel()
                        : __('shop.percent_off', ['percent' => Decimal::trim($record->percent)]))
                    ->fontFamily('mono')
                    ->searchable(),
                TextColumn::make('uses_count')
                    ->label(__('shop.fields.uses'))
                    ->formatStateUsing(fn (ShopCoupon $record, int $state): string => $record->max_uses === null ? (string) $state : "{$state} / {$record->max_uses}")
                    ->alignEnd(),
                TextColumn::make('ends_at')
                    ->label(__('shop.fields.ends_at'))
                    ->dateTime()
                    ->color(fn (ShopCoupon $record): ?string => $record->ends_at?->isPast() ? 'danger' : null)
                    ->placeholder('—')
                    ->visibleFrom('md'),
                IconColumn::make('is_active')->label(__('catalog.fields.active'))->boolean()->visibleFrom('sm'),
            ])
            ->recordActions([
                EditAction::make(),
                // Hidden by the policy once an order used it: switch it off instead.
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageShopCoupons::route('/'),
        ];
    }
}
