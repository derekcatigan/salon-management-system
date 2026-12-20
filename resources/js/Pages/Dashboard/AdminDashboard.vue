<!-- resources/js/Pages/Dashboard/AdminDashboard.vue -->
<script setup>
import { computed } from "vue";
import { router } from "@inertiajs/vue3";
import Layout from "@/Layouts/Layout.vue";
import BarChart from "@/Components/Charts/BarChart.vue";
import LineChart from "@/Components/Charts/LineChart.vue";
import DoughnutChart from "@/Components/Charts/DoughnutChart.vue";

defineOptions({ layout: Layout });

const props = defineProps({
    userStats: { type: Object, required: true },
    inventoryStats: { type: Object, required: true },
    serviceStats: { type: Object, required: true },
    appointmentStats: { type: Object, required: true },
    salesStats: { type: Object, required: true },
    denominationStats: { type: Object, required: true },
    topProducts: { type: Array, required: true },
    servicesByCategory: { type: Array, required: true },
    salesTrend: { type: Array, required: true },
});

const greeting = computed(() => {
    const h = new Date().getHours();
    if (h < 12) return "Good morning";
    if (h < 18) return "Good afternoon";
    return "Good evening";
});

const refresh = () => {
    router.reload({ preserveScroll: true });
};

/* Primary KPIs — always shown at top */
const primaryKpis = computed(() => [
    {
        label: "Total Users",
        value: props.userStats.total,
        sub: `${props.userStats.active} active · ${props.userStats.inactive} inactive`,
        icon: "hgi-user-group",
        accent: "#8b5cf6",
        bg: "rgba(139, 92, 246, 0.10)",
    },
    {
        label: "Appointments",
        value: props.appointmentStats.total,
        sub: `${props.appointmentStats.completed} completed · ${props.appointmentStats.cancelled} cancelled`,
        icon: "hgi-calendar-03",
        accent: "#3b82f6",
        bg: "rgba(59, 130, 246, 0.10)",
    },
    {
        label: "Today's Revenue",
        value: money(props.salesStats.today_revenue),
        sub: `${props.salesStats.today_count} sales today`,
        icon: "hgi-money-receive-circle",
        accent: "#10b981",
        bg: "rgba(16, 185, 129, 0.10)",
        highlight: true,
    },
    {
        label: "Net Sales",
        value: money(props.salesStats.net_sales),
        sub: `Gross ${money(props.salesStats.gross_sales)}`,
        icon: "hgi-money-bag-02",
        accent: "#c9a44c",
        bg: "rgba(201, 164, 76, 0.10)",
    },
]);

/* Appointment mini-tiles */
const appointmentTiles = computed(() => [
    {
        label: "Pending",
        value: props.appointmentStats.pending,
        color: "#f59e0b",
    },
    {
        label: "Confirmed",
        value: props.appointmentStats.confirmed,
        color: "#3b82f6",
    },
    {
        label: "Completed",
        value: props.appointmentStats.completed,
        color: "#10b981",
    },
    {
        label: "Cancelled",
        value: props.appointmentStats.cancelled,
        color: "#ef4444",
    },
]);

/* Sales breakdown tiles */
const salesTiles = computed(() => [
    {
        label: "Total Sales",
        value: props.salesStats.total_count,
        isMoney: false,
    },
    {
        label: "Subtotal",
        value: money(props.salesStats.subtotal),
        isMoney: true,
    },
    {
        label: "Gross Sales",
        value: money(props.salesStats.gross_sales),
        tone: "primary",
    },
    {
        label: "Total Discounts",
        value: money(props.salesStats.total_discounts),
        tone: "warning",
    },
    {
        label: "Commission",
        value: money(props.salesStats.commission),
        tone: "info",
    },
    {
        label: "Net Sales",
        value: money(props.salesStats.net_sales),
        tone: "success",
    },
]);

/* Discount / commission tiles */
const discountTiles = computed(() => [
    {
        label: "Promo Discount",
        value: money(props.salesStats.promo_discount),
        color: "#f59e0b",
    },
    {
        label: "% Discount",
        value: money(props.salesStats.percentage_discount),
        color: "#3b82f6",
    },
    {
        label: "Referral Discount",
        value: money(props.salesStats.referral_discount),
        color: "#8b5cf6",
    },
    {
        label: "Commission",
        value: money(props.salesStats.commission),
        color: "#ec4899",
    },
]);

/* Inventory & cash */
const opsTiles = computed(() => [
    {
        label: "Products",
        value: props.inventoryStats.total_products,
        sub: `Value ${money(props.inventoryStats.total_value)}`,
        icon: "hgi-package",
        accent: "#3b82f6",
        bg: "rgba(59, 130, 246, 0.10)",
    },
    {
        label: "Services",
        value: props.serviceStats.total,
        sub: `${props.serviceStats.active} active`,
        icon: "hgi-sparkles",
        accent: "#8b5cf6",
        bg: "rgba(139, 92, 246, 0.10)",
    },
    {
        label: "Low Stock",
        value: props.inventoryStats.low_stock,
        sub: "Reorder soon",
        icon: "hgi-alert-02",
        accent: "#f59e0b",
        bg: "rgba(245, 158, 11, 0.10)",
    },
    {
        label: "Out of Stock",
        value: props.inventoryStats.out_of_stock,
        sub: "Restock now",
        icon: "hgi-cancel-circle",
        accent: "#ef4444",
        bg: "rgba(239, 68, 68, 0.10)",
    },
]);

const cashTiles = computed(() => [
    {
        label: "Cash In Today",
        value: money(props.denominationStats.today_cash_in),
        icon: "hgi-arrow-down-01",
        accent: "#10b981",
        bg: "rgba(16, 185, 129, 0.10)",
    },
    {
        label: "Cash Out Today",
        value: money(props.denominationStats.today_cash_out),
        icon: "hgi-arrow-up-01",
        accent: "#ef4444",
        bg: "rgba(239, 68, 68, 0.10)",
    },
]);

function money(n) {
    return (
        "₱" +
        Number(n || 0).toLocaleString("en-PH", {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2,
        })
    );
}
</script>

<template>
    <div class="mx-auto max-w-7xl space-y-6 p-3 sm:p-5 lg:p-6">
        <!-- ==================== Header ==================== -->
        <div
            class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between"
        >
            <div>
                <p
                    class="text-xs uppercase tracking-widest opacity-60 font-medium"
                >
                    {{ greeting }}, Admin
                </p>
                <h1
                    class="mt-1 text-2xl sm:text-3xl font-extrabold tracking-tight"
                >
                    Dashboard
                </h1>
                <p class="mt-1 text-sm opacity-60">
                    Live snapshot of users, appointments, sales, and inventory.
                </p>
            </div>

            <button
                type="button"
                class="btn btn-ghost btn-sm rounded-full border border-base-300 self-start sm:self-auto"
                @click="refresh"
            >
                <i class="hgi hgi-stroke hgi-rounded hgi-refresh"></i>
                Refresh
            </button>
        </div>

        <!-- ==================== Primary KPIs ==================== -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <div
                v-for="kpi in primaryKpis"
                :key="kpi.label"
                class="group relative rounded-2xl border border-base-300/60 bg-base-100 p-5 shadow-sm hover:shadow-lg transition-all duration-200 overflow-hidden"
            >
                <!-- Accent strip -->
                <div
                    class="absolute left-0 top-0 bottom-0 w-1"
                    :style="{ backgroundColor: kpi.accent }"
                ></div>

                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0 flex-1">
                        <p
                            class="text-[11px] uppercase tracking-widest font-semibold opacity-60"
                        >
                            {{ kpi.label }}
                        </p>
                        <p
                            class="mt-2 text-2xl sm:text-3xl font-extrabold tracking-tight"
                            :class="kpi.highlight ? 'text-primary' : ''"
                        >
                            {{ kpi.value }}
                        </p>
                        <p class="mt-1 text-xs opacity-60 truncate">
                            {{ kpi.sub }}
                        </p>
                    </div>

                    <div
                        class="shrink-0 w-12 h-12 rounded-full flex items-center justify-center"
                        :style="{ backgroundColor: kpi.bg, color: kpi.accent }"
                    >
                        <i
                            :class="`hgi hgi-stroke hgi-rounded hgi-${kpi.icon} text-2xl`"
                        ></i>
                    </div>
                </div>
            </div>
        </div>

        <!-- ==================== Appointments ==================== -->
        <section
            class="rounded-2xl border border-base-300/60 bg-base-100 p-5 shadow-sm"
        >
            <div class="flex items-center justify-between mb-4">
                <div>
                    <h2 class="text-sm font-bold tracking-tight">
                        Appointments
                    </h2>
                    <p class="text-xs opacity-60 mt-0.5">
                        Total {{ appointmentStats.total }} across all statuses
                    </p>
                </div>
                <span
                    class="badge badge-lg rounded-full font-semibold"
                    :style="{
                        backgroundColor: 'rgba(59, 130, 246, 0.10)',
                        color: '#3b82f6',
                        border: 'none',
                    }"
                >
                    {{ appointmentStats.total }}
                </span>
            </div>

            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                <div
                    v-for="t in appointmentTiles"
                    :key="t.label"
                    class="rounded-xl border border-base-300/60 bg-base-200/40 p-4"
                >
                    <div class="flex items-center gap-2">
                        <span
                            class="w-2 h-2 rounded-full"
                            :style="{ backgroundColor: t.color }"
                        ></span>
                        <span
                            class="text-[10px] uppercase tracking-widest opacity-60 font-medium"
                        >
                            {{ t.label }}
                        </span>
                    </div>
                    <p
                        class="mt-2 text-2xl font-extrabold"
                        :style="{ color: t.color }"
                    >
                        {{ t.value }}
                    </p>
                </div>
            </div>
        </section>

        <!-- ==================== Sales Breakdown ==================== -->
        <section
            class="rounded-2xl border border-base-300/60 bg-base-100 p-5 shadow-sm"
        >
            <div
                class="flex flex-col gap-1 sm:flex-row sm:items-center sm:justify-between mb-4"
            >
                <div>
                    <h2 class="text-sm font-bold tracking-tight">
                        Sales Breakdown
                    </h2>
                    <p class="text-xs opacity-60 mt-0.5">
                        {{ salesStats.total_count }} total · This month
                        {{ money(salesStats.month_revenue) }}
                    </p>
                </div>
                <span class="text-xs opacity-60">
                    {{ salesStats.month_count }} sales this month
                </span>
            </div>

            <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3">
                <div
                    v-for="t in salesTiles"
                    :key="t.label"
                    class="rounded-xl border border-base-300/60 bg-base-200/40 p-4"
                >
                    <p
                        class="text-[10px] uppercase tracking-widest opacity-60 font-medium"
                    >
                        {{ t.label }}
                    </p>
                    <p
                        class="mt-2 text-lg font-bold tracking-tight"
                        :class="{
                            'text-primary': t.tone === 'primary',
                            'text-warning': t.tone === 'warning',
                            'text-info': t.tone === 'info',
                            'text-success': t.tone === 'success',
                        }"
                    >
                        {{ t.value }}
                    </p>
                </div>
            </div>
        </section>

        <!-- ==================== Discounts & Commission ==================== -->
        <section
            class="rounded-2xl border border-base-300/60 bg-base-100 p-5 shadow-sm"
        >
            <div class="mb-4">
                <h2 class="text-sm font-bold tracking-tight">
                    Promos, Discounts &amp; Commissions
                </h2>
                <p class="text-xs opacity-60 mt-0.5">
                    Where the money goes — before it hits your net.
                </p>
            </div>

            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                <div
                    v-for="t in discountTiles"
                    :key="t.label"
                    class="rounded-xl border border-base-300/60 bg-base-200/40 p-4"
                >
                    <div class="flex items-center gap-2">
                        <span
                            class="w-2 h-2 rounded-full"
                            :style="{ backgroundColor: t.color }"
                        ></span>
                        <p
                            class="text-[10px] uppercase tracking-widest opacity-60 font-medium"
                        >
                            {{ t.label }}
                        </p>
                    </div>
                    <p
                        class="mt-2 text-lg font-bold tracking-tight"
                        :style="{ color: t.color }"
                    >
                        {{ t.value }}
                    </p>
                </div>
            </div>
        </section>

        <!-- ==================== Charts row ==================== -->
        <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
            <!-- Sales trend -->
            <section
                class="rounded-2xl border border-base-300/60 bg-base-100 p-5 shadow-sm lg:col-span-2"
            >
                <div class="flex items-center justify-between mb-4">
                    <div>
                        <h2 class="text-sm font-bold tracking-tight">
                            Revenue · Last 7 Days
                        </h2>
                        <p class="text-xs opacity-60 mt-0.5">
                            Daily gross totals
                        </p>
                    </div>
                    <span class="text-xs opacity-60">
                        Month: {{ money(salesStats.month_revenue) }}
                    </span>
                </div>
                <LineChart
                    :labels="salesTrend.map((d) => d.label)"
                    :values="salesTrend.map((d) => d.value)"
                    :height="260"
                />
            </section>

            <!-- Top products -->
            <section
                class="rounded-2xl border border-base-300/60 bg-base-100 p-5 shadow-sm"
            >
                <div class="mb-4">
                    <h2 class="text-sm font-bold tracking-tight">
                        Top Products by Stock Value
                    </h2>
                    <p class="text-xs opacity-60 mt-0.5">
                        Which stock is worth the most on the shelf
                    </p>
                </div>
                <BarChart
                    :labels="topProducts.map((p) => p.name)"
                    :values="topProducts.map((p) => p.value)"
                    color="rgba(139, 92, 246, 0.75)"
                    :height="260"
                />
            </section>

            <!-- Services by category -->
            <section
                class="rounded-2xl border border-base-300/60 bg-base-100 p-5 shadow-sm"
            >
                <div class="mb-4">
                    <h2 class="text-sm font-bold tracking-tight">
                        Services by Category
                    </h2>
                    <p class="text-xs opacity-60 mt-0.5">
                        Menu spread across your service catalogue
                    </p>
                </div>
                <DoughnutChart
                    :labels="servicesByCategory.map((s) => s.label)"
                    :values="servicesByCategory.map((s) => s.value)"
                    :height="260"
                />
            </section>
        </div>

        <!-- ==================== Inventory & Services ==================== -->
        <section
            class="rounded-2xl border border-base-300/60 bg-base-100 p-5 shadow-sm"
        >
            <div class="mb-4">
                <h2 class="text-sm font-bold tracking-tight">
                    Inventory &amp; Services
                </h2>
                <p class="text-xs opacity-60 mt-0.5">
                    Stock health at a glance
                </p>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                <div
                    v-for="t in opsTiles"
                    :key="t.label"
                    class="relative rounded-xl border border-base-300/60 bg-base-200/40 p-4 overflow-hidden"
                >
                    <div
                        class="absolute left-0 top-0 bottom-0 w-1"
                        :style="{ backgroundColor: t.accent }"
                    ></div>

                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0 flex-1">
                            <p
                                class="text-[10px] uppercase tracking-widest opacity-60 font-medium"
                            >
                                {{ t.label }}
                            </p>
                            <p
                                class="mt-1 text-2xl font-extrabold tracking-tight"
                                :style="{ color: t.accent }"
                            >
                                {{ t.value }}
                            </p>
                            <p class="mt-0.5 text-xs opacity-60 truncate">
                                {{ t.sub }}
                            </p>
                        </div>

                        <div
                            class="shrink-0 w-10 h-10 rounded-full flex items-center justify-center"
                            :style="{ backgroundColor: t.bg, color: t.accent }"
                        >
                            <i
                                :class="`hgi hgi-stroke hgi-rounded hgi-${t.icon} text-xl`"
                            ></i>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- ==================== Cash today ==================== -->
        <section
            class="rounded-2xl border border-base-300/60 bg-base-100 p-5 shadow-sm"
        >
            <div class="mb-4">
                <h2 class="text-sm font-bold tracking-tight">Cash Today</h2>
                <p class="text-xs opacity-60 mt-0.5">
                    Drawer movement across all cashiers
                </p>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div
                    v-for="t in cashTiles"
                    :key="t.label"
                    class="relative rounded-xl border border-base-300/60 bg-base-200/40 p-5 overflow-hidden"
                >
                    <div
                        class="absolute left-0 top-0 bottom-0 w-1"
                        :style="{ backgroundColor: t.accent }"
                    ></div>

                    <div class="flex items-center justify-between gap-3">
                        <div class="min-w-0 flex-1">
                            <p
                                class="text-[10px] uppercase tracking-widest opacity-60 font-medium"
                            >
                                {{ t.label }}
                            </p>
                            <p
                                class="mt-1 text-2xl font-extrabold tracking-tight"
                                :style="{ color: t.accent }"
                            >
                                {{ t.value }}
                            </p>
                        </div>

                        <div
                            class="shrink-0 w-12 h-12 rounded-full flex items-center justify-center"
                            :style="{ backgroundColor: t.bg, color: t.accent }"
                        >
                            <i
                                :class="`hgi hgi-stroke hgi-rounded hgi-${t.icon} text-2xl`"
                            ></i>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </div>
</template>
