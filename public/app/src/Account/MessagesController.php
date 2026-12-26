<?php
declare(strict_types=1);

namespace Tto\Account;

use Tto\Auth\Session;
use Tto\Customer\CustomerAuth;
use Tto\Customer\Customers;
use Tto\Http\Request;
use Tto\Http\Response;
use Tto\Loyalty\Campaigns;
use Tto\Message\Messages;
use Tto\Message\MessageText;
use Tto\Message\Reminders;
use Tto\View\View;

defined('TTO_PUBLIC') || exit;

/** The signed-in customer's own messages, and what they want to hear about. */
final class MessagesController
{
    /** GET /account/messages: newest first. The ones on the page are then marked as read. */
    public static function show(Request $req): Response
    {
        $c = CustomerAuth::user();
        $id = (int) $c['id'];
        Reminders::make($id);
        $page = max(1, min(1000, (int) ($req->query['page'] ?? 1)));
        $rows = Messages::page($id, $page);
        $older = count($rows) > Messages::PAGE;
        $rows = array_slice($rows, 0, Messages::PAGE);
        if ($req->method === 'GET') { // not HEAD, which shows nobody anything
            Messages::markRead($id, $rows); // before the menu counts what is left
        }
        $names = array_column(Campaigns::all(), 'name', 'id');
        $points = (int) $c['points_messages'] === 1;
        $res = Response::html(View::render('account/messages', [
            'title' => 'Messages', 'active' => 'messages', 'noindex' => true, 'description' => "Messages about your T'TO orders and rewards.",
            'messages' => array_map(static fn (array $m): array => ['text' => MessageText::of($m, $points, $names), 'new' => $m['read_at'] === null, 'at' => (string) $m['happened_at'],
                'link' => match ($m['kind']) {
                    'order' => $m['token'] === null ? null : ['/order/' . $m['token'], 'See your order'],
                    'invited' => ['/account/invite', 'See your invitations'],
                    default => ['/account/rewards', 'See your rewards'],
                }], $rows),
            'page' => $page, 'older' => $older, 'points' => $points, 'flash' => Session::takeFlash(),
        ]));
        $res->headers['Cache-Control'] = 'no-store, private';
        return $res;
    }

    /** POST /account/messages/choices */
    public static function choices(Request $req): Response
    {
        $on = $req->input('points_messages') === '1';
        Customers::setPointsMessages((int) CustomerAuth::user()['id'], $on);
        Session::flash($on ? "Saved. You'll get messages about points and stickers." : "Saved. You won't get new messages about points and stickers. Your Rewards page still shows everything.");
        return Response::redirect(url('/account/messages'));
    }
}
