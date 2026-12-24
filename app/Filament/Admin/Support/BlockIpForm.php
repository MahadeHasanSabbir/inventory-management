<?php

namespace App\Filament\Admin\Support;

use App\Models\BlockedIp;
use App\Models\User;
use App\Rules\IpOrRange;
use App\Support\Security\IpBlocklist;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;

/**
 * The "block an address" form, used on the blocked addresses and in the sign-in log.
 */
final class BlockIpForm
{
    private const int DAY = 24;

    /**
     * @return list<Component>
     */
    public static function components(): array
    {
        return [
            TextInput::make('address')
                ->label(__('security.blocked_ips.fields.address'))
                ->helperText(__('security.blocked_ips.help.address'))
                ->required()
                ->maxLength(49)
                ->rule(new IpOrRange(request()->ip())),
            Select::make('hours')
                ->label(__('security.blocked_ips.fields.duration'))
                ->options([
                    1 => __('security.blocked_ips.durations.hour'),
                    self::DAY => __('security.blocked_ips.durations.day'),
                    7 * self::DAY => __('security.blocked_ips.durations.week'),
                    30 * self::DAY => __('security.blocked_ips.durations.month'),
                    0 => __('security.blocked_ips.durations.forever'),
                ])
                ->default(self::DAY)
                ->selectablePlaceholder(false)
                ->required(),
            TextInput::make('note')
                ->label(__('security.blocked_ips.fields.note'))
                ->maxLength(255),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function save(array $data): BlockedIp
    {
        $hours = (int) $data['hours'];
        $user = auth()->user();

        return IpBlocklist::block(
            (string) $data['address'],
            $hours === 0 ? null : now()->addHours($hours),
            $data['note'] ?? null,
            $user instanceof User ? $user : null,
        );
    }
}
