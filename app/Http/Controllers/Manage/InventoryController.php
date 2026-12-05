<?php

namespace App\Http\Controllers\Manage;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Rules\UniqueProductIdentity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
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

        if ($sellableFilter === 'yes') {
            $query->where('sellable', true);
        } elseif ($sellableFilter === 'no') {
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
                'stock' => $p->stock,
                'reorder_level' => $p->reorder_level,
                'unit' => $p->unit,
                'description' => $p->description,
                'sellable' => (bool) $p->sellable,
                'updated_at' => $p->updated_at?->format('Y-m-d'),
            ]);

        return Inertia::render('Manage/ManageInventory', [
            'products' => $products,
            'stats' => [
                'total' => Product::count(),
                'low' => Product::lowStock()->count(),
                'out' => Product::outOfStock()->count(),
                'value' => (float) Product::query()
                    ->selectRaw('COALESCE(SUM(cost * stock), 0) as v')
                    ->value('v'),
            ],
            'categories' => ['All', 'Hair Care', 'Skin Care', 'Nail Care', 'Spa', 'Tools'],
            'filters' => [
                'q' => $search,
                'category' => $category,
                'stock' => $stockFilter,
                'sellable' => $sellableFilter,
                'sort' => $sort,
                'dir' => $dir,
            ],
        ]);
    }

    public function store(Request $request)
    {
        if (Auth::user()->role->value !== 'admin') {
            abort(403, 'Only admins can create products.');
        }

        $data = $request->validate($this->rules(), [], $this->attributes());

        $data = $this->normalize($data);

        // Admin can set sellable directly; also present on the form.
        // If missing (defensive), default to true.
        $data['sellable'] = (bool) ($data['sellable'] ?? true);

        Product::create($data);

        return back()->with('success', 'Product added successfully.');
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

        $product->update($data);

        return back()->with('success', 'Product updated successfully.');
    }

    public function adjustStock(Request $request, Product $product)
    {
        $data = $request->validate([
            'direction' => ['required', 'in:add,subtract'],
            'quantity' => ['required', 'integer', 'min:1', 'max:999999'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $direction = $data['direction'];
        $quantity = (int) $data['quantity'];

        if ($direction === 'subtract' && $quantity > $product->stock) {
            return back()->withErrors([
                'quantity' => "Cannot subtract {$quantity} — only {$product->stock} {$product->unit} in stock.",
            ]);
        }

        $newStock = $direction === 'add'
            ? $product->stock + $quantity
            : $product->stock - $quantity;

        $product->update(['stock' => $newStock]);

        $label = $direction === 'add' ? 'Added' : 'Removed';
        $preposition = $direction === 'add' ? 'to' : 'from';

        return back()->with(
            'success',
            "{$label} {$quantity} {$product->unit}(s) {$preposition} {$product->name}. New stock: {$newStock}.",
        );
    }

    public function destroy(Product $product)
    {
        if (Auth::user()->role->value !== 'admin') {
            abort(403, 'Only admins can delete products.');
        }

        $product->delete();

        return back()->with('success', 'Product deleted successfully.');
    }

    /**
     * Rules vary slightly by role:
     *  - stock + reorder_level are only required for admins.
     *  - everything else is required for both.
     */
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
            'description' => ['nullable', 'string', 'max:500'],
            'sellable' => ['required', 'boolean'],
        ];

        if ($isAdmin) {
            $rules['stock'] = ['required', 'integer', 'min:0', 'max:999999'];
            $rules['reorder_level'] = ['required', 'integer', 'min:0', 'max:999999'];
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
        foreach (['sku', 'name', 'category', 'brand', 'unit', 'description'] as $key) {
            if (array_key_exists($key, $data) && is_string($data[$key])) {
                $trimmed = trim($data[$key]);
                $data[$key] = $trimmed === '' ? null : $trimmed;
            }
        }

        return $data;
    }
}
