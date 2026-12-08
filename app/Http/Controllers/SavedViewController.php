<?php

namespace App\Http\Controllers;

use App\Models\SavedView;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Save, choose as default and delete personal list views, in both areas. */
class SavedViewController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $user = $this->user($request);
        $pages = array_keys(array_filter(SavedView::PAGES, fn ($p) => $p[0] === $user->getMorphClass()));
        $data = $request->validate([
            'page' => ['required', Rule::in($pages)],
            'name' => ['required', 'string', 'max:60'],
            'query' => ['nullable', 'string', 'max:2000'],
            'is_default' => ['nullable', 'boolean'],
        ]);

        $views = SavedView::query()->for($user, $data['page']);
        if ((clone $views)->count() >= SavedView::MAX_PER_PAGE) {
            return back()->with('warning', 'You can keep up to '.SavedView::MAX_PER_PAGE.' saved views on this page. Delete one first.');
        }
        if ($request->boolean('is_default')) {
            (clone $views)->update(['is_default' => false]);
        }

        $view = SavedView::updateOrCreate(
            ['user_type' => $user->getMorphClass(), 'user_id' => $user->getKey(), 'page' => $data['page'], 'name' => trim($data['name'])],
            ['query' => SavedView::normalise((string) ($data['query'] ?? '')), 'is_default' => $request->boolean('is_default')],
        );

        return redirect()->to($view->url())->with('status', 'View "'.$view->name.'" saved.');
    }

    public function makeDefault(Request $request, int $view): RedirectResponse
    {
        $view = $this->find($request, $view);
        $makeDefault = ! $view->is_default;
        SavedView::query()->for($this->user($request), $view->page)->update(['is_default' => false]);
        $view->update(['is_default' => $makeDefault]);

        return back()->with('status', $makeDefault ? '"'.$view->name.'" opens by default on this page.' : 'This page no longer has a default view.');
    }

    public function destroy(Request $request, int $view): RedirectResponse
    {
        $view = $this->find($request, $view);
        $view->delete();

        return redirect()->to(route(SavedView::PAGES[$view->page][1]).'?view=all')->with('status', 'View "'.$view->name.'" deleted.');
    }

    private function user(Request $request): Model
    {
        return $request->routeIs('ops.*') ? $request->user('staff') : $request->user('client');
    }

    /** Only the signed-in user's own views. */
    private function find(Request $request, int $id): SavedView
    {
        $user = $this->user($request);

        return SavedView::where('user_type', $user->getMorphClass())->where('user_id', $user->getKey())->findOrFail($id);
    }
}
