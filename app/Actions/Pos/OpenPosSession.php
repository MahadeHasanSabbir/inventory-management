<?php

namespace App\Actions\Pos;

use App\Models\PosRegister;
use App\Models\PosSession;
use App\Models\User;
use App\Support\Money\EnteredAmount;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Support\Facades\DB;

/**
 * A cashier starts a shift on a register with the cash float in the drawer.
 * A register has one open session at a time, and a cashier works one register.
 */
final class OpenPosSession
{
    public function __invoke(PosRegister $register, User $user, string|int|null $openingCash): PosSession
    {
        return DB::transaction(function () use ($register, $user, $openingCash): PosSession {
            // Locking the register makes two cashiers opening it at once take turns.
            $register = PosRegister::query()->with(['warehouse', 'openSession.cashier'])->lockForUpdate()->findOrFail($register->id);

            if (! $register->is_active) {
                throw PosException::because('register_inactive', ['register' => $register->name]);
            }

            if (! $register->warehouse->is_active) {
                throw PosException::because('warehouse_inactive', ['warehouse' => $register->warehouse->name]);
            }

            if ($register->openSession !== null) {
                throw PosException::because('register_busy', ['register' => $register->name, 'cashier' => $register->openSession->cashier->name]);
            }

            $elsewhere = PosSession::query()->open()->where('opened_by', $user->id)->with('register')->first();

            if ($elsewhere !== null) {
                throw PosException::because('already_open', ['register' => $elsewhere->register->name]);
            }

            $currency = app(CurrentCompany::class)->require()->base_currency;
            $float = EnteredAmount::parse(blank($openingCash) ? '0' : $openingCash, $currency, allowZero: true)
                ?? throw PosException::because('invalid_cash');

            return PosSession::query()->forceCreate([
                'pos_register_id' => $register->id,
                'currency' => $currency,
                'opened_by' => $user->id,
                'opened_at' => now(),
                'opening_cash' => $float,
            ]);
        });
    }
}
