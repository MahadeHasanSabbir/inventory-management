<?php

namespace App\Actions\Pos;

use App\Models\PosSession;
use App\Models\User;
use App\Support\Money\EnteredAmount;
use Illuminate\Support\Facades\DB;

/**
 * Ends a shift: the cash counted in the drawer is recorded against what
 * should be there (the float plus net cash taken), and no more sales can be
 * rung up in the session.
 */
final class ClosePosSession
{
    public function __invoke(PosSession $session, User $user, string|int|null $countedCash, ?string $note = null): PosSession
    {
        return DB::transaction(function () use ($session, $user, $countedCash, $note): PosSession {
            $session = PosSession::query()->lockForUpdate()->findOrFail($session->id);

            if (! $session->isOpen()) {
                throw PosException::because('session_closed');
            }

            $counted = EnteredAmount::parse($countedCash, $session->currency, allowZero: true)
                ?? throw PosException::because('invalid_cash');

            $session->forceFill([
                'expected_cash' => $session->expectedCash(),
                'counted_cash' => $counted,
                'closed_at' => now(),
                'closed_by' => $user->id,
                'closing_note' => filled($note) ? trim($note) : null,
            ])->save();

            return $session;
        });
    }
}
