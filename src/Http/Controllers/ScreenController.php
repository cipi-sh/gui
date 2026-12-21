<?php

namespace CipiGui\Http\Controllers;

use CipiGui\Screens\ScreenRunner;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The pages of the panel, and what is done on them.
 *
 * A page is a screen opened ({@see ScreenRunner::open()}): its route names
 * it, and the route's own values are what it is mounted with. An action is a
 * POST with the screen's signed state, the properties the page changed and
 * the method to call; the answer is the screen again.
 *
 * These routes are behind the same middleware as the pages — signed in, the
 * second step given — and a screen for admins is refused to anyone else on
 * every request, not only when its page is opened.
 */
class ScreenController
{
    public function page(Request $request): Response|RedirectResponse
    {
        $route = $request->route();
        $name = (string) ($route->defaults['screen'] ?? '');
        $params = array_filter($route->parametersWithoutNulls(), fn ($key) => $key !== 'screen', ARRAY_FILTER_USE_KEY);

        $screen = ScreenRunner::open($name, $params, $request->query());
        if ($screen['redirect'] !== null) {
            return redirect()->to($screen['redirect']);
        }

        return Inertia::render($screen['page'], ['screen' => $screen]);
    }

    public function act(Request $request): JsonResponse
    {
        $data = $request->validate([
            'snapshot' => ['required', 'string', 'max:2000000'],
            'updates' => ['nullable', 'array'],
            'call' => ['nullable', 'array'],
            'call.method' => ['required_with:call', 'string', 'max:80'],
            'call.params' => ['nullable', 'array'],
        ]);

        return response()->json(ScreenRunner::act(
            $data['snapshot'],
            (array) $request->input('updates', []),
            $request->has('call') ? ['method' => (string) $request->input('call.method'), 'params' => (array) $request->input('call.params', [])] : null,
        ));
    }

    /** A screen inside a page: opened from what its parent signed for it. */
    public function mount(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'max:20000'],
            'query' => ['nullable', 'array'],
        ]);

        return response()->json(ScreenRunner::openToken($data['token'], (array) ($data['query'] ?? [])));
    }
}
