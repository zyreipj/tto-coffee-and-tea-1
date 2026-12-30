<?php
declare(strict_types=1);

namespace Tto\News;

use Tto\App;
use Tto\Auth\Auth;
use Tto\Auth\Session;
use Tto\Customer\Consent;
use Tto\Http\Request;
use Tto\Http\Response;
use Tto\Mail\Deliveries;
use Tto\Mail\Mailer;
use Tto\View\View;

defined('TTO_PUBLIC') || exit;

/** The news pages in the owner area (news.manage): writing, ending and emailing news, and optional emails on or off for the whole café. */
final class NewsController
{
    /** GET /admin/news */
    public static function index(Request $req): Response
    {
        return self::page();
    }

    /** @param array<string,string> $errors @param array<string,string>|null $form @param bool $check show it as customers will see it, with the button to publish */
    private static function page(array $errors = [], ?array $form = null, bool $check = false, ?string $key = null): Response
    {
        return Response::html(View::render('admin/news', [
            'title' => 'News', 'tab' => 'news', 'items' => News::all(), 'form' => $form ?? ['title' => '', 'body' => '', 'last_day' => ''], 'check' => $check, 'key' => $key ?? bin2hex(random_bytes(16)),
            'totals' => Consent::totals(), 'on' => Deliveries::isOn(), 'mailbox' => Mailer::available(), 'errors' => $errors, 'flash' => Session::takeFlash(),
        ], 'layouts/app'), $errors ? 422 : 200);
    }

    /** POST /admin/news: first shown as customers will see it, because it can't be changed afterwards; then published. */
    public static function publish(Request $req): Response
    {
        $v = News::validate($req->post);
        $key = $req->input('key');
        $key = preg_match('/^[0-9a-f]{32}$/D', $key) ? $key : null;
        if ($v['errors']) {
            return self::page($v['errors'], $v['data'], false, $key);
        }
        $step = $req->input('step');
        if ($step !== 'publish' || $key === null) {
            return self::page([], $v['data'], $step !== 'change', $key);
        }
        $r = News::publish($v['data'], $key, (int) Auth::user()['id']);
        Session::flash($r['message']);
        return Response::redirect(url('/admin/news/' . $r['id']));
    }

    /** GET /admin/news/{id} */
    public static function show(Request $req, array $params): Response
    {
        $n = News::find((int) $params['id']);
        if ($n === null) {
            return App::notFound();
        }
        return Response::html(View::render('admin/news-item', [
            'title' => 'News', 'tab' => 'news', 'n' => $n, 'emails' => Deliveries::ofNews($n['id']), 'totals' => Consent::totals(), 'on' => Deliveries::isOn(), 'flash' => Session::takeFlash(), 'scripts' => ['js/net.js', 'js/news.js'],
        ], 'layouts/app'));
    }

    public static function end(Request $req, array $params): Response
    {
        return self::done((int) $params['id'], News::end((int) $params['id'], (int) Auth::user()['id']));
    }

    /** Puts the emails on the list. */
    public static function email(Request $req, array $params): Response
    {
        return self::done((int) $params['id'], News::email((int) $params['id'], (int) Auth::user()['id']));
    }

    /** Sends the next group. The page asks for one group after another while it is open; without JavaScript it's one group for each press. */
    public static function send(Request $req, array $params): Response
    {
        $id = (int) $params['id'];
        if (News::find($id) === null) {
            return App::notFound();
        }
        Session::release(); // the owner's other pages don't wait for the mail server
        ignore_user_abort(true); // closing the page doesn't cut an email in half
        set_time_limit(120);
        $r = Deliveries::sendNews($id);
        $said = self::sentText($r);
        if ($req->input('json') === '1') {
            return Response::json($r + ['message' => $said, 'more' => $r['problem'] === null && $r['left'] > 0]);
        }
        return self::done($id, ['ok' => $r['problem'] === null, 'message' => $said]);
    }

    /** POST /admin/news/emails */
    public static function switchEmails(Request $req): Response
    {
        $r = Deliveries::switch($req->input('on') === '1', (int) Auth::user()['id']);
        Session::flash($r['message'], $r['ok'] ? 'ok' : 'error');
        return Response::redirect(url('/admin/news'));
    }

    /** @param array{sent:int, failed:int, unknown:int, left:int, problem:?string} $r */
    private static function sentText(array $r): string
    {
        $parts = [$r['sent'] . ' sent'];
        foreach (['failed' => 'refused', 'unknown' => 'not known'] as $k => $word) {
            if ($r[$k] > 0) {
                $parts[] = "{$r[$k]} $word";
            }
        }
        return ucfirst(implode(', ', $parts)) . '. ' . ($r['problem'] !== null ? $r['problem'] . ' ' : '') . ($r['left'] > 0 ? $r['left'] . ' still waiting.' : 'Nothing is waiting any more.');
    }

    /** @param array{ok:bool, message:string} $r */
    private static function done(int $id, array $r): Response
    {
        if (News::find($id) === null) {
            return App::notFound();
        }
        Session::flash($r['message'], $r['ok'] ? 'ok' : 'error');
        return Response::redirect(url("/admin/news/$id"));
    }
}
