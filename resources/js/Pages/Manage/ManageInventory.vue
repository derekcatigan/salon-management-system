<!-- resources/js/Pages/Manage/ManageInventory.vue -->
<script setup>
import { ref, computed, watch, nextTick } from "vue";
import { router, useForm, usePage } from "@inertiajs/vue3";
import { toast } from "vue-sonner";
import Layout from "@/Layouts/Layout.vue";

defineOptions({ layout: Layout });

const page = usePage();
const isAdmin = computed(() => page.props.auth?.role === "Admin");

const props = defineProps({
    products: { type: Object, required: true },
    stats: { type: Object, required: true },
    categories: { type: Array, required: true },
    filters: { type: Object, required: true },
});

/* Filters */
const search = ref(props.filters.q ?? "");
const category = ref(props.filters.category ?? "All");
const stockFilter = ref(props.filters.stock ?? "all");
const sort = ref(props.filters.sort ?? "name");
const dir = ref(props.filters.dir ?? "asc");
const activeTab = ref(props.filters.tab ?? "sellable");

let debounce = null;
function applyFilters() {
    clearTimeout(debounce);
    debounce = setTimeout(() => {
        router.get(
            route("manage.inventory"),
            {
                q: search.value || undefined,
                category: category.value !== "All" ? category.value : undefined,
                stock:
                    stockFilter.value !== "all" ? stockFilter.value : undefined,
                sort: sort.value,
                dir: dir.value,
                tab: activeTab.value,
            },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    }, 300);
}

watch([search, category, stockFilter], applyFilters);

function selectTab(tab) {
    activeTab.value = tab;
    applyFilters();
}

function toggleSort(field) {
    if (sort.value === field) {
        dir.value = dir.value === "asc" ? "desc" : "asc";
    } else {
        sort.value = field;
        dir.value = "asc";
    }
    applyFilters();
}

/* Create / Edit modal — MUST come before any watcher that reads `form` */
const showFormModal = ref(false);
const editingProduct = ref(null);

const form = useForm({
    sku: "",
    name: "",
    category: "",
    brand: "",
    price: 0,
    cost: 0,
    stock: 0,
    reorder_level: 10,
    sellable: true,
    unit: "pc",
    content_amount: null,
    content_unit: null,
    description: "",
});

const isEditing = computed(() => !!editingProduct.value);

/* SKU auto-generation */
const generatingSku = ref(false);

watch(
    () => form.category,
    (newCat, oldCat) => {
        // Only auto-fill on first category pick when creating a new product
        if (!isEditing.value && newCat && !oldCat && !form.sku) {
            generateSku();
        }
    },
);

async function generateSku() {
    if (!form.category) {
        toast.error("Pick a category first.");
        return;
    }

    generatingSku.value = true;
    try {
        const res = await window.axios.get(route("manage.inventory.next_sku"), {
            params: {
                category: form.category,
                ignore_id: editingProduct.value?.id,
            },
            headers: { Accept: "application/json" },
        });

        if (res.data.sku) {
            form.sku = res.data.sku;
            toast.success(`SKU generated: ${res.data.sku}`);
        } else {
            toast.error("Could not generate a SKU for that category.");
        }
    } catch (e) {
        toast.error("Failed to generate SKU.");
    } finally {
        generatingSku.value = false;
    }
}

function openCreateModal() {
    editingProduct.value = null;
    form.reset();
    form.clearErrors();
    form.sellable = true;
    form.unit = "pc";
    form.stock = 0;
    form.reorder_level = 10;
    form.content_amount = null;
    form.content_unit = null;
    showFormModal.value = true;
}

function openEditModal(product) {
    editingProduct.value = product;
    form.sku = product.sku;
    form.name = product.name;
    form.category = product.category;
    form.brand = product.brand ?? "";
    form.price = product.price;
    form.cost = product.cost;
    form.stock = product.stock;
    form.reorder_level = product.reorder_level;
    form.sellable = product.sellable ?? true;
    form.unit = product.unit;
    form.content_amount = product.content_amount ?? null;
    form.content_unit = product.content_unit ?? null;
    form.description = product.description ?? "";
    form.clearErrors();
    showFormModal.value = true;
}

function closeFormModal() {
    showFormModal.value = false;
    editingProduct.value = null;
    form.reset();
    form.clearErrors();
}

function submitForm() {
    const payload = { ...form.data() };
    if (!isAdmin.value) {
        delete payload.stock;
        delete payload.reorder_level;
    }

    const opts = {
        preserveScroll: true,
        onSuccess: () => closeFormModal(),
        onError: (errors) =>
            Object.values(errors).forEach((e) => toast.error(e)),
    };

    if (isEditing.value) {
        router.put(
            route("manage.inventory.update", editingProduct.value.id),
            payload,
            opts,
        );
    } else {
        router.post(route("manage.inventory.store"), payload, opts);
    }
}

/* Delete */
const showDeleteModal = ref(false);
const deletingProduct = ref(null);
const deleting = ref(false);

function openDeleteModal(product) {
    deletingProduct.value = product;
    showDeleteModal.value = true;
}
function closeDeleteModal() {
    showDeleteModal.value = false;
    deletingProduct.value = null;
}
function confirmDelete() {
    if (!deletingProduct.value) return;
    deleting.value = true;

    router.delete(route("manage.inventory.destroy", deletingProduct.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            closeDeleteModal();
            toast.success("Product deleted.");
        },
        onError: () => toast.error("Failed to delete product."),
        onFinish: () => (deleting.value = false),
    });
}

/* Stock adjust modal */
const showAdjustModal = ref(false);
const adjustingProduct = ref(null);
const adjustDirection = ref("add");
const adjustQuantity = ref(1);
const adjustReason = ref("");
const adjustReference = ref("");
const adjustNotes = ref("");
const adjusting = ref(false);

function openAdjustModal(product, direction) {
    adjustingProduct.value = product;
    adjustDirection.value = direction;
    adjustQuantity.value = 1;
    adjustReason.value = "";
    adjustReference.value = "";
    adjustNotes.value = "";
    showAdjustModal.value = true;
}
function closeAdjustModal() {
    showAdjustModal.value = false;
    adjustingProduct.value = null;
}
function submitAdjust() {
    if (!adjustingProduct.value) return;

    if (
        adjustDirection.value === "usage" &&
        !adjustingProduct.value.content_amount
    ) {
        toast.error("This product has no content amount set. Edit it first.");
        return;
    }

    adjusting.value = true;

    router.post(
        route("manage.inventory.adjust", adjustingProduct.value.id),
        {
            direction: adjustDirection.value,
            quantity: adjustQuantity.value,
            reason: adjustReason.value || null,
            reference: adjustReference.value || null,
            notes: adjustNotes.value || null,
        },
        {
            preserveScroll: true,
            onSuccess: () => closeAdjustModal(),
            onError: (errors) =>
                Object.values(errors).forEach((e) => toast.error(e)),
            onFinish: () => (adjusting.value = false),
        },
    );
}

const adjustLabel = computed(
    () =>
        ({
            add: "Add Stock",
            subtract: "Remove Stock",
            usage: "Record Usage",
            correction: "Set Stock to",
        })[adjustDirection.value],
);

const adjustUnit = computed(() => {
    const p = adjustingProduct.value;
    if (!p) return "";
    if (adjustDirection.value === "usage") return p.content_unit || "ml";
    return p.unit || "pc";
});

const newStockPreview = computed(() => {
    const p = adjustingProduct.value;
    if (!p) return 0;
    const q = Number(adjustQuantity.value || 0);
    if (adjustDirection.value === "add") return round(p.stock + q);
    if (adjustDirection.value === "subtract")
        return Math.max(0, round(p.stock - q));
    if (adjustDirection.value === "correction") return round(q);
    if (adjustDirection.value === "usage") {
        const per = Number(p.content_amount || 1);
        return Math.max(0, round(p.stock - q / per));
    }
    return p.stock;
});

function round(n) {
    return Math.round((n + Number.EPSILON) * 1000) / 1000;
}

/* Stock history modal */
const showHistoryModal = ref(false);
const historyProduct = ref(null);
const historyMovements = ref([]);
const historyLoading = ref(false);

async function openHistoryModal(product) {
    historyProduct.value = product;
    historyMovements.value = [];
    showHistoryModal.value = true;
    historyLoading.value = true;

    try {
        const res = await window.axios.get(
            route("manage.inventory.history", product.id),
            { headers: { Accept: "application/json" } },
        );
        historyProduct.value = res.data.product;
        historyMovements.value = res.data.movements;
    } catch (e) {
        toast.error("Failed to load stock history.");
        showHistoryModal.value = false;
    } finally {
        historyLoading.value = false;
    }
}
function closeHistoryModal() {
    showHistoryModal.value = false;
    historyProduct.value = null;
    historyMovements.value = [];
}

/* Helpers */
function money(n) {
    return (
        "₱" +
        Number(n).toLocaleString("en-PH", {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2,
        })
    );
}

function stockBadge(p) {
    if (p.stock <= 0) return { label: "Out of Stock", class: "badge-error" };
    if (p.stock <= p.reorder_level)
        return { label: "Low Stock", class: "badge-warning" };
    return { label: "In Stock", class: "badge-success" };
}

function stockBarColor(p) {
    if (p.stock <= 0) return "bg-error";
    if (p.stock <= p.reorder_level) return "bg-warning";
    return "bg-success";
}

function stockBarWidth(p) {
    const max = Math.max(p.reorder_level * 5, 1);
    return Math.min(100, (p.stock / max) * 100) + "%";
}

function movementLabel(type) {
    return (
        {
            in: "Stock In",
            out: "Stock Out",
            usage: "Used",
            correction: "Correction",
        }[type] || type
    );
}

function movementBadgeClass(type) {
    return (
        {
            in: "badge-success",
            out: "badge-error",
            usage: "badge-warning",
            correction: "badge-ghost",
        }[type] || "badge-ghost"
    );
}
</script>

<template>
    <div class="mx-auto max-w-7xl space-y-4 p-3 sm:p-5 lg:p-6">
        <!-- Header -->
        <div
            class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
        >
            <div>
                <h1 class="text-lg font-bold sm:text-xl">
                    Inventory Management
                </h1>
                <p class="text-xs opacity-60">
                    Track stock, record usage, and manage your salon products.
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <button
                    v-if="isAdmin"
                    type="button"
                    class="btn btn-xs sm:btn-sm btn-secondary"
                    @click="openCreateModal"
                >
                    <svg
                        class="h-3.5 w-3.5"
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="2"
                    >
                        <path d="M12 5v14M5 12h14" />
                    </svg>
                    Add Product
                </button>
            </div>
        </div>

        <!-- Stats -->
        <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
            <div class="rounded-xl bg-base-100/60 p-3 sm:p-4">
                <span class="text-[10px] font-medium uppercase opacity-60"
                    >Total Products</span
                >
                <p class="mt-1 text-xl font-bold sm:text-2xl">
                    {{ stats.total }}
                </p>
            </div>
            <div class="rounded-xl bg-base-100/60 p-3 sm:p-4">
                <span class="text-[10px] font-medium uppercase opacity-60"
                    >Low Stock</span
                >
                <p class="mt-1 text-xl font-bold text-warning sm:text-2xl">
                    {{ stats.low }}
                </p>
            </div>
            <div class="rounded-xl bg-base-100/60 p-3 sm:p-4">
                <span class="text-[10px] font-medium uppercase opacity-60"
                    >Out of Stock</span
                >
                <p class="mt-1 text-xl font-bold text-error sm:text-2xl">
                    {{ stats.out }}
                </p>
            </div>
            <div class="rounded-xl bg-base-100/60 p-3 sm:p-4">
                <span class="text-[10px] font-medium uppercase opacity-60"
                    >Total Value</span
                >
                <p class="mt-1 text-xl font-bold sm:text-2xl">
                    {{ money(stats.value) }}
                </p>
            </div>
        </div>

        <!-- Tabs + filters -->
        <div class="rounded-xl bg-base-100/60 p-3 sm:p-4 space-y-3">
            <div class="flex flex-wrap items-center gap-2">
                <button
                    type="button"
                    class="btn btn-sm rounded-full normal-case"
                    :class="
                        activeTab === 'sellable'
                            ? 'btn-primary'
                            : 'btn-ghost border border-base-300'
                    "
                    @click="selectTab('sellable')"
                >
                    Sellable ({{ stats.sellable }})
                </button>
                <button
                    type="button"
                    class="btn btn-sm rounded-full normal-case"
                    :class="
                        activeTab === 'nonsellable'
                            ? 'btn-primary'
                            : 'btn-ghost border border-base-300'
                    "
                    @click="selectTab('nonsellable')"
                >
                    Non-sellable ({{ stats.nonsellable }})
                </button>
                <button
                    type="button"
                    class="btn btn-sm rounded-full normal-case"
                    :class="
                        activeTab === 'all'
                            ? 'btn-primary'
                            : 'btn-ghost border border-base-300'
                    "
                    @click="selectTab('all')"
                >
                    All ({{ stats.total }})
                </button>
            </div>

            <div
                class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between"
            >
                <div class="flex w-full items-center gap-2 lg:max-w-md">
                    <input
                        v-model="search"
                        type="text"
                        class="input input-sm input-bordered w-full text-xs"
                        placeholder="Search by name, SKU, brand…"
                    />
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <select
                        v-model="category"
                        class="select select-sm select-bordered text-xs"
                    >
                        <option v-for="c in categories" :key="c" :value="c">
                            {{ c }}
                        </option>
                    </select>

                    <select
                        v-model="stockFilter"
                        class="select select-sm select-bordered text-xs"
                    >
                        <option value="all">All Stock</option>
                        <option value="in">In Stock</option>
                        <option value="low">Low Stock</option>
                        <option value="out">Out of Stock</option>
                    </select>

                    <select
                        v-model="sort"
                        class="select select-sm select-bordered text-xs"
                        @change="applyFilters"
                    >
                        <option value="name">Sort: Name</option>
                        <option value="sku">Sort: SKU</option>
                        <option value="price">Sort: Price</option>
                        <option value="stock">Sort: Stock</option>
                        <option value="created_at">Sort: Newest</option>
                    </select>
                </div>
            </div>
        </div>

        <!-- Empty state -->
        <div
            v-if="!products.data.length"
            class="rounded-xl bg-base-100/60 p-10 text-center"
        >
            <svg
                class="mx-auto h-10 w-10 opacity-30"
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                stroke-width="1.5"
            >
                <path
                    d="m7.5 4.27 9 5.15M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"
                />
                <path d="m3.3 7 8.7 5 8.7-5M12 22V12" />
            </svg>
            <p class="mt-3 text-sm font-medium">No products found</p>
            <p class="mt-1 text-xs opacity-60">
                Try adjusting your search or filters.
            </p>
        </div>

        <!-- Grid -->
        <div
            v-else
            class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4"
        >
            <div
                v-for="p in products.data"
                :key="p.id"
                class="flex flex-col rounded-xl bg-base-100/60 p-3 sm:p-4 transition hover:shadow-md"
            >
                <div class="flex items-start justify-between gap-2">
                    <div
                        class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-sm font-semibold text-primary"
                    >
                        {{ p.name.charAt(0).toUpperCase() }}
                    </div>
                    <span class="badge badge-sm" :class="stockBadge(p).class">
                        {{ stockBadge(p).label }}
                    </span>
                </div>

                <div class="mt-3 min-w-0 flex-1">
                    <h3 class="truncate text-sm font-semibold">{{ p.name }}</h3>
                    <p class="mt-0.5 truncate text-[10px] opacity-60">
                        {{ p.sku }}
                        <span v-if="p.brand"> · {{ p.brand }}</span>
                    </p>
                    <div class="mt-2 flex flex-wrap gap-1">
                        <span class="badge badge-ghost badge-sm">{{
                            p.category
                        }}</span>
                        <span
                            v-if="!p.sellable"
                            class="badge badge-ghost badge-sm"
                            >Not sellable</span
                        >
                    </div>
                </div>

                <!-- Stock bar -->
                <div class="mt-3">
                    <div
                        class="flex items-center justify-between text-[10px] opacity-60"
                    >
                        <span>Stock</span>
                        <span>
                            {{ p.stock }} {{ p.unit }} · reorder at
                            {{ p.reorder_level }}
                        </span>
                    </div>
                    <div
                        class="mt-1 h-1.5 w-full overflow-hidden rounded-full bg-base-300"
                    >
                        <div
                            class="h-full rounded-full transition-all"
                            :class="stockBarColor(p)"
                            :style="{ width: stockBarWidth(p) }"
                        ></div>
                    </div>
                    <p
                        v-if="p.remaining_content !== null"
                        class="mt-1 text-[10px] opacity-60"
                    >
                        Remaining content: {{ p.remaining_content }}
                        {{ p.content_unit }}
                    </p>
                </div>

                <div class="mt-3 flex items-end justify-between gap-2">
                    <div>
                        <p class="text-[10px] uppercase opacity-60">Price</p>
                        <p class="text-sm font-bold">{{ money(p.price) }}</p>
                    </div>
                    <div class="text-right">
                        <p class="text-[10px] uppercase opacity-60">Cost</p>
                        <p class="text-xs">{{ money(p.cost) }}</p>
                    </div>
                </div>

                <!-- Quick actions -->
                <div class="mt-3 border-t border-base-200/70 pt-3 space-y-2">
                    <div class="grid grid-cols-4 gap-1">
                        <button
                            type="button"
                            class="btn btn-xs btn-success btn-outline"
                            title="Add stock"
                            @click="openAdjustModal(p, 'add')"
                        >
                            +
                        </button>
                        <button
                            type="button"
                            class="btn btn-xs btn-error btn-outline"
                            title="Remove stock"
                            :disabled="p.stock <= 0"
                            @click="openAdjustModal(p, 'subtract')"
                        >
                            −
                        </button>
                        <button
                            type="button"
                            class="btn btn-xs btn-warning btn-outline"
                            title="Record usage"
                            :disabled="!p.content_amount"
                            @click="openAdjustModal(p, 'usage')"
                        >
                            Use
                        </button>
                        <button
                            type="button"
                            class="btn btn-xs btn-ghost"
                            title="Stock history"
                            @click="openHistoryModal(p)"
                        >
                            <svg
                                class="h-3.5 w-3.5"
                                viewBox="0 0 24 24"
                                fill="none"
                                stroke="currentColor"
                                stroke-width="2"
                            >
                                <path
                                    d="M12 8v4l3 3M12 2a10 10 0 1 0 10 10A10 10 0 0 0 12 2z"
                                />
                            </svg>
                        </button>
                    </div>
                    <div class="flex justify-end gap-1">
                        <button
                            type="button"
                            class="btn btn-xs btn-ghost"
                            title="Edit"
                            @click="openEditModal(p)"
                        >
                            <svg
                                class="h-3.5 w-3.5"
                                viewBox="0 0 24 24"
                                fill="none"
                                stroke="currentColor"
                                stroke-width="2"
                            >
                                <path
                                    d="M12 20h9M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4 12.5-12.5z"
                                />
                            </svg>
                        </button>
                        <button
                            v-if="isAdmin"
                            type="button"
                            class="btn btn-xs btn-ghost text-error"
                            title="Delete"
                            @click="openDeleteModal(p)"
                        >
                            <svg
                                class="h-3.5 w-3.5"
                                viewBox="0 0 24 24"
                                fill="none"
                                stroke="currentColor"
                                stroke-width="2"
                            >
                                <path
                                    d="M3 6h18M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"
                                />
                            </svg>
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Pagination -->
        <div
            v-if="products.data.length"
            class="flex flex-col items-center justify-between gap-3 rounded-xl bg-base-100/60 p-3 text-xs sm:flex-row sm:p-4"
        >
            <p class="opacity-60">
                Showing <span class="font-medium">{{ products.from }}</span> to
                <span class="font-medium">{{ products.to }}</span> of
                <span class="font-medium">{{ products.total }}</span> products
            </p>
            <div class="join">
                <template v-for="(link, i) in products.links" :key="i">
                    <button
                        v-if="link.label === '...'"
                        class="btn btn-xs sm:btn-sm join-item btn-disabled"
                    >
                        …
                    </button>
                    <button
                        v-else
                        class="btn btn-xs sm:btn-sm join-item"
                        :class="{
                            'btn-active': link.active,
                            'btn-disabled': !link.url,
                        }"
                        :disabled="!link.url"
                        @click="
                            link.url &&
                            router.visit(link.url, { preserveScroll: true })
                        "
                        v-html="link.label"
                    />
                </template>
            </div>
        </div>
    </div>

    <!-- ============= Create / Edit modal ============= -->
    <dialog class="modal" :class="{ 'modal-open': showFormModal }">
        <div
            class="modal-box w-11/12 max-w-2xl p-4 sm:p-6 max-h-[90vh] overflow-y-auto"
        >
            <div class="flex items-center justify-between mb-1">
                <h3 class="text-sm font-bold flex items-center gap-2">
                    <span
                        class="badge badge-xs"
                        :class="isEditing ? 'badge-primary' : 'badge-secondary'"
                    ></span>
                    {{ isEditing ? "Edit Product" : "Add New Product" }}
                </h3>
                <button
                    type="button"
                    class="btn btn-xs btn-circle btn-ghost"
                    @click="closeFormModal"
                >
                    ✕
                </button>
            </div>
            <div class="divider my-1"></div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div class="form-control sm:col-span-2">
                    <label class="label py-0.5"
                        ><span class="label-text text-xs"
                            >Product Name</span
                        ></label
                    >
                    <input
                        v-model="form.name"
                        type="text"
                        class="input input-sm input-bordered w-full text-xs"
                        :class="{ 'input-error': form.errors.name }"
                        placeholder="e.g. Argan Oil Shampoo 250ml"
                    />
                    <label v-if="form.errors.name" class="label py-0.5">
                        <span class="label-text-alt text-[10px] text-error">{{
                            form.errors.name
                        }}</span>
                    </label>
                </div>

                <div class="form-control">
                    <label
                        class="label py-0.5 flex items-center justify-between"
                    >
                        <span class="label-text text-xs">SKU</span>
                        <button
                            type="button"
                            class="btn btn-ghost btn-xs rounded-md normal-case text-[10px] gap-1"
                            :disabled="!form.category || generatingSku"
                            :title="
                                !form.category
                                    ? 'Pick a category first'
                                    : 'Auto-generate SKU from category'
                            "
                            @click="generateSku"
                        >
                            <span
                                v-if="generatingSku"
                                class="loading loading-spinner loading-xs"
                            ></span>
                            <svg
                                v-else
                                class="h-3 w-3"
                                viewBox="0 0 24 24"
                                fill="none"
                                stroke="currentColor"
                                stroke-width="2"
                            >
                                <path
                                    d="M21 12a9 9 0 1 1-9-9c2.52 0 4.93 1 6.74 2.74L21 8M21 3v5h-5"
                                />
                            </svg>
                            Generate
                        </button>
                    </label>
                    <input
                        v-model="form.sku"
                        type="text"
                        class="input input-sm input-bordered w-full text-xs uppercase"
                        :class="{ 'input-error': form.errors.sku }"
                        placeholder="HAIR-001"
                    />
                    <label v-if="form.errors.sku" class="label py-0.5">
                        <span class="label-text-alt text-[10px] text-error">{{
                            form.errors.sku
                        }}</span>
                    </label>
                    <p
                        v-if="form.category"
                        class="text-[10px] opacity-60 mt-0.5"
                    >
                        Auto-generated prefix will be
                        <span class="font-mono font-semibold">
                            {{
                                form.category
                                    .split(/[\s_-]+/)[0]
                                    .toUpperCase()
                                    .slice(0, 6)
                            }}-###
                        </span>
                    </p>
                </div>

                <div class="form-control">
                    <label class="label py-0.5"
                        ><span class="label-text text-xs">Category</span></label
                    >
                    <select
                        v-model="form.category"
                        class="select select-sm select-bordered w-full text-xs"
                        :class="{ 'select-error': form.errors.category }"
                    >
                        <option value="" disabled>Select category</option>
                        <option
                            v-for="c in categories.filter((c) => c !== 'All')"
                            :key="c"
                            :value="c"
                        >
                            {{ c }}
                        </option>
                    </select>
                    <label v-if="form.errors.category" class="label py-0.5">
                        <span class="label-text-alt text-[10px] text-error">{{
                            form.errors.category
                        }}</span>
                    </label>
                </div>

                <div class="form-control">
                    <label class="label py-0.5"
                        ><span class="label-text text-xs">Brand</span></label
                    >
                    <input
                        v-model="form.brand"
                        type="text"
                        class="input input-sm input-bordered w-full text-xs"
                        placeholder="Optional"
                    />
                </div>

                <div class="form-control">
                    <label class="label py-0.5"
                        ><span class="label-text text-xs"
                            >Unit (container)</span
                        ></label
                    >
                    <input
                        v-model="form.unit"
                        type="text"
                        class="input input-sm input-bordered w-full text-xs"
                        placeholder="bottle, jar, pc…"
                    />
                </div>

                <div class="form-control">
                    <label class="label py-0.5"
                        ><span class="label-text text-xs"
                            >Content per unit</span
                        ></label
                    >
                    <input
                        v-model.number="form.content_amount"
                        type="number"
                        step="0.001"
                        min="0"
                        class="input input-sm input-bordered w-full text-xs"
                        placeholder="e.g. 1000"
                    />
                    <span class="text-[10px] opacity-60 mt-0.5">
                        Optional — set for partial-use tracking (e.g. 1000)
                    </span>
                </div>

                <div class="form-control">
                    <label class="label py-0.5"
                        ><span class="label-text text-xs"
                            >Content unit</span
                        ></label
                    >
                    <input
                        v-model="form.content_unit"
                        type="text"
                        class="input input-sm input-bordered w-full text-xs"
                        placeholder="ml, g, oz…"
                    />
                </div>

                <div class="form-control">
                    <label class="label py-0.5"
                        ><span class="label-text text-xs"
                            >Price (₱)</span
                        ></label
                    >
                    <input
                        v-model.number="form.price"
                        type="number"
                        step="0.01"
                        min="0"
                        class="input input-sm input-bordered w-full text-xs"
                        :class="{ 'input-error': form.errors.price }"
                    />
                </div>

                <div class="form-control">
                    <label class="label py-0.5"
                        ><span class="label-text text-xs">Cost (₱)</span></label
                    >
                    <input
                        v-model.number="form.cost"
                        type="number"
                        step="0.01"
                        min="0"
                        class="input input-sm input-bordered w-full text-xs"
                        :class="{ 'input-error': form.errors.cost }"
                    />
                </div>

                <div v-if="isAdmin" class="form-control">
                    <label class="label py-0.5"
                        ><span class="label-text text-xs">Stock</span></label
                    >
                    <input
                        v-model.number="form.stock"
                        type="number"
                        step="0.001"
                        min="0"
                        class="input input-sm input-bordered w-full text-xs"
                        :class="{ 'input-error': form.errors.stock }"
                    />
                    <label v-if="form.errors.stock" class="label py-0.5">
                        <span class="label-text-alt text-[10px] text-error">{{
                            form.errors.stock
                        }}</span>
                    </label>
                </div>

                <div v-if="isAdmin" class="form-control">
                    <label class="label py-0.5"
                        ><span class="label-text text-xs"
                            >Reorder Level</span
                        ></label
                    >
                    <input
                        v-model.number="form.reorder_level"
                        type="number"
                        step="0.001"
                        min="0"
                        class="input input-sm input-bordered w-full text-xs"
                        :class="{ 'input-error': form.errors.reorder_level }"
                    />
                    <label
                        v-if="form.errors.reorder_level"
                        class="label py-0.5"
                    >
                        <span class="label-text-alt text-[10px] text-error">{{
                            form.errors.reorder_level
                        }}</span>
                    </label>
                </div>

                <div class="form-control sm:col-span-2">
                    <label
                        class="label cursor-pointer justify-start gap-3 py-1"
                    >
                        <input
                            v-model="form.sellable"
                            type="checkbox"
                            class="toggle toggle-success toggle-sm"
                        />
                        <div>
                            <span class="label-text text-xs font-medium"
                                >Available for sale in POS</span
                            >
                            <p class="text-[10px] opacity-60">
                                Uncheck for back-bar supplies, disposables, or
                                items not for sale.
                            </p>
                        </div>
                    </label>
                </div>

                <div class="form-control sm:col-span-2">
                    <label class="label py-0.5"
                        ><span class="label-text text-xs"
                            >Description</span
                        ></label
                    >
                    <textarea
                        v-model="form.description"
                        rows="2"
                        class="textarea textarea-sm textarea-bordered w-full text-xs"
                        placeholder="Optional notes about this product…"
                    ></textarea>
                </div>
            </div>

            <div class="modal-action mt-4">
                <button
                    type="button"
                    class="btn btn-xs sm:btn-sm btn-ghost"
                    @click="closeFormModal"
                >
                    Cancel
                </button>
                <button
                    type="button"
                    class="btn btn-xs sm:btn-sm"
                    :class="isEditing ? 'btn-primary' : 'btn-secondary'"
                    :disabled="form.processing"
                    @click="submitForm"
                >
                    <span
                        v-if="form.processing"
                        class="loading loading-spinner loading-xs"
                    ></span>
                    {{ isEditing ? "Save Changes" : "Add Product" }}
                </button>
            </div>
        </div>
        <form method="dialog" class="modal-backdrop">
            <button @click="closeFormModal">close</button>
        </form>
    </dialog>

    <!-- ============= Delete modal ============= -->
    <dialog class="modal" :class="{ 'modal-open': showDeleteModal }">
        <div class="modal-box w-11/12 max-w-md p-4 sm:p-6">
            <div class="flex items-start gap-3">
                <div
                    class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-error/10 text-error"
                >
                    <svg
                        class="h-5 w-5"
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="2"
                    >
                        <path
                            d="M12 9v4M12 17h.01M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"
                        />
                    </svg>
                </div>
                <div class="flex-1">
                    <h3 class="text-base font-bold">Delete this product?</h3>
                    <p class="mt-1 text-xs opacity-70">
                        You are about to permanently delete
                        <span class="font-semibold">{{
                            deletingProduct?.name
                        }}</span>
                        ({{ deletingProduct?.sku }}). This action cannot be
                        undone.
                    </p>
                </div>
            </div>
            <div class="modal-action mt-5">
                <button
                    type="button"
                    class="btn btn-xs sm:btn-sm btn-ghost"
                    :disabled="deleting"
                    @click="closeDeleteModal"
                >
                    Cancel
                </button>
                <button
                    type="button"
                    class="btn btn-xs sm:btn-sm btn-error"
                    :disabled="deleting"
                    @click="confirmDelete"
                >
                    <span
                        v-if="deleting"
                        class="loading loading-spinner loading-xs"
                    ></span>
                    Yes, delete
                </button>
            </div>
        </div>
        <form method="dialog" class="modal-backdrop">
            <button @click="closeDeleteModal">close</button>
        </form>
    </dialog>

    <!-- ============= Adjust stock modal ============= -->
    <dialog class="modal" :class="{ 'modal-open': showAdjustModal }">
        <div class="modal-box w-11/12 max-w-md p-4 sm:p-6">
            <div class="flex items-center justify-between mb-1">
                <h3 class="text-sm font-bold flex items-center gap-2">
                    <span
                        class="badge badge-xs"
                        :class="{
                            'badge-success': adjustDirection === 'add',
                            'badge-error': adjustDirection === 'subtract',
                            'badge-warning': adjustDirection === 'usage',
                            'badge-ghost': adjustDirection === 'correction',
                        }"
                    ></span>
                    {{ adjustLabel }}
                </h3>
                <button
                    type="button"
                    class="btn btn-xs btn-circle btn-ghost"
                    @click="closeAdjustModal"
                >
                    ✕
                </button>
            </div>
            <div class="divider my-1"></div>

            <div class="rounded-lg bg-base-200/40 p-3">
                <p class="text-xs font-semibold">
                    {{ adjustingProduct?.name }}
                </p>
                <p class="text-[10px] opacity-60">
                    {{ adjustingProduct?.sku }}
                </p>
                <div class="mt-2 flex items-center justify-between text-xs">
                    <span class="opacity-60">Current stock</span>
                    <span class="font-semibold"
                        >{{ adjustingProduct?.stock }}
                        {{ adjustingProduct?.unit }}</span
                    >
                </div>
                <div
                    v-if="adjustingProduct?.content_amount"
                    class="flex items-center justify-between text-xs mt-1"
                >
                    <span class="opacity-60">Content per unit</span>
                    <span class="font-semibold">
                        {{ adjustingProduct.content_amount }}
                        {{ adjustingProduct.content_unit }}
                    </span>
                </div>
            </div>

            <div class="form-control mt-3">
                <label class="label py-0.5">
                    <span class="label-text text-xs">
                        {{
                            adjustDirection === "usage"
                                ? `Amount used (${adjustUnit})`
                                : adjustDirection === "correction"
                                  ? `New stock value (${adjustUnit})`
                                  : `Quantity (${adjustUnit})`
                        }}
                    </span>
                </label>
                <input
                    v-model.number="adjustQuantity"
                    type="number"
                    :step="adjustDirection === 'usage' ? 0.1 : 0.001"
                    min="0.001"
                    class="input input-sm input-bordered w-full text-sm font-bold"
                />
                <p
                    v-if="
                        adjustDirection === 'usage' &&
                        adjustingProduct?.content_amount
                    "
                    class="text-[10px] opacity-60 mt-1"
                >
                    e.g. 20 means 20 {{ adjustUnit }} used.
                </p>
            </div>

            <div
                class="mt-3 flex items-center justify-between rounded-lg bg-base-200/40 px-3 py-2 text-sm"
            >
                <span class="opacity-70">New stock</span>
                <span
                    class="font-bold"
                    :class="{
                        'text-success': adjustDirection === 'add',
                        'text-error': adjustDirection === 'subtract',
                        'text-warning': adjustDirection === 'usage',
                    }"
                >
                    {{ newStockPreview }}
                    {{
                        adjustDirection === "usage"
                            ? adjustingProduct?.unit
                            : adjustUnit
                    }}
                </span>
            </div>

            <div
                v-if="
                    adjustDirection === 'usage' &&
                    adjustingProduct?.content_amount
                "
                class="mt-1 text-[11px] opacity-60 text-right"
            >
                = {{ round(newStockPreview * adjustingProduct.content_amount) }}
                {{ adjustingProduct.content_unit }} remaining
            </div>

            <div class="form-control mt-3">
                <label class="label py-0.5"
                    ><span class="label-text text-xs"
                        >Reason (optional)</span
                    ></label
                >
                <input
                    v-model="adjustReason"
                    type="text"
                    class="input input-sm input-bordered w-full text-xs"
                    :placeholder="
                        adjustDirection === 'add'
                            ? 'e.g. Received delivery'
                            : adjustDirection === 'usage'
                              ? 'e.g. Used for client'
                              : adjustDirection === 'correction'
                                ? 'e.g. Stock recount'
                                : 'e.g. Damaged, expired'
                    "
                />
            </div>

            <div class="form-control mt-3">
                <label class="label py-0.5"
                    ><span class="label-text text-xs"
                        >Reference (optional)</span
                    ></label
                >
                <input
                    v-model="adjustReference"
                    type="text"
                    class="input input-sm input-bordered w-full text-xs"
                    placeholder="e.g. PO-2024-001"
                />
            </div>

            <div class="modal-action mt-4">
                <button
                    type="button"
                    class="btn btn-xs sm:btn-sm btn-ghost"
                    :disabled="adjusting"
                    @click="closeAdjustModal"
                >
                    Cancel
                </button>
                <button
                    type="button"
                    class="btn btn-xs sm:btn-sm"
                    :class="{
                        'btn-success': adjustDirection === 'add',
                        'btn-error': adjustDirection === 'subtract',
                        'btn-warning': adjustDirection === 'usage',
                        'btn-primary': adjustDirection === 'correction',
                    }"
                    :disabled="adjusting"
                    @click="submitAdjust"
                >
                    <span
                        v-if="adjusting"
                        class="loading loading-spinner loading-xs"
                    ></span>
                    Confirm
                </button>
            </div>
        </div>
        <form method="dialog" class="modal-backdrop">
            <button @click="closeAdjustModal">close</button>
        </form>
    </dialog>

    <!-- ============= Stock history modal ============= -->
    <dialog class="modal" :class="{ 'modal-open': showHistoryModal }">
        <div
            class="modal-box w-11/12 max-w-2xl p-4 sm:p-6 max-h-[92vh] overflow-y-auto"
        >
            <div class="flex items-center justify-between mb-1">
                <h3 class="text-sm font-bold">
                    Stock History
                    <span
                        v-if="historyProduct"
                        class="text-xs opacity-60 font-normal"
                    >
                        · {{ historyProduct.name }}
                    </span>
                </h3>
                <button
                    type="button"
                    class="btn btn-xs btn-circle btn-ghost"
                    @click="closeHistoryModal"
                >
                    ✕
                </button>
            </div>
            <div class="divider my-1"></div>

            <div v-if="historyLoading" class="flex justify-center py-8">
                <span class="loading loading-spinner loading-md"></span>
            </div>

            <div v-else-if="historyProduct">
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 mb-4">
                    <div class="rounded-lg bg-base-200/40 p-2">
                        <div class="text-[10px] opacity-60">Current Stock</div>
                        <div class="text-sm font-bold">
                            {{ historyProduct.stock }} {{ historyProduct.unit }}
                        </div>
                    </div>
                    <div class="rounded-lg bg-base-200/40 p-2">
                        <div class="text-[10px] opacity-60">Reorder Level</div>
                        <div class="text-sm font-bold">
                            {{ historyProduct.reorder_level }}
                            {{ historyProduct.unit }}
                        </div>
                    </div>
                    <div
                        v-if="historyProduct.content_amount"
                        class="rounded-lg bg-base-200/40 p-2"
                    >
                        <div class="text-[10px] opacity-60">Per Unit</div>
                        <div class="text-sm font-bold">
                            {{ historyProduct.content_amount }}
                            {{ historyProduct.content_unit }}
                        </div>
                    </div>
                    <div
                        v-if="historyProduct.content_amount"
                        class="rounded-lg bg-base-200/40 p-2"
                    >
                        <div class="text-[10px] opacity-60">
                            Remaining Content
                        </div>
                        <div class="text-sm font-bold text-primary">
                            {{
                                round(
                                    historyProduct.stock *
                                        historyProduct.content_amount,
                                )
                            }}
                            {{ historyProduct.content_unit }}
                        </div>
                    </div>
                </div>

                <div
                    v-if="!historyMovements.length"
                    class="text-center py-8 text-xs opacity-60"
                >
                    No stock movements recorded yet.
                </div>

                <div v-else class="space-y-2 max-h-80 overflow-y-auto">
                    <div
                        v-for="m in historyMovements"
                        :key="m.id"
                        class="rounded-lg border border-base-300/60 bg-base-100 p-3 text-xs"
                    >
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0 flex-1">
                                <div class="flex items-center gap-2 flex-wrap">
                                    <span
                                        class="badge badge-sm"
                                        :class="movementBadgeClass(m.type)"
                                    >
                                        {{ movementLabel(m.type) }}
                                    </span>
                                    <span class="font-semibold">
                                        {{
                                            m.type === "in"
                                                ? "+"
                                                : m.type === "correction"
                                                  ? ""
                                                  : "−"
                                        }}{{ m.quantity }} {{ m.unit }}
                                    </span>
                                </div>
                                <p class="text-[10px] opacity-60 mt-1">
                                    {{ m.previous_stock }} → {{ m.new_stock }}
                                    {{ m.unit }} · by {{ m.user }}
                                </p>
                                <p v-if="m.reason" class="text-[11px] mt-1">
                                    <span class="opacity-60">Reason:</span>
                                    {{ m.reason }}
                                </p>
                                <p v-if="m.reference" class="text-[11px]">
                                    <span class="opacity-60">Ref:</span>
                                    {{ m.reference }}
                                </p>
                            </div>
                            <span class="text-[10px] opacity-60 shrink-0">{{
                                m.created_at
                            }}</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <form method="dialog" class="modal-backdrop">
            <button @click="closeHistoryModal">close</button>
        </form>
    </dialog>
</template>
