<?php

namespace App\Http\Controllers;

use App\Models\Item;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SalesController extends Controller
{
    public function index(Request $request): Response|JsonResponse
    {
        $onlineOnly = $request->boolean('online');

        $items = Item::where('discount', '>', 0)
            ->where('inventory', '>', 0)
            ->when($onlineOnly, fn ($query) => $query->where('online_only_discount', true))
            ->orderByDesc('online_only_discount')
            ->orderByDesc('discount')
            ->orderBy('id')
            ->paginate(24)
            ->withQueryString();

        if ($request->wantsJson()) {
            return response()->json(['items' => $items]);
        }

        return Inertia::render('Sales/Index', [
            'items' => Inertia::defer(fn () => $items),
            'onlineOnly' => $onlineOnly,
        ]);
    }
}
