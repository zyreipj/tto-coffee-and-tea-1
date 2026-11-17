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
            'canonical' => '/',
            'description' => "T'TO Coffee and Tea: coffee, tea and pastries in Santa Rosa, Laguna since 2021. See today's menu, order ahead for pickup and pay at the counter.",
            'favourites' => $pick(self::FAVOURITES),
            'takeHome' => $pick(self::TAKE_HOME),
            'ordering' => Ordering::state(\Tto\Clock::now()),
            'week' => Hours::week(),
            'flash' => Session::exists() ? Session::takeFlash() : null,
        ]));
    }

    /** The public pages for search engines. Order links and team screens are never listed. */
    public const SITEMAP = ['/', '/menu', '/order', '/about', '/visit'];

    public static function sitemap(Request $req): Response
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        foreach (self::SITEMAP as $path) {
            $xml .= '  <url><loc>' . e(absolute_url($path)) . '</loc></url>' . "\n";
        }
        $xml .= '</urlset>' . "\n";
        return new Response($xml, 200, ['Content-Type' => 'application/xml; charset=utf-8']);
    }

    public static function about(Request $req): Response
    {
        return Response::html(View::render('pages/about', ['title' => 'About', 'active' => 'about', 'canonical' => '/about',
            'description' => "Meet T'TO, a neighbourhood café in Santa Rosa, Laguna since 2021, serving espresso drinks, matcha, tea and freshly baked pastries. Say hi to Tito."]));
    }

    public static function visit(Request $req): Response
    {
        return Response::html(View::render('pages/visit', ['title' => 'Visit us', 'active' => 'visit', 'week' => Hours::week(), 'canonical' => '/visit',
            'description' => "Find T'TO Coffee and Tea in Santa Rosa, Laguna: address, phone, opening hours, the last online order time and a link to the map."]));
    }
}
