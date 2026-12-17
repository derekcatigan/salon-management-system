<?php

namespace App\Http\Controllers\Manage;

use App\Http\Controllers\Controller;
use App\Http\Requests\Manage\PromoRequest;
use App\Models\Product;
use App\Models\Promo;
use App\Models\PromoTarget;
use App\Models\Service;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class PromoController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('q', ''));
        $status = $request->query('status', 'all');
        $appliesTo = $request->query('applies_to', 'all');
        $sort = $request->query('sort', 'created_at');
        $dir = $request->query('dir', 'desc') === 'asc' ? 'asc' : 'desc';

        $query = Promo::query()->with('targets');

        if ($search !== '') {
            $term = '%'.$search.'%';
            $query->where(function ($q) use ($term) {
                $q->where('code', 'like', $term)->orWhere('title', 'like', $term);
            });
        }

        match ($status) {
            'active' => $query->active(),
            'inactive' => $query->where('is_active', false),
            'expired' => $query->expired(),
            'upcoming' => $query->upcoming(),
            default => null,
        };

        if ($appliesTo !== 'all') {
            $query->where('applies_to', $appliesTo);
        }

        $sortable = ['code', 'title', 'value', 'starts_at', 'ends_at', 'created_at'];
        $sort = in_array($sort, $sortable, true) ? $sort : 'created_at';

        $promos = $query->orderBy($sort, $dir)->paginate(10)->withQueryString()->through(fn ($p) => [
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
            'is_active' => $p->is_active,
            'usage_limit' => $p->usage_limit,
            'used_count' => $p->used_count,
            'is_live' => $p->isLive(),
            'targets' => $p->targets->map(fn ($t) => [
                'id' => $t->id,
                'target_id' => $t->target_id,
                'target_type' => $t->target_type,
            ])->values(),
        ]);

        $baseStats = Promo::query();
        $stats = [
            'total' => (clone $baseStats)->count(),
            'active' => (clone $baseStats)->active()->count(),
            'expired' => (clone $baseStats)->expired()->count(),
            'upcoming' => (clone $baseStats)->upcoming()->count(),
        ];

        return Inertia::render('Manage/ManagePromo', [
            'promos' => $promos,
            'stats' => $stats,
            'filters' => [
                'q' => $search,
                'status' => $status,
                'applies_to' => $appliesTo,
                'sort' => $sort,
                'dir' => $dir,
            ],
            'services' => Service::active()->orderBy('name')->get(['id', 'name', 'category']),
            'products' => Product::sellable()->orderBy('name')->get(['id', 'name', 'sku']),
        ]);
    }

    public function store(PromoRequest $request)
    {
        $data = $request->validated();

        DB::transaction(function () use ($data, $request) {
            $promo = Promo::create([
                'code' => strtoupper($data['code']),
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                'type' => $data['type'],
                'value' => $data['value'],
                'min_amount' => $data['min_amount'] ?? null,
                'max_discount' => $data['max_discount'] ?? null,
                'applies_to' => $data['applies_to'],
                'starts_at' => $data['starts_at'],
                'ends_at' => $data['ends_at'],
                'is_active' => $data['is_active'] ?? true,
                'usage_limit' => $data['usage_limit'] ?? null,
                'created_by' => $request->user()->id,
            ]);

            $this->syncTargets($promo, $data);
        });

        return back()->with('success', 'Promo created successfully.');
    }

    public function update(PromoRequest $request, Promo $promo)
    {
        $data = $request->validated();

        DB::transaction(function () use ($promo, $data) {
            $promo->update([
                'code' => strtoupper($data['code']),
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                'type' => $data['type'],
                'value' => $data['value'],
                'min_amount' => $data['min_amount'] ?? null,
                'max_discount' => $data['max_discount'] ?? null,
                'applies_to' => $data['applies_to'],
                'starts_at' => $data['starts_at'],
                'ends_at' => $data['ends_at'],
                'is_active' => $data['is_active'] ?? true,
                'usage_limit' => $data['usage_limit'] ?? null,
            ]);

            $this->syncTargets($promo, $data);
        });

        return back()->with('success', 'Promo updated successfully.');
    }

    public function destroy(Promo $promo)
    {
        $promo->delete();

        return back()->with('success', 'Promo deleted.');
    }

    private function syncTargets(Promo $promo, array $data): void
    {
        $promo->targets()->delete();

        if ($data['applies_to'] === 'all') {
            return;
        }

        $targets = [];
        if (! empty($data['service_ids'])) {
            foreach ($data['service_ids'] as $id) {
                $targets[] = ['target_id' => $id, 'target_type' => 'service'];
            }
        }
        if (! empty($data['product_ids'])) {
            foreach ($data['product_ids'] as $id) {
                $targets[] = ['target_id' => $id, 'target_type' => 'product'];
            }
        }

        foreach ($targets as $t) {
            PromoTarget::create([
                'promo_id' => $promo->id,
                'target_id' => $t['target_id'],
                'target_type' => $t['target_type'],
            ]);
        }
    }
}
