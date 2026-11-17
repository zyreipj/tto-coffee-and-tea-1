<?php
declare(strict_types=1);

namespace Tto\Pages;

use Tto\Auth\Session;
use Tto\Cafe\Hours;
use Tto\Cafe\Ordering;
use Tto\Http\Request;
use Tto\Http\Response;
use Tto\Menu\Menu;
use Tto\View\View;

defined('TTO_PUBLIC') || exit;

/** Home, About and Visit us (approved designs index, about, contact). */
final class PagesController
{
    /** Items featured on the home page, as approved in the design. Hidden items are left out. */
    public const FAVOURITES = ['Classic Spanish Latte', 'Caramel Macchiato', 'Strawberry Matcha', 'Classic Cinnamon Roll', 'Matcha Latte'];
    public const TAKE_HOME = ['House Blend', 'Sunrise Arabica', 'Midnight Espresso', 'Breakfast Tea'];

    public static function home(Request $req): Response
    {
        $byName = [];
        foreach (Menu::grouped(true) as $g) {
            foreach ($g['items'] as $p) {
                $byName[$p['name']] = $p;
            }
        }
        $pick = static fn (array $names): array => array_values(array_filter(array_map(static fn ($n) => $byName[$n] ?? null, $names)));
        return Response::html(View::render('pages/home', [
            'title' => 'Home',
            'active' => 'home',
            'favourites' => $pick(self::FAVOURITES),
            'takeHome' => $pick(self::TAKE_HOME),
            'ordering' => Ordering::state(\Tto\Clock::now()),
            'week' => Hours::week(),
            'flash' => Session::exists() ? Session::takeFlash() : null,
        ]));
    }

    public static function about(Request $req): Response
    {
        return Response::html(View::render('pages/about', ['title' => 'About', 'active' => 'about']));
    }

    public static function visit(Request $req): Response
    {
        return Response::html(View::render('pages/visit', ['title' => 'Visit us', 'active' => 'visit', 'week' => Hours::week()]));
    }
}
