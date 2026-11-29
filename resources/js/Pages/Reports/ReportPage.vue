<!-- resources\js\Pages\Reports\ReportPage.vue -->
<script setup>
import { computed } from "vue";
import { Head, Link, usePage } from "@inertiajs/vue3";
import Layout from "@/Layouts/Layout.vue";

defineOptions({ layout: Layout });

const page = usePage();

/* ------------------------------------------------------------------ */
/* Current user + role                                                */
/* ------------------------------------------------------------------ */
const currentRole = computed(() => page.props.auth?.user?.role ?? null);

/* ------------------------------------------------------------------ */
/* Report catalog                                                     */
/* ------------------------------------------------------------------ */
/* roles: "admin" | "staff" | both.  Omit = both by default.          */
const allReports = [
    {
        title: "Teller Report",
        description:
            "Daily cash drawer summaries, sales totals, and payment breakdowns per cashier.",
        icon: "hgi hgi-stroke hgi-rounded hgi-receipt-text",
        color: "from-amber-400/20 to-orange-500/10",
        accent: "text-amber-600",
        route: "teller.report.index",
        enabled: true,
        roles: ["admin", "staff"],
    },
    {
        title: "Sales Report",
        description:
            "Revenue, discounts, and top-selling services and products.",
        icon: "hgi hgi-stroke hgi-rounded hgi-chart-line-data-01",
        color: "from-emerald-400/20 to-teal-500/10",
        accent: "text-emerald-600",
        route: "report.sales.index",
        enabled: true,
        roles: ["admin"],
    },
    {
        title: "Inventory Report",
        description:
            "Current stock levels, low stock items, and out-of-stock products.",
        icon: "hgi hgi-stroke hgi-rounded hgi-package",
        color: "from-sky-400/20 to-blue-500/10",
        accent: "text-sky-600",
        route: "report.inventory.index",
        enabled: true,
        roles: ["admin", "staff"],
    },
    {
        title: "Appointments Report",
        description:
            "Booking history, status breakdown, and no-show statistics.",
        icon: "hgi hgi-stroke hgi-rounded hgi-calendar-03",
        color: "from-violet-400/20 to-purple-500/10",
        accent: "text-violet-600",
        route: null,
        enabled: false,
        roles: ["admin"],
    },
];

const visibleReports = computed(() =>
    allReports.filter(
        (r) =>
            !r.roles ||
            r.roles.length === 0 ||
            r.roles.includes(currentRole.value),
    ),
);
</script>

<template>
    <Head title="Reports" />

    <div class="p-4 sm:p-6 lg:p-8 max-w-7xl mx-auto">
        <!-- Header -->
        <div class="mb-6 sm:mb-8">
            <h1 class="text-2xl sm:text-3xl font-extrabold tracking-tight">
                Reports
            </h1>
            <p class="text-sm text-base-content/70 mt-1 max-w-2xl">
                Pick a report to view detailed records and export them for
                record-keeping.
            </p>
        </div>

        <!-- Empty state (all visible reports are filtered out) -->
        <div
            v-if="!visibleReports.length"
            class="card bg-base-100 border border-dashed border-base-300 rounded-3xl"
        >
            <div class="card-body items-center text-center py-16">
                <div class="rounded-full bg-base-200 p-4 mb-2">
                    <i
                        class="hgi hgi-stroke hgi-rounded hgi-chart text-4xl opacity-40"
                    ></i>
                </div>
                <h3 class="font-semibold text-lg">
                    No reports available for your role
                </h3>
                <p class="text-sm text-base-content/60 max-w-sm mt-1">
                    Contact an administrator if you believe this is a mistake.
                </p>
            </div>
        </div>

        <!-- Grid -->
        <div
            v-else
            class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-4 sm:gap-5"
        >
            <template v-for="report in visibleReports" :key="report.title">
                <!-- Active card -->
                <Link
                    v-if="report.enabled"
                    :href="route(report.route)"
                    class="group relative card bg-base-100 border border-base-300/60 rounded-3xl shadow-sm hover:shadow-xl hover:-translate-y-0.5 transition-all duration-200 overflow-hidden"
                >
                    <div
                        class="absolute inset-0 bg-linear-to-br opacity-0 group-hover:opacity-100 transition-opacity"
                        :class="report.color"
                    ></div>

                    <div class="relative card-body p-5 sm:p-6 gap-3">
                        <div
                            class="rounded-2xl bg-base-200 p-3 w-fit group-hover:bg-base-100 transition-colors"
                        >
                            <i
                                :class="[
                                    report.icon,
                                    'text-2xl',
                                    report.accent,
                                ]"
                            ></i>
                        </div>

                        <div class="min-w-0">
                            <h2
                                class="font-bold text-lg leading-tight tracking-tight"
                            >
                                {{ report.title }}
                            </h2>
                            <p class="text-sm text-base-content/60 mt-1">
                                {{ report.description }}
                            </p>
                        </div>

                        <div
                            class="mt-2 flex items-center gap-1 text-sm font-medium"
                            :class="report.accent"
                        >
                            Open report
                            <i
                                class="hgi hgi-stroke hgi-rounded hgi-arrow-right-01 transition-transform group-hover:translate-x-1"
                            ></i>
                        </div>
                    </div>
                </Link>

                <!-- Disabled card -->
                <div
                    v-else
                    class="card bg-base-100/60 border border-dashed border-base-300 rounded-3xl opacity-70"
                >
                    <div class="card-body p-5 sm:p-6 gap-3">
                        <div class="rounded-2xl bg-base-200 p-3 w-fit">
                            <i
                                :class="[report.icon, 'text-2xl', 'opacity-50']"
                            ></i>
                        </div>

                        <div class="min-w-0">
                            <h2
                                class="font-bold text-lg leading-tight tracking-tight"
                            >
                                {{ report.title }}
                            </h2>
                            <p class="text-sm text-base-content/60 mt-1">
                                {{ report.description }}
                            </p>
                        </div>

                        <span class="badge badge-ghost badge-sm mt-2 w-fit">
                            Coming soon
                        </span>
                    </div>
                </div>
            </template>
        </div>
    </div>
</template>
