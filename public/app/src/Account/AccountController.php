<?php
declare(strict_types=1);

namespace Tto\Account;

use Tto\Http\Request;
use Tto\Http\Response;
use Tto\View\View;

defined('TTO_PUBLIC') || exit;

/** The customer area. Phase 1 gives it a place and a layout; sign-in comes in Phase 2. */
final class AccountController
{
    public static function home(Request $req): Response
    {
        return Response::html(View::render('account/home', [
            'title' => 'Your account',
            'active' => 'account',
            'noindex' => true,
            'description' => "Your T'TO account: orders and rewards.",
        ]));
    }
}
