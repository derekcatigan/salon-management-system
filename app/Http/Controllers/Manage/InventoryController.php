<?php

namespace App\Http\Controllers\Manage;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\StockMovement;
use App\Rules\UniqueProductIdentity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class InventoryController extends Controller
{
    public function index(Request $request)
    {
        $search = trim((string) $request->query('q', ''));
        $category = $request->query('category', 'All');
        $stockFilter = $request->query('stock', 'all');
        $sort = $request->query('sort', 'name');
        $dir = $request->query('dir', 'asc') === 'desc' ? 'desc' : 'asc';
        $sellableFilter = $request->query('sellable', 'all');
        $tab = $request->query('tab', 'sellable'); // sellable | nonsellable | all
        $perPage = 8;

        $query = Product::query()->search($search);

        if ($category && $category !== 'All') {
            $query->where('category', $category);
        }

        match ($stockFilter) {
            'low' => $query->lowStock(),
            'out' => $query->outOfStock(),
            'in' => $query->whereColumn('stock', '>', 'reorder_level'),
            default => null,
        };

        $allowedSorts = ['name', 'sku', 'price', 'stock', 'created_at'];
        if (! in_array($sort, $allowedSorts, true)) {
            $sort = 'name';
        }

        // Sellable tab takes priority; explicit sellable filter overrides.
        if ($tab === 'sellable' || $sellableFilter === 'yes') {
            $query->where('sellable', true);
        } elseif ($tab === 'nonsellable' || $sellableFilter === 'no') {
            $query->where('sellable', false);
        }

        $products = $query
            ->orderBy($sort, $dir)
            ->paginate($perPage)
            ->withQueryString()
            ->through(fn (Product $p) => [
                'id' => $p->id,
                'sku' => $p->sku,
                'name' => $p->name,
                'category' => $p->category,
                'brand' => $p->brand,
                'price' => (float) $p->price,
                'cost' => (float) $p->cost,
                'stock' => (float) $p->stock,
                'reorder_level' => (float) $p->reorder_level,
                'unit' => $p->unit,
                'content_amount' => $p->content_amount !== null ? (float) $p->content_amount : null,
                'content_unit' => $p->content_unit,
                'description' => $p->description,
                'sellable' => (bool) $p->sellable,
                'updated_at' => $p->updated_at?->format('Y-m-d'),
                'remaining_content' => $p->content_amount && $p->content_unit
                    ? round((float) $p->content_amount * (float) $p->stock, 3)
                    : null,
            ]);

        return Inertia::render('Manage/ManageInventory', [
            'products' => $products,
            'stats' => $this->stats(),
            'categories' => ['All', 'Hair Care', 'Skin Care', 'Nail Care', 'Spa', 'Tools'],
            'filters' => [
                'q' => $search,
                'category' => $category,
                'stock' => $stockFilter,
                'sellable' => $sellableFilter,
                'sort' => $sort,
                'dir' => $dir,
                'tab' => $tab,
            ],
        ]);
    }

    public function show(Product $product)
    {
        $product->load(['movements.user:id,email', 'movements.user.profile']);

        return response()->json([
            'product' => [
                'id' => $product->id,
                'name' => $product->name,
                'sku' => $product->sku,
                'brand' => $product->brand,
                'category' => $product->category,
                'unit' => $product->unit,
                'stock' => (float) $product->stock,
                'reorder_level' => (float) $product->reorder_level,
                'content_amount' => $product->content_amount !== null ? (float) $product->content_amount : null,
                'content_unit' => $product->content_unit,
                'sellable' => (bool) $product->sellable,
            ],
            'movements' => $product->movements->map(fn (StockMovement $m) => [
                'id' => $m->id,
                'type' => $m->type,
                'quantity' => (float) $m->quantity,
                'unit' => $m->unit,
                'previous_stock' => (float) $m->previous_stock,
                'new_stock' => (float) $m->new_stock,
                'reason' => $m->reason,
                'reference' => $m->reference,
                'notes' => $m->notes,
                'created_at' => $m->created_at?->format('Y-m-d H:i'),
                'user' => $this->personName($m->user),
            ])->values(),
        ]);
    }

    public function store(Request $request)
    {
        if (Auth::user()->role->value !== 'admin') {
            abort(403, 'Only admins can create products.');
        }

        $data = $request->validate($this->rules(), [], $this->attributes());

        $data = $this->normalize($data);
        $data['sellable'] = (bool) ($data['sellable'] ?? true);

        $openingStock = (float) ($data['stock'] ?? 0);

        DB::transaction(function () use ($data, $openingStock) {
            $product = Product::create($data);

            if ($openingStock > 0) {
                StockMovement::create([
                    'product_id' => $product->id,
                    'user_id' => Auth::id(),
                    'type' => 'in',
                    'quantity' => $openingStock,
                    'unit' => $product->unit,
                    'previous_stock' => 0,
                    'new_stock' => $openingStock,
                    'reason' => 'Opening stock',
                ]);
            }
        });

        return back()->with('success', 'Product added successfully.');
    }

    public function nextSku(Request $request)
    {
        $category = trim((string) $request->query('category', ''));
        $ignoreId = $request->query('ignore_id');

        if ($category === '') {
            return response()->json(['sku' => null, 'prefix' => null]);
        }

        $prefix = $this->skuPrefix($category);
        $sku = $this->generateSku($prefix, $ignoreId);

        return response()->json([
            'sku' => $sku,
            'prefix' => $prefix,
        ]);
    }

    public function update(Request $request, Product $product)
    {
        $user = Auth::user();
        $isAdmin = $user->role->value === 'admin';

        $data = $request->validate(
            $this->rules($product->id, $isAdmin),
            [],
            $this->attributes($isAdmin),
        );

        $data = $this->normalize($data);

        if (! $isAdmin) {
            unset($data['stock'], $data['reorder_level']);
        }

        if (array_key_exists('sellable', $data)) {
            $data['sellable'] = (bool) $data['sellable'];
        }

        $oldStock = (float) $product->stock;
        $oldUnit = $product->unit;

        DB::transaction(function () use ($product, $data, $oldStock, $oldUnit, $user) {
            $product->update($data);

            if (array_key_exists('stock', $data)) {
                $newStock = (float) $data['stock'];
                if (abs($newStock - $oldStock) > 0.0001) {
                    StockMovement::create([
                        'product_id' => $product->id,
                        'user_id' => $user->id,
                        'type' => 'correction',
                        'quantity' => abs($newStock - $oldStock),
                        'unit' => $product->unit ?? $oldUnit,
                        'previous_stock' => $oldStock,
                        'new_stock' => $newStock,
                        'reason' => 'Edited via product update',
                    ]);
                }
            }
        });

        return back()->with('success', 'Product updated successfully.');
    }

    /**
     * Adjust stock — supports four modes:
     *  - add:    +N units (e.g. receive delivery)
     *  - subtract: -N units (e.g. damaged, expired)
     *  - usage:  deduct by content amount (e.g. 20 ml used from a 1000 ml bottle)
     *  - correction: set absolute value (e.g. after recount)
     */
    public function adjustStock(Request $request, Product $product)
    {
        $data = $request->validate([
            'direction' => ['required', 'in:add,subtract,usage,correction'],
            'quantity' => ['required', 'numeric', 'min:0.001', 'max:999999'],
            'reason' => ['nullable', 'string', 'max:255'],
            'reference' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $direction = $data['direction'];
        $quantity = (float) $data['quantity'];

        $previous = (float) $product->stock;
        $unit = $product->unit;

        if ($direction === 'usage') {
            // Usage is entered in content_unit (ml, g). Convert to product unit.
            if (! $product->content_amount || ! $product->content_unit) {
                return back()->withErrors([
                    'quantity' => 'This product has no content amount configured. Set one (e.g. 1000 ml) before recording usage.',
                ]);
            }

            if ($quantity <= 0) {
                return back()->withErrors(['quantity' => 'Usage amount must be greater than 0.']);
            }

            $perUnit = (float) $product->content_amount;
            $deductedBottles = $quantity / $perUnit; // e.g. 20 / 1000 = 0.02 bottles

            if ($deductedBottles > $previous + 0.0001) {
                return back()->withErrors([
                    'quantity' => "Cannot use {$quantity} {$product->content_unit} — only ".round($previous * $perUnit, 3)." {$product->content_unit} remaining.",
                ]);
            }

            $newStock = round($previous - $deductedBottles, 3);

            // Record the movement in the product's unit (bottles)
            // but store the human-readable content quantity in the reason.
            StockMovement::create([
                'product_id' => $product->id,
                'user_id' => Auth::id(),
                'type' => 'usage',
                'quantity' => round($deductedBottles, 3),
                'unit' => $unit,
                'previous_stock' => $previous,
                'new_stock' => $newStock,
                'reason' => $data['reason'] ?? "Used {$quantity} {$product->content_unit}",
                'reference' => $data['reference'] ?? null,
                'notes' => $data['notes'] ?? null,
            ]);

            $product->update(['stock' => $newStock]);

            $remainingContent = round($newStock * $perUnit, 3);

            return back()->with(
                'success',
                "Recorded usage of {$quantity} {$product->content_unit}. Remaining: {$remainingContent} {$product->content_unit} ({$newStock} {$unit})."
            );
        }

        if ($direction === 'add') {
            $newStock = round($previous + $quantity, 3);
            $type = 'in';
        } elseif ($direction === 'subtract') {
            if ($quantity > $previous) {
                return back()->withErrors([
                    'quantity' => "Cannot subtract {$quantity} — only {$previous} {$unit} in stock.",
                ]);
            }
            $newStock = round($previous - $quantity, 3);
            $type = 'out';
        } else {
            // correction — absolute
            $newStock = round($quantity, 3);
            $type = 'correction';
        }

        if (abs($newStock - $previous) < 0.0001) {
            return back()->with('success', 'No stock change recorded.');
        }

        DB::transaction(function () use ($product, $type, $unit, $previous, $newStock, $data) {
            StockMovement::create([
                'product_id' => $product->id,
                'user_id' => Auth::id(),
                'type' => $type,
                'quantity' => abs($newStock - $previous),
                'unit' => $unit,
                'previous_stock' => $previous,
                'new_stock' => $newStock,
                'reason' => $data['reason'] ?? null,
                'reference' => $data['reference'] ?? null,
                'notes' => $data['notes'] ?? null,
            ]);

            $product->update(['stock' => $newStock]);
        });

        $verb = [
            'in' => 'Added',
            'out' => 'Removed',
            'correction' => 'Corrected stock to',
        ][$type];

        return back()->with('success', "{$verb} stock. New stock: {$newStock} {$unit}.");
    }

    public function destroy(Product $product)
    {
        if (Auth::user()->role->value !== 'admin') {
            abort(403, 'Only admins can delete products.');
        }

        $product->delete();

        return back()->with('success', 'Product deleted successfully.');
    }

    private function stats(): array
    {
        return [
            'total' => Product::count(),
            'sellable' => Product::where('sellable', true)->count(),
            'nonsellable' => Product::where('sellable', false)->count(),
            'low' => Product::lowStock()->count(),
            'out' => Product::outOfStock()->count(),
            'value' => (float) Product::query()
                ->selectRaw('COALESCE(SUM(cost * stock), 0) as v')
                ->value('v'),
        ];
    }

    /**
     * Turn a category name into a SKU prefix.
     *  "Hair Care"  -> HAIR
     *  "Nail Care"  -> NAIL
     *  "Spa"        -> SPA
     *  "Tools"      -> TOOLS
     */
    private function skuPrefix(string $category): string
    {
        $words = preg_split('/[\s_-]+/', strtoupper(trim($category)), -1, PREG_SPLIT_NO_EMPTY);

        // Take the first word — "Hair Care" -> "HAIR"
        $prefix = $words[0] ?? 'ITEM';

        // Keep only alphanumerics, cap length
        $prefix = preg_replace('/[^A-Z0-9]/', '', $prefix);
        $prefix = substr($prefix, 0, 6);

        return $prefix !== '' ? $prefix : 'ITEM';
    }

    /**
     * Generate the next sequential SKU for a prefix.
     * Existing SKUs matching "{PREFIX}-{number}" are counted; the highest
     * number + 1 is returned, zero-padded to 3 digits.
     */
    private function generateSku(string $prefix, ?string $ignoreId = null): string
    {
        $like = $prefix.'-%';

        $query = Product::query()->where('sku', 'like', $like);

        if ($ignoreId) {
            $query->where('id', '!=', $ignoreId);
        }

        $existing = $query->pluck('sku');

        $max = 0;
        foreach ($existing as $sku) {
            if (preg_match('/^'.preg_quote($prefix, '/').'-(\d+)$/i', $sku, $m)) {
                $max = max($max, (int) $m[1]);
            }
        }

        return $prefix.'-'.str_pad((string) ($max + 1), 3, '0', STR_PAD_LEFT);
    }

    private function rules(?string $ignoreId = null, bool $isAdmin = true): array
    {
        $skuUnique = $ignoreId
            ? Rule::unique('products', 'sku')->ignore($ignoreId)
            : Rule::unique('products', 'sku');

        $rules = [
            'sku' => ['required', 'string', 'max:50', $skuUnique],
            'name' => ['required', 'string', 'min:2', 'max:150', new UniqueProductIdentity($ignoreId)],
            'category' => ['required', 'string', 'max:50'],
            'brand' => ['nullable', 'string', 'max:100'],
            'price' => ['required', 'numeric', 'min:0', 'max:9999999'],
            'cost' => ['required', 'numeric', 'min:0', 'max:9999999'],
            'unit' => ['required', 'string', 'max:20'],
            'content_amount' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'content_unit' => ['nullable', 'string', 'max:30'],
            'description' => ['nullable', 'string', 'max:500'],
            'sellable' => ['required', 'boolean'],
        ];

        if ($isAdmin) {
            $rules['stock'] = ['required', 'numeric', 'min:0', 'max:999999'];
            $rules['reorder_level'] = ['required', 'numeric', 'min:0', 'max:999999'];
        }

        return $rules;
    }

    private function attributes(bool $isAdmin = true): array
    {
        $attrs = [
            'sku' => 'SKU',
            'name' => 'product name',
            'category' => 'category',
            'brand' => 'brand',
            'price' => 'price',
            'cost' => 'cost',
            'unit' => 'unit',
            'content_amount' => 'content amount',
            'content_unit' => 'content unit',
            'description' => 'description',
            'sellable' => 'sellable status',
        ];

        if ($isAdmin) {
            $attrs['stock'] = 'stock';
            $attrs['reorder_level'] = 'reorder level';
        }

        return $attrs;
    }

    private function normalize(array $data): array
    {
        foreach (['sku', 'name', 'category', 'brand', 'unit', 'content_unit', 'description'] as $key) {
            if (array_key_exists($key, $data) && is_string($data[$key])) {
                $trimmed = trim($data[$key]);
                $data[$key] = $trimmed === '' ? null : $trimmed;
            }
        }

        return $data;
    }

    private function personName($user): string
    {
        if (! $user) {
            return '—';
        }
        $name = trim(($user->profile?->firstname ?? '').' '.($user->profile?->lastname ?? ''));

        return $name !== '' ? $name : $user->email;
    }
}
