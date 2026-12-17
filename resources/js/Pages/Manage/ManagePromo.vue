<!-- resources/js/Pages/Manage/ManagePromo.vue -->
<script setup>
import { ref, computed, watch } from "vue";
import { router, useForm } from "@inertiajs/vue3";
import { toast } from "vue-sonner";
import Layout from "@/Layouts/Layout.vue";

defineOptions({ layout: Layout });

const props = defineProps({
    promos: { type: Object, required: true },
    stats: { type: Object, required: true },
    filters: { type: Object, required: true },
    services: { type: Array, default: () => [] },
    products: { type: Array, default: () => [] },
});

const search = ref(props.filters.q ?? "");
const status = ref(props.filters.status ?? "all");
const appliesTo = ref(props.filters.applies_to ?? "all");
const sort = ref(props.filters.sort ?? "created_at");
const dir = ref(props.filters.dir ?? "desc");

let debounce = null;
function applyFilters() {
    clearTimeout(debounce);
    debounce = setTimeout(() => {
        router.get(
            route("manage.promo.index"),
            {
                q: search.value || undefined,
                status: status.value !== "all" ? status.value : undefined,
                applies_to:
                    appliesTo.value !== "all" ? appliesTo.value : undefined,
                sort: sort.value,
                dir: dir.value,
            },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    }, 300);
}

watch([search, status, appliesTo], applyFilters);

function toggleSort(field) {
    if (sort.value === field) dir.value = dir.value === "asc" ? "desc" : "asc";
    else {
        sort.value = field;
        dir.value = "asc";
    }
    applyFilters();
}

/* Modal */
const showModal = ref(false);
const editing = ref(null);
const isEditing = computed(() => !!editing.value);

const form = useForm({
    code: "",
    title: "",
    description: "",
    type: "percentage",
    value: 10,
    min_amount: null,
    max_discount: null,
    applies_to: "all",
    starts_at: "",
    ends_at: "",
    is_active: true,
    usage_limit: null,
    service_ids: [],
    product_ids: [],
});

function openCreate() {
    editing.value = null;
    form.reset();
    form.clearErrors();
    form.type = "percentage";
    form.value = 10;
    form.applies_to = "all";
    form.is_active = true;
    form.starts_at = new Date().toISOString().slice(0, 10);
    form.ends_at = new Date(Date.now() + 7 * 86400000)
        .toISOString()
        .slice(0, 10);
    showModal.value = true;
}

function openEdit(p) {
    editing.value = p;
    form.code = p.code;
    form.title = p.title;
    form.description = p.description ?? "";
    form.type = p.type;
    form.value = p.value;
    form.min_amount = p.min_amount;
    form.max_discount = p.max_discount;
    form.applies_to = p.applies_to;
    form.starts_at = p.starts_at;
    form.ends_at = p.ends_at;
    form.is_active = p.is_active;
    form.usage_limit = p.usage_limit;
    form.service_ids = p.targets
        .filter((t) => t.target_type === "service")
        .map((t) => t.target_id);
    form.product_ids = p.targets
        .filter((t) => t.target_type === "product")
        .map((t) => t.target_id);
    form.clearErrors();
    showModal.value = true;
}

function closeModal() {
    showModal.value = false;
    editing.value = null;
    form.reset();
    form.clearErrors();
}

function submit() {
    if (isEditing.value) {
        form.put(route("manage.promo.update", editing.value.id), {
            preserveScroll: true,
            onSuccess: () => {
                closeModal();
                toast.success("Promo updated");
            },
            onError: (e) => Object.values(e).forEach((m) => toast.error(m)),
        });
    } else {
        form.post(route("manage.promo.store"), {
            preserveScroll: true,
            onSuccess: () => {
                closeModal();
                toast.success("Promo created");
            },
            onError: (e) => Object.values(e).forEach((m) => toast.error(m)),
        });
    }
}

const deleting = ref(null);
const confirmDelete = () => {
    if (!deleting.value) return;
    router.delete(route("manage.promo.destroy", deleting.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            deleting.value = null;
            toast.success("Promo deleted");
        },
        onError: () => toast.error("Failed to delete promo"),
    });
};

function statusBadge(p) {
    if (p.is_live) return { label: "Active", cls: "badge-success" };
    if (!p.is_active) return { label: "Inactive", cls: "badge-ghost" };
    return { label: "Expired", cls: "badge-warning" };
}

function money(n) {
    return (
        "₱" +
        Number(n || 0).toLocaleString("en-PH", {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2,
        })
    );
}

function formatValue(p) {
    return p.type === "percentage" ? `${p.value}%` : money(p.value);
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
                    Promos &amp; Discounts
                </h1>
                <p class="text-xs opacity-60">
                    Manage promotional discounts for services and products.
                </p>
            </div>
            <button
                type="button"
                class="btn btn-xs sm:btn-sm btn-secondary"
                @click="openCreate"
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
                Add Promo
            </button>
        </div>

        <!-- Stats -->
        <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
            <div class="rounded-xl bg-base-100/60 p-3 sm:p-4">
                <span class="text-[10px] font-medium uppercase opacity-60"
                    >Total</span
                >
                <p class="mt-1 text-xl font-bold sm:text-2xl">
                    {{ stats.total }}
                </p>
            </div>
            <div class="rounded-xl bg-base-100/60 p-3 sm:p-4">
                <span class="text-[10px] font-medium uppercase opacity-60"
                    >Active</span
                >
                <p class="mt-1 text-xl font-bold text-success sm:text-2xl">
                    {{ stats.active }}
                </p>
            </div>
            <div class="rounded-xl bg-base-100/60 p-3 sm:p-4">
                <span class="text-[10px] font-medium uppercase opacity-60"
                    >Expired</span
                >
                <p class="mt-1 text-xl font-bold text-warning sm:text-2xl">
                    {{ stats.expired }}
                </p>
            </div>
            <div class="rounded-xl bg-base-100/60 p-3 sm:p-4">
                <span class="text-[10px] font-medium uppercase opacity-60"
                    >Upcoming</span
                >
                <p class="mt-1 text-xl font-bold sm:text-2xl">
                    {{ stats.upcoming }}
                </p>
            </div>
        </div>

        <!-- Toolbar -->
        <div class="rounded-xl bg-base-100/60 p-3 sm:p-4">
            <div
                class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between"
            >
                <div class="flex w-full items-center gap-2 lg:max-w-md">
                    <input
                        v-model="search"
                        type="text"
                        class="input input-sm input-bordered w-full text-xs"
                        placeholder="Search code or title…"
                    />
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <select
                        v-model="status"
                        class="select select-sm select-bordered text-xs"
                    >
                        <option value="all">All Status</option>
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>
                        <option value="expired">Expired</option>
                        <option value="upcoming">Upcoming</option>
                    </select>
                    <select
                        v-model="appliesTo"
                        class="select select-sm select-bordered text-xs"
                    >
                        <option value="all">All Targets</option>
                        <option value="service">Services</option>
                        <option value="product">Products</option>
                    </select>
                </div>
            </div>
        </div>

        <!-- Empty -->
        <div
            v-if="!promos.data.length"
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
                    d="M20 12V8a2 2 0 0 0-2-2h-3.17A3 3 0 0 0 12 2a3 3 0 0 0-2.83 4H6a2 2 0 0 0-2 2v4a2 2 0 0 1 0 4v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2a2 2 0 0 1 0-4Z"
                />
            </svg>
            <p class="mt-3 text-sm font-medium">No promos found</p>
            <p class="mt-1 text-xs opacity-60">
                Create your first promo to get started.
            </p>
        </div>

        <!-- Table -->
        <div v-else class="overflow-hidden rounded-xl bg-base-100/60">
            <div class="overflow-x-auto">
                <table class="table table-sm">
                    <thead>
                        <tr class="text-[11px] uppercase opacity-70">
                            <th
                                class="cursor-pointer select-none"
                                @click="toggleSort('code')"
                            >
                                <div class="flex items-center gap-1">
                                    Code
                                    <span
                                        v-if="sort === 'code'"
                                        class="text-primary"
                                        >{{ dir === "asc" ? "▲" : "▼" }}</span
                                    >
                                </div>
                            </th>
                            <th
                                class="hidden md:table-cell cursor-pointer select-none"
                                @click="toggleSort('title')"
                            >
                                <div class="flex items-center gap-1">
                                    Title
                                    <span
                                        v-if="sort === 'title'"
                                        class="text-primary"
                                        >{{ dir === "asc" ? "▲" : "▼" }}</span
                                    >
                                </div>
                            </th>
                            <th
                                class="cursor-pointer select-none"
                                @click="toggleSort('value')"
                            >
                                <div class="flex items-center gap-1">
                                    Discount
                                    <span
                                        v-if="sort === 'value'"
                                        class="text-primary"
                                        >{{ dir === "asc" ? "▲" : "▼" }}</span
                                    >
                                </div>
                            </th>
                            <th class="hidden lg:table-cell">Applies To</th>
                            <th
                                class="hidden sm:table-cell cursor-pointer select-none"
                                @click="toggleSort('starts_at')"
                            >
                                <div class="flex items-center gap-1">
                                    Period
                                    <span
                                        v-if="sort === 'starts_at'"
                                        class="text-primary"
                                        >{{ dir === "asc" ? "▲" : "▼" }}</span
                                    >
                                </div>
                            </th>
                            <th class="text-center">Status</th>
                            <th class="text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="p in promos.data"
                            :key="p.id"
                            class="hover:bg-base-200/40"
                        >
                            <td>
                                <code
                                    class="rounded bg-base-200 px-1.5 py-0.5 text-[11px] font-semibold"
                                    >{{ p.code }}</code
                                >
                            </td>
                            <td class="hidden md:table-cell">
                                <div class="min-w-0">
                                    <p class="truncate text-xs font-medium">
                                        {{ p.title }}
                                    </p>
                                    <p class="truncate text-[10px] opacity-60">
                                        {{ p.description || "—" }}
                                    </p>
                                </div>
                            </td>
                            <td class="text-xs font-medium">
                                {{ formatValue(p) }}
                            </td>
                            <td class="hidden lg:table-cell">
                                <span
                                    class="badge badge-ghost badge-sm capitalize"
                                    >{{ p.applies_to }}</span
                                >
                            </td>
                            <td class="hidden sm:table-cell text-[11px]">
                                <div>{{ p.starts_at }}</div>
                                <div class="opacity-60">to {{ p.ends_at }}</div>
                            </td>
                            <td class="text-center">
                                <span
                                    class="badge badge-sm"
                                    :class="statusBadge(p).cls"
                                    >{{ statusBadge(p).label }}</span
                                >
                            </td>
                            <td>
                                <div class="flex justify-end gap-1">
                                    <button
                                        type="button"
                                        class="btn btn-xs btn-ghost"
                                        title="Edit"
                                        @click="openEdit(p)"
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
                                        type="button"
                                        class="btn btn-xs btn-ghost text-error"
                                        title="Delete"
                                        @click="deleting = p"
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
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Pagination -->
        <div
            v-if="promos.data.length"
            class="flex flex-col items-center justify-between gap-3 rounded-xl bg-base-100/60 p-3 text-xs sm:flex-row sm:p-4"
        >
            <p class="opacity-60">
                Showing <span class="font-medium">{{ promos.from }}</span> to
                <span class="font-medium">{{ promos.to }}</span> of
                <span class="font-medium">{{ promos.total }}</span> promos
            </p>
            <div class="join">
                <button
                    v-for="(link, i) in promos.links"
                    :key="i"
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
            </div>
        </div>
    </div>

    <!-- Create / Edit Modal -->
    <dialog class="modal" :class="{ 'modal-open': showModal }">
        <div
            class="modal-box w-11/12 max-w-2xl p-4 sm:p-6 max-h-[90vh] overflow-y-auto"
        >
            <div class="flex items-center justify-between mb-1">
                <h3 class="text-sm font-bold flex items-center gap-2">
                    <span
                        class="badge badge-xs"
                        :class="isEditing ? 'badge-primary' : 'badge-secondary'"
                    ></span>
                    {{ isEditing ? "Edit Promo" : "New Promo" }}
                </h3>
                <button
                    type="button"
                    class="btn btn-xs btn-circle btn-ghost"
                    @click="closeModal"
                >
                    ✕
                </button>
            </div>
            <div class="divider my-1"></div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div class="form-control">
                    <label class="label py-0.5"
                        ><span class="label-text text-xs">Code</span></label
                    >
                    <input
                        v-model="form.code"
                        type="text"
                        class="input input-sm input-bordered w-full text-xs uppercase"
                        :class="{ 'input-error': form.errors.code }"
                        placeholder="e.g. SAVE20"
                    />
                    <label v-if="form.errors.code" class="label py-0.5">
                        <span class="label-text-alt text-[10px] text-error">{{
                            form.errors.code
                        }}</span>
                    </label>
                </div>

                <div class="form-control">
                    <label class="label py-0.5"
                        ><span class="label-text text-xs">Title</span></label
                    >
                    <input
                        v-model="form.title"
                        type="text"
                        class="input input-sm input-bordered w-full text-xs"
                        :class="{ 'input-error': form.errors.title }"
                        placeholder="Summer Sale"
                    />
                    <label v-if="form.errors.title" class="label py-0.5">
                        <span class="label-text-alt text-[10px] text-error">{{
                            form.errors.title
                        }}</span>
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
                        placeholder="Short description shown to customers…"
                    ></textarea>
                </div>

                <div class="form-control">
                    <label class="label py-0.5"
                        ><span class="label-text text-xs">Type</span></label
                    >
                    <select
                        v-model="form.type"
                        class="select select-sm select-bordered w-full text-xs"
                    >
                        <option value="percentage">Percentage (%)</option>
                        <option value="fixed">Fixed amount (₱)</option>
                    </select>
                </div>

                <div class="form-control">
                    <label class="label py-0.5">
                        <span class="label-text text-xs">{{
                            form.type === "percentage"
                                ? "Percent off"
                                : "Amount off (₱)"
                        }}</span>
                    </label>
                    <input
                        v-model.number="form.value"
                        type="number"
                        min="0"
                        step="0.01"
                        :max="form.type === 'percentage' ? 100 : undefined"
                        class="input input-sm input-bordered w-full text-xs"
                        :class="{ 'input-error': form.errors.value }"
                    />
                    <label v-if="form.errors.value" class="label py-0.5">
                        <span class="label-text-alt text-[10px] text-error">{{
                            form.errors.value
                        }}</span>
                    </label>
                </div>

                <div class="form-control">
                    <label class="label py-0.5"
                        ><span class="label-text text-xs"
                            >Min. order (₱, optional)</span
                        ></label
                    >
                    <input
                        v-model.number="form.min_amount"
                        type="number"
                        min="0"
                        step="0.01"
                        class="input input-sm input-bordered w-full text-xs"
                        placeholder="0"
                    />
                </div>

                <div class="form-control">
                    <label class="label py-0.5"
                        ><span class="label-text text-xs"
                            >Max discount (₱, optional)</span
                        ></label
                    >
                    <input
                        v-model.number="form.max_discount"
                        type="number"
                        min="0"
                        step="0.01"
                        class="input input-sm input-bordered w-full text-xs"
                        placeholder="No cap"
                    />
                </div>

                <div class="form-control">
                    <label class="label py-0.5"
                        ><span class="label-text text-xs"
                            >Starts at</span
                        ></label
                    >
                    <input
                        v-model="form.starts_at"
                        type="date"
                        class="input input-sm input-bordered w-full text-xs"
                        :class="{ 'input-error': form.errors.starts_at }"
                    />
                </div>

                <div class="form-control">
                    <label class="label py-0.5"
                        ><span class="label-text text-xs">Ends at</span></label
                    >
                    <input
                        v-model="form.ends_at"
                        type="date"
                        class="input input-sm input-bordered w-full text-xs"
                        :class="{ 'input-error': form.errors.ends_at }"
                    />
                </div>

                <div class="form-control">
                    <label class="label py-0.5"
                        ><span class="label-text text-xs"
                            >Applies to</span
                        ></label
                    >
                    <select
                        v-model="form.applies_to"
                        class="select select-sm select-bordered w-full text-xs"
                    >
                        <option value="all">All services &amp; products</option>
                        <option value="service">Services only</option>
                        <option value="product">Products only</option>
                    </select>
                </div>

                <div class="form-control">
                    <label class="label py-0.5"
                        ><span class="label-text text-xs"
                            >Usage limit (optional)</span
                        ></label
                    >
                    <input
                        v-model.number="form.usage_limit"
                        type="number"
                        min="1"
                        class="input input-sm input-bordered w-full text-xs"
                        placeholder="Unlimited"
                    />
                </div>

                <!-- Target service selector -->
                <div
                    v-if="form.applies_to !== 'product'"
                    class="form-control sm:col-span-2"
                >
                    <label class="label py-0.5">
                        <span class="label-text text-xs">
                            Target services
                            <span class="opacity-60"
                                >(leave empty to apply to all)</span
                            >
                        </span>
                    </label>
                    <div
                        class="max-h-32 overflow-y-auto rounded-md border border-base-300 p-2 space-y-1"
                    >
                        <label
                            v-for="s in services"
                            :key="s.id"
                            class="flex items-center gap-2 text-xs"
                        >
                            <input
                                v-model="form.service_ids"
                                type="checkbox"
                                :value="s.id"
                                class="checkbox checkbox-xs"
                            />
                            <span class="truncate">{{ s.name }}</span>
                            <span class="ml-auto text-[10px] opacity-60">{{
                                s.category
                            }}</span>
                        </label>
                    </div>
                </div>

                <!-- Target product selector -->
                <div
                    v-if="form.applies_to !== 'service'"
                    class="form-control sm:col-span-2"
                >
                    <label class="label py-0.5">
                        <span class="label-text text-xs">
                            Target products
                            <span class="opacity-60"
                                >(leave empty to apply to all)</span
                            >
                        </span>
                    </label>
                    <div
                        class="max-h-32 overflow-y-auto rounded-md border border-base-300 p-2 space-y-1"
                    >
                        <label
                            v-for="p in products"
                            :key="p.id"
                            class="flex items-center gap-2 text-xs"
                        >
                            <input
                                v-model="form.product_ids"
                                type="checkbox"
                                :value="p.id"
                                class="checkbox checkbox-xs"
                            />
                            <span class="truncate">{{ p.name }}</span>
                            <span class="ml-auto text-[10px] opacity-60">{{
                                p.sku
                            }}</span>
                        </label>
                    </div>
                </div>

                <div class="form-control sm:col-span-2">
                    <label
                        class="label cursor-pointer justify-start gap-2 py-0.5"
                    >
                        <input
                            v-model="form.is_active"
                            type="checkbox"
                            class="toggle toggle-sm toggle-success"
                        />
                        <span class="label-text text-xs">Active</span>
                    </label>
                </div>
            </div>

            <div class="modal-action mt-4">
                <button
                    type="button"
                    class="btn btn-xs sm:btn-sm btn-ghost"
                    @click="closeModal"
                >
                    Cancel
                </button>
                <button
                    type="button"
                    class="btn btn-xs sm:btn-sm"
                    :class="isEditing ? 'btn-primary' : 'btn-secondary'"
                    :disabled="form.processing"
                    @click="submit"
                >
                    <span
                        v-if="form.processing"
                        class="loading loading-spinner loading-xs"
                    ></span>
                    {{ isEditing ? "Save Changes" : "Create Promo" }}
                </button>
            </div>
        </div>
        <form method="dialog" class="modal-backdrop">
            <button @click="closeModal">close</button>
        </form>
    </dialog>

    <!-- Delete confirmation -->
    <dialog class="modal" :class="{ 'modal-open': !!deleting }">
        <div class="modal-box w-11/12 max-w-sm p-4">
            <h3 class="text-sm font-bold">Delete promo?</h3>
            <p class="mt-2 text-xs opacity-70">
                <span class="font-semibold">{{ deleting?.code }}</span> will be
                permanently removed. Customers won't see this discount anymore.
            </p>
            <div class="modal-action mt-4">
                <button
                    type="button"
                    class="btn btn-xs sm:btn-sm btn-ghost"
                    @click="deleting = null"
                >
                    Cancel
                </button>
                <button
                    type="button"
                    class="btn btn-xs sm:btn-sm btn-error"
                    @click="confirmDelete"
                >
                    Delete
                </button>
            </div>
        </div>
        <form method="dialog" class="modal-backdrop">
            <button @click="deleting = null">close</button>
        </form>
    </dialog>
</template>
