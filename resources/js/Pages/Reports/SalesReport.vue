<!-- resources/js/Pages/Reports/SalesReport.vue -->
<script setup>
import { ref, computed } from "vue";
import { Head, Link, router } from "@inertiajs/vue3";
import Layout from "@/Layouts/Layout.vue";

defineOptions({ layout: Layout });

const props = defineProps({
    summary: { type: Object, required: true },
    daily: { type: Array, default: () => [] },
    dailyMax: { type: Number, default: 0 },
    paymentBreakdown: { type: Array, default: () => [] },
    cashierBreakdown: { type: Array, default: () => [] },
    topItems: { type: Array, default: () => [] },
    transactions: { type: Object, required: true },
    cashiers: { type: Array, default: () => [] },
    filters: { type: Object, required: true },
});

/* Filters */
const from = ref(props.filters.from ?? "");
const to = ref(props.filters.to ?? "");
const payment = ref(props.filters.payment ?? "");
const cashierId = ref(props.filters.cashier_id ?? "");

const paymentOptions = [
    { value: "", label: "All methods" },
    { value: "cash", label: "Cash" },
    { value: "card", label: "Card" },
    { value: "gcash", label: "GCash" },
    { value: "other", label: "Other" },
];

function applyFilters() {
    router.get(
        route("report.sales.index"),
        {
            from: from.value || undefined,
            to: to.value || undefined,
            payment: payment.value || undefined,
            cashier_id: cashierId.value || undefined,
        },
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

function clearFilters() {
    const today = new Date().toISOString().slice(0, 10);
    const firstOfMonth = today.slice(0, 8) + "01";

    from.value = firstOfMonth;
    to.value = today;
    payment.value = "";
    cashierId.value = "";

    router.get(
        route("report.sales.index"),
        {},
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

/* Export */
const exportReport = (type) => {
    const params = new URLSearchParams();
    if (from.value) params.set("from", from.value);
    if (to.value) params.set("to", to.value);
    if (payment.value) params.set("payment", payment.value);
    if (cashierId.value) params.set("cashier_id", cashierId.value);

    const routeName =
        type === "excel"
            ? "report.sales.export.excel"
            : "report.sales.export.pdf";

    window.location.href = `${route(routeName)}?${params.toString()}`;
};

/* Helpers */
function money(n) {
    return (
        "₱" +
        Number(n || 0).toLocaleString("en-PH", {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2,
        })
    );
}

function formatDate(dateStr) {
    if (!dateStr) return "—";
    const dateOnly = String(dateStr).split(" ")[0].split("T")[0];
    const d = new Date(dateOnly + "T00:00:00");
    if (isNaN(d.getTime())) return "—";
    return d.toLocaleDateString("en-PH", {
        month: "short",
        day: "numeric",
        year: "numeric",
    });
}

function formatShortDate(dateStr) {
    if (!dateStr) return "";
    const dateOnly = String(dateStr).split(" ")[0].split("T")[0];
    const d = new Date(dateOnly + "T00:00:00");
    if (isNaN(d.getTime())) return "";
    return d.toLocaleDateString("en-PH", { month: "short", day: "numeric" });
}

function barHeight(total) {
    if (!props.dailyMax || props.dailyMax <= 0) return 0;
    return Math.max(4, Math.round((total / props.dailyMax) * 100));
}

const paymentBadge = (method) => {
    switch (method) {
        case "cash":
            return "badge-success";
        case "card":
            return "badge-info";
        case "gcash":
            return "badge-primary";
        default:
            return "badge-ghost";
    }
};

const hasTransactions = computed(
    () => (props.transactions?.data ?? []).length > 0,
);

const hasDiscounts = computed(
    () =>
        props.summary.promo_discount > 0 ||
        props.summary.percentage_discount > 0 ||
        props.summary.referral_discount > 0,
);
</script>

<template>
    <Head title="Sales Report" />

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
                <h1 class="text-lg font-bold sm:text-xl">Sales Report</h1>
                <p class="text-xs opacity-60">
                    Revenue summary from
                    <strong>{{ formatDate(filters.from) }}</strong>
                    to
                    <strong>{{ formatDate(filters.to) }}</strong>
                </p>
            </div>

            <div class="flex gap-2">
                <button
                    type="button"
                    class="btn btn-sm gap-2 shadow"
                    @click="exportReport('excel')"
                >
                    <i
                        class="hgi hgi-stroke hgi-rounded hgi-file-spreadsheet"
                    ></i>
                    Excel
                </button>
                <button
                    type="button"
                    class="btn btn-sm gap-2 shadow"
                    @click="exportReport('pdf')"
                >
                    <i class="hgi hgi-stroke hgi-rounded hgi-pdf-02"></i>
                    PDF
                </button>
            </div>
        </div>

        <!-- Filters -->
        <div class="rounded-xl bg-base-100/60 p-3 sm:p-4">
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-5">
                <div class="form-control">
                    <label class="label py-0.5"
                        ><span class="label-text text-xs">From</span></label
                    >
                    <input
                        v-model="from"
                        type="date"
                        class="input input-sm input-bordered w-full text-xs"
                    />
                </div>

                <div class="form-control">
                    <label class="label py-0.5"
                        ><span class="label-text text-xs">To</span></label
                    >
                    <input
                        v-model="to"
                        type="date"
                        class="input input-sm input-bordered w-full text-xs"
                    />
                </div>

                <div class="form-control">
                    <label class="label py-0.5"
                        ><span class="label-text text-xs"
                            >Payment Method</span
                        ></label
                    >
                    <select
                        v-model="payment"
                        class="select select-sm select-bordered w-full text-xs"
                    >
                        <option
                            v-for="opt in paymentOptions"
                            :key="opt.value"
                            :value="opt.value"
                        >
                            {{ opt.label }}
                        </option>
                    </select>
                </div>

                <div class="form-control">
                    <label class="label py-0.5"
                        ><span class="label-text text-xs">Cashier</span></label
                    >
                    <select
                        v-model="cashierId"
                        class="select select-sm select-bordered w-full text-xs"
                    >
                        <option value="">All cashiers</option>
                        <option v-for="c in cashiers" :key="c.id" :value="c.id">
                            {{ c.name }}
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
                    <button
                        type="button"
                        class="btn btn-sm btn-primary flex-1"
                        @click="applyFilters"
                    >
                        Apply
                    </button>
                </div>
            </div>
        </div>

        <!-- Primary Summary -->
        <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
            <div class="rounded-xl bg-base-100/60 p-3 sm:p-4">
                <p
                    class="text-[10px] uppercase tracking-wider opacity-60 font-medium"
                >
                    Transactions
                </p>
                <p class="text-xl font-bold mt-1">{{ summary.count }}</p>
            </div>
            <div class="rounded-xl bg-base-100/60 p-3 sm:p-4">
                <p
                    class="text-[10px] uppercase tracking-wider opacity-60 font-medium"
                >
                    Subtotal
                </p>
                <p class="text-xl font-bold mt-1">
                    {{ money(summary.subtotal) }}
                </p>
            </div>
            <div class="rounded-xl bg-base-100/60 p-3 sm:p-4">
                <p
                    class="text-[10px] uppercase tracking-wider opacity-60 font-medium"
                >
                    Discounts
                </p>
                <p class="text-xl font-bold mt-1 text-warning">
                    -{{ money(summary.discount) }}
                </p>
            </div>
            <div class="rounded-xl bg-base-100/60 p-3 sm:p-4">
                <p
                    class="text-[10px] uppercase tracking-wider opacity-60 font-medium"
                >
                    Gross Total
                </p>
                <p class="text-xl font-bold mt-1 text-primary">
                    {{ money(summary.gross_total) }}
                </p>
                <p class="text-[10px] opacity-60 mt-1">
                    Avg {{ money(summary.average_sale) }}
                </p>
            </div>
        </div>

        <!-- Discount & Commission Breakdown -->
        <div class="rounded-xl bg-base-100/60 p-3 sm:p-4">
            <h2 class="text-sm font-bold mb-3">Discounts &amp; Commission</h2>
            <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                <div class="rounded-lg bg-base-200/40 p-3">
                    <p
                        class="text-[10px] uppercase tracking-wider opacity-60 font-medium"
                    >
                        Promo
                    </p>
                    <p class="text-lg font-bold text-warning mt-1">
                        {{ money(summary.promo_discount) }}
                    </p>
                </div>
                <div class="rounded-lg bg-base-200/40 p-3">
                    <p
                        class="text-[10px] uppercase tracking-wider opacity-60 font-medium"
                    >
                        % Discount
                    </p>
                    <p class="text-lg font-bold text-info mt-1">
                        {{ money(summary.percentage_discount) }}
                    </p>
                </div>
                <div class="rounded-lg bg-base-200/40 p-3">
                    <p
                        class="text-[10px] uppercase tracking-wider opacity-60 font-medium"
                    >
                        Referral
                    </p>
                    <p class="text-lg font-bold text-info mt-1">
                        {{ money(summary.referral_discount) }}
                    </p>
                </div>
                <div class="rounded-lg bg-base-200/40 p-3">
                    <p
                        class="text-[10px] uppercase tracking-wider opacity-60 font-medium"
                    >
                        Commission
                    </p>
                    <p class="text-lg font-bold mt-1">
                        {{ money(summary.commission) }}
                    </p>
                </div>
            </div>
            <div
                class="mt-3 flex items-center justify-between rounded-lg bg-primary/5 px-3 py-2 text-sm"
            >
                <span class="opacity-70">Net Sales (Gross − Commission)</span>
                <span class="font-bold text-primary">{{
                    money(summary.net_sales)
                }}</span>
            </div>
        </div>

        <!-- Daily Trend -->
        <div class="rounded-xl bg-base-100/60 p-3 sm:p-4">
            <div class="flex items-center justify-between mb-3">
                <h2 class="text-sm font-bold">Daily Revenue Trend</h2>
                <span class="text-[11px] opacity-60">
                    {{ daily.length }} {{ daily.length === 1 ? "day" : "days" }}
                </span>
            </div>

            <div
                v-if="!daily.length"
                class="flex h-32 items-center justify-center text-xs opacity-60"
            >
                No sales in this range.
            </div>

            <div v-else class="overflow-x-auto">
                <div class="flex items-end gap-1 sm:gap-2 h-40 min-w-max">
                    <div
                        v-for="d in daily"
                        :key="d.date"
                        class="flex flex-col items-center gap-1 min-w-8"
                    >
                        <span class="text-[9px] opacity-60 font-medium">
                            {{ money(d.total).replace("₱", "") }}
                        </span>
                        <div
                            class="w-6 sm:w-8 rounded-t bg-primary/70 hover:bg-primary transition-colors"
                            :style="{ height: barHeight(d.total) + '%' }"
                            :title="`${formatDate(d.date)}: ${money(d.total)} (${d.count} sale${d.count === 1 ? '' : 's'})`"
                        ></div>
                        <span
                            class="text-[9px] opacity-70 text-center whitespace-nowrap"
                        >
                            {{ formatShortDate(d.date) }}
                        </span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Three-column breakdown -->
        <div class="grid grid-cols-1 gap-4 lg:grid-cols-3">
            <!-- Payment -->
            <div class="rounded-xl bg-base-100/60 p-3 sm:p-4">
                <h2 class="text-sm font-bold mb-3">By Payment Method</h2>
                <div
                    v-if="!paymentBreakdown.length"
                    class="flex h-24 items-center justify-center text-xs opacity-60"
                >
                    No data.
                </div>
                <div v-else class="space-y-2">
                    <div
                        v-for="p in paymentBreakdown"
                        :key="p.payment_method"
                        class="flex items-center justify-between gap-2"
                    >
                        <div class="flex items-center gap-2 min-w-0">
                            <span
                                class="badge badge-sm rounded-full capitalize"
                                :class="paymentBadge(p.payment_method)"
                            >
                                {{ p.payment_method }}
                            </span>
                            <span class="text-xs opacity-60"
                                >{{ p.count }}x</span
                            >
                        </div>
                        <div class="text-right shrink-0">
                            <p class="text-sm font-semibold">
                                {{ money(p.total) }}
                            </p>
                            <p
                                v-if="p.discount > 0"
                                class="text-[10px] text-warning"
                            >
                                −{{ money(p.discount) }}
                            </p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Cashier -->
            <div class="rounded-xl bg-base-100/60 p-3 sm:p-4">
                <h2 class="text-sm font-bold mb-3">By Cashier</h2>
                <div
                    v-if="!cashierBreakdown.length"
                    class="flex h-24 items-center justify-center text-xs opacity-60"
                >
                    No data.
                </div>
                <div v-else class="space-y-2 max-h-64 overflow-y-auto pr-1">
                    <div
                        v-for="c in cashierBreakdown"
                        :key="c.cashier_id"
                        class="flex items-start justify-between gap-2"
                    >
                        <div class="min-w-0">
                            <p class="text-xs font-medium truncate">
                                {{ c.cashier_name }}
                            </p>
                            <p class="text-[10px] opacity-60">
                                {{ c.count }} sale{{ c.count === 1 ? "" : "s" }}
                            </p>
                            <p
                                v-if="c.commission > 0"
                                class="text-[10px] opacity-60"
                            >
                                Commission: {{ money(c.commission) }}
                            </p>
                        </div>
                        <span class="text-sm font-semibold shrink-0">{{
                            money(c.total)
                        }}</span>
                    </div>
                </div>
            </div>

            <!-- Top Items -->
            <div class="rounded-xl bg-base-100/60 p-3 sm:p-4">
                <h2 class="text-sm font-bold mb-3">Top Items</h2>
                <div
                    v-if="!topItems.length"
                    class="flex h-24 items-center justify-center text-xs opacity-60"
                >
                    No items sold.
                </div>
                <div v-else class="space-y-2 max-h-64 overflow-y-auto pr-1">
                    <div
                        v-for="(item, i) in topItems"
                        :key="i"
                        class="flex items-start justify-between gap-2"
                    >
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center gap-1">
                                <span
                                    class="text-[10px] opacity-60 w-4 shrink-0"
                                    >#{{ i + 1 }}</span
                                >
                                <p class="text-xs font-medium truncate">
                                    {{ item.item_name }}
                                </p>
                            </div>
                            <p class="text-[10px] opacity-60 ml-5">
                                {{
                                    item.item_type === "service"
                                        ? "Service"
                                        : "Product"
                                }}
                                <span v-if="item.item_sku"
                                    >· {{ item.item_sku }}</span
                                >
                                · {{ item.quantity_sold }} sold
                            </p>
                        </div>
                        <span class="text-sm font-semibold shrink-0">{{
                            money(item.total_sales)
                        }}</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Transactions -->
        <div class="rounded-xl bg-base-100/60 p-3 sm:p-4">
            <div class="flex items-center justify-between mb-3">
                <h2 class="text-sm font-bold">Transactions</h2>
                <span class="text-[11px] opacity-60"
                    >{{ transactions.total }} total</span
                >
            </div>

            <div
                v-if="!hasTransactions"
                class="flex h-32 items-center justify-center text-xs opacity-60"
            >
                No transactions in this range.
            </div>

            <div v-else class="overflow-x-auto">
                <table class="table table-sm w-full">
                    <thead>
                        <tr class="text-[11px] uppercase opacity-70">
                            <th>Reference</th>
                            <th class="hidden sm:table-cell">Date</th>
                            <th class="hidden md:table-cell">Cashier</th>
                            <th class="hidden lg:table-cell">Payment</th>
                            <th class="text-right">Discounts</th>
                            <th class="text-right hidden xl:table-cell">
                                Commission
                            </th>
                            <th class="text-right">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="t in transactions.data"
                            :key="t.id"
                            class="hover:bg-base-200/40"
                        >
                            <td class="text-xs font-medium truncate max-w-40">
                                {{ t.reference_no }}
                                <div class="text-[10px] opacity-60 sm:hidden">
                                    {{ formatDate(t.business_date) }}
                                </div>
                            </td>
                            <td class="text-xs hidden sm:table-cell">
                                {{ formatDate(t.business_date) }}
                                <span class="text-[10px] opacity-60 ml-1">{{
                                    t.created_at
                                }}</span>
                            </td>
                            <td
                                class="text-xs hidden md:table-cell truncate max-w-40"
                            >
                                {{ t.cashier_name }}
                            </td>
                            <td class="hidden lg:table-cell">
                                <span
                                    class="badge badge-sm rounded-full capitalize"
                                    :class="paymentBadge(t.payment_method)"
                                >
                                    {{ t.payment_method }}
                                </span>
                            </td>
                            <td class="text-right text-xs">
                                <span v-if="t.discount > 0" class="text-warning"
                                    >−{{ money(t.discount) }}</span
                                >
                                <span v-else class="opacity-40">—</span>
                            </td>
                            <td class="text-right text-xs hidden xl:table-cell">
                                <span v-if="t.commission > 0">{{
                                    money(t.commission)
                                }}</span>
                                <span v-else class="opacity-40">—</span>
                            </td>
                            <td class="text-right text-xs font-semibold">
                                {{ money(t.total) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div
                v-if="transactions.links && transactions.links.length > 3"
                class="mt-4 flex justify-center"
            >
                <div class="join">
                    <component
                        :is="link.url ? 'a' : 'span'"
                        v-for="(link, i) in transactions.links"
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
