<?php
declare(strict_types=1);

namespace Tto\Account;

use Tto\Auth\Session;
use Tto\Customer\Consent;
use Tto\Customer\CustomerAuth;
use Tto\Http\Request;
use Tto\Http\Response;
use Tto\Loyalty\Campaigns;
use Tto\Mail\Deliveries;
use Tto\Message\Messages;
use Tto\Message\MessageText;
use Tto\Message\Reminders;
use Tto\View\View;

defined('TTO_PUBLIC') || exit;

/** The signed-in customer's own messages and news, and what they want to hear about. */
final class MessagesController
{
    /** What the page says after a choice changed => [on, off] */
    private const SAVED = [
        'points_messages' => ["You'll get messages about points and stickers.", "You won't get new messages about points and stickers. Your Rewards page still shows everything."],
        'news_in_account' => ["T'TO news is shown on this page.", "T'TO news isn't shown on this page any more."],
        'news_by_email' => ["You'll get T'TO news and offers by email.", "You won't get news by email any more."],
        'reminder_emails' => ["You'll get an email before your points or rewards end.", "You won't get emails before your points or rewards end."],
    ];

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
        $news = $page === 1 ? Messages::news($id) : [];
        if ($req->method === 'GET') { // not HEAD, which shows nobody anything
            Messages::markRead($id, [...$news, ...$rows]); // before the menu counts what is left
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
            'news' => $news, 'page' => $page, 'older' => $older, 'choices' => Consent::of($id) ?? [], 'emailing' => Deliveries::isOn(), 'flash' => Session::takeFlash(),
        ]));
        $res->headers['Cache-Control'] = 'no-store, private';
        return $res;
    }

    /**
     * POST /account/messages/choices. Only the boxes the customer changed are saved: "shown" says how they were when the page was
     * opened, so an old page doesn't switch an email on again that was stopped meanwhile.
     */
    public static function choices(Request $req): Response
    {
        if ($req->input('wording') !== Consent::version('messages_page')) {
            Session::flash('These choices changed while the page was open. Nothing was saved. Check them, then save again.', 'error');
            return Response::redirect(url('/account/messages'));
        }
        $shown = explode(',', $req->input('shown'));
        $set = [];
        foreach (array_keys(Consent::CHOICES) as $choice) {
            $on = $req->input($choice) === '1';
            if ($on !== in_array($choice, $shown, true)) {
                $set[$choice] = $on;
            }
        }
        $changed = Consent::set((int) CustomerAuth::user()['id'], $set, 'messages_page');
        $said = array_map(static fn (string $choice, bool $on): string => self::SAVED[$choice][$on ? 0 : 1], array_keys($changed), $changed);
        Session::flash($said === [] ? 'Your choices are saved. Nothing changed.' : 'Saved. ' . implode(' ', $said));
        return Response::redirect(url('/account/messages'));
    }
}
