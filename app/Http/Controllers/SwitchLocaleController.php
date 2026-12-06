<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Localization\Locales;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Quick language switch from the user menu or the public site. Signed-in users
 * get it saved to their profile; guests keep it in the session.
 */
class SwitchLocaleController
{
    public function __invoke(Request $request, string $locale): RedirectResponse
    {
        abort_unless(Locales::isSupported($locale), 404);

        $user = $request->user();

        if ($user instanceof User) {
            $user->forceFill(['locale' => $locale])->save();
        }

        $request->session()->put('locale', $locale);

        return redirect()->back(fallback: '/');
    }
}
