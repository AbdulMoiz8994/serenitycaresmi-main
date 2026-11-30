<?php

namespace App\Http\Controllers;

use App\Services\BellService;
use Illuminate\Http\Request;

/** Header bell + Notifications page (Sep 30 2026). */
class BellController extends Controller
{
    public function __construct(protected BellService $bell) {}

    public function index(Request $request)
    {
        $u = $request->user();
        $items = $this->bell->items($u);
        $unread = count(array_filter($items, fn ($i) => ! $i['read']));
        $counts = [];
        foreach (BellService::CATS as $c) {
            $counts[$c] = count(array_filter($items, fn ($i) => $i['cat'] === $c && ! $i['read']));
        }

        return response()->json(['unread' => $unread, 'counts' => $counts, 'items' => array_slice($items, 0, 40)])
            ->header('Cache-Control', 'no-store');
    }

    public function read(Request $request)
    {
        $data = $request->validate(['key' => ['required', 'string', 'max:160']]);
        $ok = $this->bell->markRead($request->user(), $data['key']);

        return response()->json(['ok' => $ok, 'unread' => $this->bell->unreadCount($request->user())], $ok ? 200 : 422);
    }

    public function readAll(Request $request)
    {
        $n = $this->bell->markAll($request->user());

        return $request->expectsJson()
            ? response()->json(['ok' => true, 'marked' => $n, 'unread' => 0])
            : back()->with('success', 'Marked '.$n.' as read.');
    }

    public function page(Request $request)
    {
        $cat = in_array($request->query('cat'), BellService::CATS, true) ? $request->query('cat') : null;
        $items = $this->bell->items($request->user());

        return view('pages.notifications.index', [
            'title' => 'Notifications',
            'items' => $cat ? array_values(array_filter($items, fn ($i) => $i['cat'] === $cat)) : $items,
            'all' => $items,
            'cat' => $cat,
        ]);
    }
}
