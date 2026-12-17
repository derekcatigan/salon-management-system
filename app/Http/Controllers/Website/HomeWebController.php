<?php

namespace App\Http\Controllers\Website;

use App\Http\Controllers\Controller;
use App\Models\Promo;
use Inertia\Inertia;

class HomeWebController extends Controller
{
    public function index()
    {
        $promos = Promo::query()
            ->active()
            ->with('targets')
            ->orderByDesc('value')
            ->limit(6)
            ->get()
            ->map(fn ($p) => [
                'id' => $p->id,
                'code' => $p->code,
                'title' => $p->title,
                'description' => $p->description,
                'type' => $p->type,
                'value' => (float) $p->value,
                'min_amount' => $p->min_amount !== null ? (float) $p->min_amount : null,
                'max_discount' => $p->max_discount !== null ? (float) $p->max_discount : null,
                'applies_to' => $p->applies_to,
                'starts_at' => $p->starts_at->format('Y-m-d'),
                'ends_at' => $p->ends_at->format('Y-m-d'),
                'targets' => $p->targets->map(fn ($t) => [
                    'target_id' => $t->target_id,
                    'target_type' => $t->target_type,
                ])->values(),
            ]);

        return Inertia::render('Website/HomeWeb', [
            'promos' => $promos,
        ]);
    }
}
