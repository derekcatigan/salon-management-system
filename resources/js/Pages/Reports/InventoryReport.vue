<!-- resources\js\Pages\Reports\InventoryReport.vue -->
<script setup>
import { ref, computed } from "vue";
import { Head, Link, router } from "@inertiajs/vue3";
import Layout from "@/Layouts/Layout.vue";

defineOptions({ layout: Layout });

const props = defineProps({
    summary: { type: Object, required: true },
    categoryBreakdown: { type: Array, default: () => [] },
    lowStockList: { type: Array, default: () => [] },
    outOfStockList: { type: Array, default: () => [] },
    products: { type: Object, required: true },
    categories: { type: Array, default: () => [] },
    filters: { type: Object, required: true },
});

/* ------------------------------------------------------------------ */
/* Filters                                                            */
/* ------------------------------------------------------------------ */
const search = ref(props.filters.q ?? "");
const category = ref(props.filters.category ?? "All");
const stockState = ref(props.filters.stock_state ?? "all");
const sort = ref(props.filters.sort ?? "name");
const dir = ref(props.filters.dir ?? "asc");

const stockStateOptions = [
    { value: "all", label: "All" },
    { value: "in_stock", label: "In Stock" },
    { value: "low_stock", label: "Low Stock" },
    { value: "out_of_stock", label: "Out of Stock" },
];

const sortOptions = [
    { value: "name", label: "Name" },
    { value: "sku", label: "SKU" },
    { value: "category", label: "Category" },
    { value: "stock", label: "Stock" },
    { value: "price", label: "Price" },
    { value: "reorder_level", label: "Reorder Level" },
];

function applyFilters(overrides = {}) {
    router.get(
        route("report.inventory.index"),
        {
            q: overrides.q ?? (search.value || undefined),
            category:
                overrides.category ??
                (category.value === "All" ? undefined : category.value),
            stock_state:
                overrides.stock_state ??
                (stockState.value === "all" ? undefined : stockState.value),
            sort:
                overrides.sort ??
                (sort.value === "name" ? undefined : sort.value),
            dir: overrides.dir ?? (dir.value === "asc" ? undefined : dir.value),
        },
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

function selectState(state) {
    stockState.value = state;
    applyFilters({ stock_state: state === "all" ? undefined : state });
}

function clearFilters() {
    search.value = "";
    category.value = "All";
    stockState.value = "all";
    sort.value = "name";
    dir.value = "asc";

    router.get(
        route("report.inventory.index"),
        {},
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

/* ------------------------------------------------------------------ */
/* Export                                                             */
/* ------------------------------------------------------------------ */
const exportReport = (type) => {
    const params = new URLSearchParams();
    if (search.value) params.set("q", search.value);
    if (category.value && category.value !== "All") {
        params.set("category", category.value);
    }
    if (stockState.value && stockState.value !== "all") {
        params.set("stock_state", stockState.value);
    }
    if (sort.value && sort.value !== "name") params.set("sort", sort.value);
    if (dir.value && dir.value !== "asc") params.set("dir", dir.value);

    const routeName =
        type === "excel"
            ? "report.inventory.export.excel"
            : "report.inventory.export.pdf";

    window.location.href = `${route(routeName)}?${params.toString()}`;
};

function toggleSort(field) {
    if (sort.value === field) {
        dir.value = dir.value === "asc" ? "desc" : "asc";
    } else {
        sort.value = field;
        dir.value = "asc";
    }
    applyFilters();
}

/* Search debounce */
let searchTimer = null;
function onSearchInput(val) {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => applyFilters({ q: val }), 350);
}

/* ------------------------------------------------------------------ */
/* Helpers                                                            */
/* ------------------------------------------------------------------ */
function money(n) {
    return (
        "₱" +
        Number(n || 0).toLocaleString("en-PH", {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2,
        })
    );
}

function number(n) {
    return Number(n || 0).toLocaleString("en-PH");
}

const stateBadgeClass = (state) => {
    switch (state) {
        case "out_of_stock":
            return "badge-error";
        case "low_stock":
            return "badge-warning";
        default:
            return "badge-success";
    }
};

const stateLabel = (state) => {
    switch (state) {
        case "out_of_stock":
            return "Out of Stock";
        case "low_stock":
            return "Low Stock";
        default:
            return "In Stock";
    }
};

const hasProducts = computed(() => (props.products?.data ?? []).length > 0);
</script>

<template>
    <Head title="Inventory Report" />

    <div class="mx-auto max-w-7xl space-y-4 p-3 sm:p-5 lg:p-6">
        <!-- Header -->
        <div
            class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between"
        >
            <div>
                <div class="flex items-center gap-2 mb-1">
                    <Link
                        :href="route('report.view.index')"
                        class="btn btn-xs btn-ghost rounded-full -ml-2"
                    >
                        <i
                            class="hgi hgi-stroke hgi-rounded hgi-arrow-left-01"
                        ></i>
                        Reports
                    </Link>
                </div>
                <h1 class="text-lg font-bold sm:text-xl">Inventory Report</h1>
                <p class="text-xs opacity-60">
                    Stock levels, low stock alerts, and total inventory value.
                </p>
            </div>

            <!-- Export buttons -->
            <div class="flex gap-2 shrink-0">
                <button
                    type="button"
                    class="btn btn-sm shadow gap-2"
                    @click="exportReport('excel')"
                >
                    <i
                        class="hgi hgi-stroke hgi-rounded hgi-file-spreadsheet"
                    ></i>
                    Excel
                </button>
                <button
                    type="button"
                    class="btn btn-sm shadow gap-2"
                    @click="exportReport('pdf')"
                >
                    <i class="hgi hgi-stroke hgi-rounded hgi-pdf-02"></i>
                    PDF
                </button>
            </div>
        </div>

        <!-- Summary tiles -->
        <div class="grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-5">
            <div class="rounded-xl bg-base-100/60 p-3 sm:p-4">
                <p
                    class="text-[10px] uppercase tracking-wider opacity-60 font-medium"
                >
                    Products
                </p>
                <p class="text-xl font-bold mt-1">
                    {{ number(summary.total_products) }}
                </p>
                <p class="text-[10px] opacity-60 mt-1">
                    {{ number(summary.total_stock) }} units ·
                    {{ number(summary.sellable_count) }} sellable ·
                    {{ number(summary.non_sellable_count) }} non-sellable
                </p>
            </div>
            <div class="rounded-xl bg-base-100/60 p-3 sm:p-4">
                <p
                    class="text-[10px] uppercase tracking-wider opacity-60 font-medium"
                >
                    Total Value
                </p>
                <p class="text-xl font-bold text-primary mt-1">
                    {{ money(summary.total_value) }}
                </p>
                <p class="text-[10px] opacity-60 mt-1">
                    Cost: {{ money(summary.total_cost) }}
                </p>
            </div>
            <div class="rounded-xl bg-base-100/60 p-3 sm:p-4">
                <p
                    class="text-[10px] uppercase tracking-wider opacity-60 font-medium"
                >
                    Potential Profit
                </p>
                <p class="text-xl font-bold text-success mt-1">
                    {{ money(summary.potential_profit) }}
                </p>
            </div>
            <div
                class="rounded-xl bg-warning/10 border border-warning/30 p-3 sm:p-4"
            >
                <p
                    class="text-[10px] uppercase tracking-wider opacity-70 font-medium"
                >
                    Low Stock
                </p>
                <p class="text-xl font-bold text-warning-content mt-1">
                    {{ number(summary.low_stock) }}
                </p>
                <button
                    type="button"
                    class="text-[10px] underline underline-offset-2 mt-1 opacity-70 hover:opacity-100"
                    @click="selectState('low_stock')"
                >
                    View items
                </button>
            </div>
            <div
                class="rounded-xl bg-error/10 border border-error/30 p-3 sm:p-4"
            >
                <p
                    class="text-[10px] uppercase tracking-wider opacity-70 font-medium"
                >
                    Out of Stock
                </p>
                <p class="text-xl font-bold text-error-content mt-1">
                    {{ number(summary.out_of_stock) }}
                </p>
                <button
                    type="button"
                    class="text-[10px] underline underline-offset-2 mt-1 opacity-70 hover:opacity-100"
                    @click="selectState('out_of_stock')"
                >
                    View items
                </button>
            </div>
        </div>

        <!-- Filters -->
        <div class="rounded-xl bg-base-100/60 p-3 sm:p-4 space-y-3">
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <div class="form-control">
                    <label class="label py-0.5">
                        <span class="label-text text-xs">Search</span>
                    </label>
                    <input
                        v-model="search"
                        type="text"
                        placeholder="Name, SKU, brand…"
                        class="input input-sm input-bordered w-full text-xs"
                        @input="onSearchInput($event.target.value)"
                    />
                </div>

                <div class="form-control">
                    <label class="label py-0.5">
                        <span class="label-text text-xs">Category</span>
                    </label>
                    <select
                        v-model="category"
                        class="select select-sm select-bordered w-full text-xs"
                        @change="applyFilters()"
                    >
                        <option v-for="c in categories" :key="c" :value="c">
                            {{ c }}
                        </option>
                    </select>
                </div>

                <div class="form-control">
                    <label class="label py-0.5">
                        <span class="label-text text-xs">Stock State</span>
                    </label>
                    <select
                        v-model="stockState"
                        class="select select-sm select-bordered w-full text-xs"
                        @change="applyFilters()"
                    >
                        <option
                            v-for="opt in stockStateOptions"
                            :key="opt.value"
                            :value="opt.value"
                        >
                            {{ opt.label }}
                        </option>
                    </select>
                </div>

                <div class="flex items-end gap-2">
                    <button
                        type="button"
                        class="btn btn-sm btn-ghost flex-1"
                        @click="clearFilters"
                    >
                        Clear
                    </button>
                </div>
            </div>
        </div>

        <!-- Split: low stock + out of stock -->
        <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
            <!-- Low stock -->
            <div class="rounded-xl bg-base-100/60 p-3 sm:p-4">
                <div class="flex items-center justify-between mb-3">
                    <h2 class="text-sm font-bold flex items-center gap-2">
                        <i
                            class="hgi hgi-stroke hgi-rounded hgi-alert-01 text-warning"
                        ></i>
                        Low Stock Alerts
                    </h2>
                    <span
                        class="badge badge-sm badge-warning"
                        v-if="lowStockList.length"
                    >
                        {{ lowStockList.length }} shown
                    </span>
                </div>

                <div
                    v-if="!lowStockList.length"
                    class="flex h-24 items-center justify-center text-xs opacity-60"
                >
                    No low-stock items. Everything is above its reorder level.
                </div>

                <div v-else class="space-y-2">
                    <div
                        v-for="p in lowStockList"
                        :key="p.id"
                        class="flex items-start justify-between gap-2 rounded-lg bg-base-200/40 p-2"
                    >
                        <div class="min-w-0 flex-1">
                            <p class="text-xs font-medium truncate">
                                {{ p.name }}
                            </p>
                            <p class="text-[10px] opacity-60">
                                {{ p.sku }} · {{ p.category }}
                            </p>
                        </div>
                        <div class="text-right shrink-0">
                            <p class="text-xs font-bold text-warning">
                                {{ p.stock }} / {{ p.reorder_level }}
                                <span
                                    class="text-[10px] font-normal opacity-60"
                                >
                                    {{ p.unit }}
                                </span>
                            </p>
                            <p class="text-[10px] opacity-60">Reorder soon</p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Out of stock -->
            <div class="rounded-xl bg-base-100/60 p-3 sm:p-4">
                <div class="flex items-center justify-between mb-3">
                    <h2 class="text-sm font-bold flex items-center gap-2">
                        <i
                            class="hgi hgi-stroke hgi-rounded hgi-alert-02 text-error"
                        ></i>
                        Out of Stock
                    </h2>
                    <span
                        class="badge badge-sm badge-error"
                        v-if="outOfStockList.length"
                    >
                        {{ outOfStockList.length }} shown
                    </span>
                </div>

                <div
                    v-if="!outOfStockList.length"
                    class="flex h-24 items-center justify-center text-xs opacity-60"
                >
                    No products are out of stock. Nice.
                </div>

                <div v-else class="space-y-2">
                    <div
                        v-for="p in outOfStockList"
                        :key="p.id"
                        class="flex items-start justify-between gap-2 rounded-lg bg-base-200/40 p-2"
                    >
                        <div class="min-w-0 flex-1">
                            <p class="text-xs font-medium truncate">
                                {{ p.name }}
                            </p>
                            <p class="text-[10px] opacity-60">
                                {{ p.sku }} · {{ p.category }}
                            </p>
                        </div>
                        <div class="text-right shrink-0">
                            <p class="text-xs font-bold text-error">
                                0
                                <span
                                    class="text-[10px] font-normal opacity-60"
                                >
                                    {{ p.unit }}
                                </span>
                            </p>
                            <p class="text-[10px] opacity-60">Restock now</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Category breakdown -->
        <div class="rounded-xl bg-base-100/60 p-3 sm:p-4">
            <div class="flex items-center justify-between mb-3">
                <h2 class="text-sm font-bold">By Category</h2>
                <span class="text-[11px] opacity-60">
                    {{ categoryBreakdown.length }} categories
                </span>
            </div>

            <div
                v-if="!categoryBreakdown.length"
                class="flex h-24 items-center justify-center text-xs opacity-60"
            >
                No categories yet.
            </div>

            <div v-else class="overflow-x-auto">
                <table class="table table-sm w-full">
                    <thead>
                        <tr class="text-[11px] uppercase opacity-70">
                            <th>Category</th>
                            <th class="text-center">Products</th>
                            <th class="text-center">Total Stock</th>
                            <th class="text-right">Total Value</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="c in categoryBreakdown"
                            :key="c.category"
                            class="hover:bg-base-200/40"
                        >
                            <td class="text-xs font-medium">
                                {{ c.category }}
                            </td>
                            <td class="text-center text-xs">
                                {{ number(c.count) }}
                            </td>
                            <td class="text-center text-xs">
                                {{ number(c.total_stock) }}
                            </td>
                            <td
                                class="text-right text-xs font-semibold text-primary"
                            >
                                {{ money(c.total_value) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- All products -->
        <div class="rounded-xl bg-base-100/60 p-3 sm:p-4">
            <div class="flex items-center justify-between mb-3">
                <h2 class="text-sm font-bold">All Products</h2>
                <span class="text-[11px] opacity-60">
                    {{ products.total }} total
                </span>
            </div>

            <div
                v-if="!hasProducts"
                class="flex h-32 items-center justify-center text-xs opacity-60"
            >
                No products match your filters.
            </div>

            <div v-else class="overflow-x-auto">
                <table class="table table-sm w-full">
                    <thead>
                        <tr class="text-[11px] uppercase opacity-70">
                            <th
                                class="cursor-pointer select-none"
                                @click="toggleSort('name')"
                            >
                                Product
                                <span
                                    v-if="sort === 'name'"
                                    class="text-[9px]"
                                    >{{ dir === "asc" ? "▲" : "▼" }}</span
                                >
                            </th>
                            <th
                                class="hidden sm:table-cell cursor-pointer select-none"
                                @click="toggleSort('category')"
                            >
                                Category
                            </th>
                            <th
                                class="cursor-pointer select-none"
                                @click="toggleSort('stock')"
                            >
                                Stock
                                <span
                                    v-if="sort === 'stock'"
                                    class="text-[9px]"
                                    >{{ dir === "asc" ? "▲" : "▼" }}</span
                                >
                            </th>
                            <th class="hidden md:table-cell">State</th>
                            <th
                                class="text-right cursor-pointer select-none"
                                @click="toggleSort('price')"
                            >
                                Price
                                <span
                                    v-if="sort === 'price'"
                                    class="text-[9px]"
                                    >{{ dir === "asc" ? "▲" : "▼" }}</span
                                >
                            </th>
                            <th class="text-right hidden md:table-cell">
                                Stock Value
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="p in products.data"
                            :key="p.id"
                            class="hover:bg-base-200/40"
                        >
                            <td class="text-xs">
                                <p class="font-medium truncate max-w-40">
                                    {{ p.name }}
                                </p>
                                <p class="text-[10px] opacity-60">
                                    {{ p.sku }}
                                </p>
                            </td>
                            <td class="text-xs hidden sm:table-cell">
                                {{ p.category }}
                            </td>
                            <td class="text-xs">
                                <span
                                    :class="{
                                        'text-error font-bold': p.stock === 0,
                                        'text-warning font-bold':
                                            p.stock > 0 &&
                                            p.stock <= p.reorder_level,
                                    }"
                                >
                                    {{ number(p.stock) }}
                                </span>
                                <span class="text-[10px] opacity-60 ml-1">
                                    {{ p.unit }}
                                </span>
                            </td>
                            <td class="hidden md:table-cell">
                                <span
                                    class="badge badge-sm rounded-full"
                                    :class="stateBadgeClass(p.state)"
                                >
                                    {{ stateLabel(p.state) }}
                                </span>
                            </td>
                            <td class="text-right text-xs font-semibold">
                                {{ money(p.price) }}
                            </td>
                            <td
                                class="text-right text-xs hidden md:table-cell text-primary"
                            >
                                {{ money(p.stock_value) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Pagination -->
            <div
                v-if="products.links && products.links.length > 3"
                class="mt-4 flex justify-center"
            >
                <div class="join">
                    <component
                        :is="link.url ? 'a' : 'span'"
                        v-for="(link, i) in products.links"
                        :key="i"
                        :href="link.url || '#'"
                        class="join-item btn btn-sm"
                        :class="{
                            'btn-active btn-primary': link.active,
                            'btn-disabled': !link.url,
                        }"
                        v-html="link.label"
                    />
                </div>
            </div>
        </div>
    </div>
</template>
