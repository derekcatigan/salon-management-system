<!-- resources\js\Pages\Website\AppointmentHistoryWeb.vue -->
<script setup>
import { ref, computed, watch } from "vue";
import { Head, Link, router } from "@inertiajs/vue3";
import WebLayout from "@/Layouts/WebLayout.vue";

defineOptions({ layout: WebLayout });

const props = defineProps({
    bookings: { type: Object, required: true },
    stats: { type: Object, required: true },
    filters: { type: Object, required: true },
    statusOptions: { type: Array, default: () => [] },
});

const localSearch = ref(props.filters.q ?? "");
const localFrom = ref(props.filters.from ?? "");
const localTo = ref(props.filters.to ?? "");

const activeStatus = computed(() => props.filters.status ?? "all");

const statusChips = computed(() => [
    { key: "all", label: "All", count: props.stats.total },
    ...props.statusOptions.map((s) => ({
        key: s.value,
        label: s.label,
        count: props.stats[s.value] ?? 0,
    })),
]);

const applyFilters = (overrides = {}) => {
    const query = {
        status: overrides.status ?? activeStatus.value,
        from: overrides.from ?? (localFrom.value || undefined),
        to: overrides.to ?? (localTo.value || undefined),
        q: overrides.q ?? (localSearch.value || undefined),
    };

    router.get(route("appointment.history.index"), query, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
};

const selectStatus = (key) => applyFilters({ status: key });
const applyDateFilters = () => applyFilters();

const resetFilters = () => {
    localSearch.value = "";
    localFrom.value = "";
    localTo.value = "";

    router.get(
        route("appointment.history.index"),
        {},
        { preserveState: true, preserveScroll: true, replace: true },
    );
};

let searchTimer = null;
watch(localSearch, (val) => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => applyFilters({ q: val }), 350);
});

const formatPrice = (v) =>
    new Intl.NumberFormat("en-PH", {
        style: "currency",
        currency: "PHP",
        minimumFractionDigits: 0,
    }).format(v);

const formatDate = (iso) => {
    if (!iso) return "";
    const d = new Date(iso + "T00:00:00");
    return d.toLocaleDateString(undefined, {
        weekday: "short",
        month: "short",
        day: "numeric",
        year: "numeric",
    });
};

/* Map statuses to palette-safe chips */
const badgeStyle = (color) => {
    const map = {
        warning: { bg: "#fdf0f3", fg: "#a06b76", bd: "#f4d9dd" },
        info: { bg: "#fdf0f3", fg: "#7a2f3d", bd: "#f4d9dd" },
        success: { bg: "#fdf0f3", fg: "#7a2f3d", bd: "#f4d9dd" },
        error: { bg: "#ffffff", fg: "#a68888", bd: "#ead9dc" },
    };
    return map[color] ?? map.info;
};

const isPast = (iso) => {
    if (!iso) return false;
    const today = new Date().toISOString().slice(0, 10);
    return iso < today;
};

const isEmpty = computed(() => (props.bookings.data ?? []).length === 0);
</script>

<template>
    <Head title="My Appointments" />

    <div
        class="overflow-x-hidden"
        style="background-color: #ffffff; color: #4a2b2b"
    >
        <!-- HERO -->
        <section class="pt-16 pb-10 sm:pt-24 sm:pb-14">
            <div class="container mx-auto px-4 sm:px-6 lg:px-10">
                <div
                    class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-4"
                >
                    <div>
                        <p
                            class="text-xs uppercase tracking-[0.2em] font-medium mb-3"
                            style="color: #a68888"
                        >
                            My appointments
                        </p>
                        <h1
                            class="text-3xl sm:text-4xl lg:text-5xl font-bold tracking-tight leading-tight"
                        >
                            Your booking history.
                        </h1>
                        <p
                            class="mt-3 max-w-xl leading-relaxed"
                            style="color: #7a5c5c"
                        >
                            Track the status of every appointment you've booked
                            with us.
                        </p>
                    </div>

                    <Link
                        :href="route('appointment.web.index')"
                        class="btn rounded-md px-6 h-11 normal-case text-sm font-medium border-0 self-start sm:self-auto"
                        style="background-color: #c9a44c; color: #ffffff"
                    >
                        New booking
                        <i
                            class="hgi hgi-stroke hgi-rounded hgi-arrow-right-01 ml-1"
                        ></i>
                    </Link>
                </div>

                <!-- Summary tiles -->
                <div class="mt-8 grid grid-cols-2 sm:grid-cols-4 gap-3">
                    <div
                        class="rounded-lg border p-4"
                        style="border-color: #f0e6e0"
                    >
                        <p
                            class="text-xs uppercase tracking-wider font-medium"
                            style="color: #a68888"
                        >
                            Total
                        </p>
                        <p class="text-2xl font-bold mt-1">
                            {{ stats.total }}
                        </p>
                    </div>
                    <div
                        class="rounded-lg border p-4"
                        style="background-color: #fdf0f3; border-color: #f4d9dd"
                    >
                        <p
                            class="text-xs uppercase tracking-wider font-medium"
                            style="color: #a06b76"
                        >
                            Pending
                        </p>
                        <p class="text-2xl font-bold mt-1">
                            {{ stats.pending }}
                        </p>
                    </div>
                    <div
                        class="rounded-lg border p-4"
                        style="background-color: #fdf0f3; border-color: #f4d9dd"
                    >
                        <p
                            class="text-xs uppercase tracking-wider font-medium"
                            style="color: #a06b76"
                        >
                            Confirmed
                        </p>
                        <p class="text-2xl font-bold mt-1">
                            {{ stats.confirmed }}
                        </p>
                    </div>
                    <div
                        class="rounded-lg border p-4"
                        style="border-color: #f0e6e0"
                    >
                        <p
                            class="text-xs uppercase tracking-wider font-medium"
                            style="color: #a68888"
                        >
                            Completed
                        </p>
                        <p class="text-2xl font-bold mt-1">
                            {{ stats.completed }}
                        </p>
                    </div>
                </div>
            </div>
        </section>

        <!-- FILTERS -->
        <section class="pb-6">
            <div class="container mx-auto px-4 sm:px-6 lg:px-10 space-y-4">
                <!-- Status chips -->
                <div class="flex flex-wrap gap-2">
                    <button
                        v-for="chip in statusChips"
                        :key="chip.key"
                        type="button"
                        class="btn btn-sm rounded-md normal-case text-xs font-medium"
                        :style="
                            activeStatus === chip.key
                                ? 'background-color: #c9a44c; color: #ffffff; border: none;'
                                : 'background-color: #ffffff; color: #4a2b2b; border: 1px solid #ead9dc;'
                        "
                        @click="selectStatus(chip.key)"
                    >
                        {{ chip.label }}
                        <span
                            class="badge badge-sm rounded-md ml-1 border-0"
                            :style="
                                activeStatus === chip.key
                                    ? 'background-color: rgba(255,255,255,0.2); color: #ffffff;'
                                    : 'background-color: #fdf0f3; color: #a06b76;'
                            "
                        >
                            {{ chip.count }}
                        </span>
                    </button>
                </div>

                <!-- Search + dates -->
                <div class="rounded-lg border" style="border-color: #f0e6e0">
                    <div class="p-4 sm:p-5">
                        <div class="grid grid-cols-1 md:grid-cols-12 gap-3">
                            <div class="md:col-span-5">
                                <label
                                    class="text-xs uppercase tracking-wider font-medium"
                                    style="color: #a68888"
                                >
                                    Search
                                </label>
                                <div class="relative mt-1">
                                    <span
                                        class="absolute inset-y-0 left-0 flex items-center pl-3"
                                        style="color: #a68888"
                                    >
                                        <i
                                            class="hgi hgi-stroke hgi-rounded hgi-search-01 text-lg"
                                        ></i>
                                    </span>
                                    <input
                                        v-model="localSearch"
                                        type="text"
                                        placeholder="Reference no. or service name"
                                        class="input input-bordered w-full rounded-md pl-10"
                                        style="border-color: #ead9dc"
                                    />
                                </div>
                            </div>

                            <div class="md:col-span-3">
                                <label
                                    class="text-xs uppercase tracking-wider font-medium"
                                    style="color: #a68888"
                                >
                                    From
                                </label>
                                <input
                                    v-model="localFrom"
                                    type="date"
                                    class="input input-bordered w-full rounded-md mt-1"
                                    style="border-color: #ead9dc"
                                    @change="applyDateFilters"
                                />
                            </div>

                            <div class="md:col-span-3">
                                <label
                                    class="text-xs uppercase tracking-wider font-medium"
                                    style="color: #a68888"
                                >
                                    To
                                </label>
                                <input
                                    v-model="localTo"
                                    type="date"
                                    class="input input-bordered w-full rounded-md mt-1"
                                    style="border-color: #ead9dc"
                                    @change="applyDateFilters"
                                />
                            </div>

                            <div class="md:col-span-1 flex items-end">
                                <button
                                    type="button"
                                    class="btn btn-ghost btn-square rounded-md w-full md:w-auto"
                                    title="Reset filters"
                                    @click="resetFilters"
                                >
                                    <i
                                        class="hgi hgi-stroke hgi-rounded hgi-filter-reset"
                                    ></i>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- LIST -->
        <section class="pb-20">
            <div class="container mx-auto px-4 sm:px-6 lg:px-10">
                <!-- Empty state -->
                <div
                    v-if="isEmpty"
                    class="rounded-lg border border-dashed"
                    style="border-color: #ead9dc"
                >
                    <div
                        class="flex flex-col items-center text-center py-16 px-4"
                    >
                        <div
                            class="rounded-full p-4 mb-3"
                            style="background-color: #fdf0f3"
                        >
                            <i
                                class="hgi hgi-stroke hgi-rounded hgi-calendar-x text-4xl"
                                style="color: #a06b76"
                            ></i>
                        </div>
                        <h3 class="font-semibold text-lg">
                            No appointments found
                        </h3>
                        <p class="text-sm max-w-sm mt-1" style="color: #a68888">
                            Try adjusting the filters, or book your first
                            appointment — it only takes a minute.
                        </p>
                        <Link
                            :href="route('appointment.web.index')"
                            class="btn rounded-md px-6 h-10 normal-case text-sm font-medium border-0 mt-4"
                            style="background-color: #c9a44c; color: #ffffff"
                        >
                            Book appointment
                        </Link>
                    </div>
                </div>

                <!-- Cards -->
                <!-- Cards -->
                <div
                    v-else
                    class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4"
                >
                    <div
                        v-for="booking in bookings.data"
                        :key="booking.id"
                        class="rounded-lg border"
                        style="border-color: #f0e6e0; background-color: #ffffff"
                    >
                        <div class="p-5 space-y-3">
                            <!-- Header -->
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <p
                                        class="text-xs uppercase tracking-wider font-medium"
                                        style="color: #a68888"
                                    >
                                        {{ booking.reference_no }}
                                    </p>
                                    <h3
                                        class="font-semibold text-base leading-tight mt-1 truncate"
                                    >
                                        {{ booking.service_name }}
                                    </h3>
                                    <p
                                        class="text-xs mt-0.5"
                                        style="color: #a68888"
                                    >
                                        {{ booking.service_category }}
                                    </p>
                                </div>
                                <span
                                    class="rounded-md text-xs font-medium px-2.5 py-1 shrink-0 border"
                                    :style="{
                                        backgroundColor: badgeStyle(
                                            booking.status_color,
                                        ).bg,
                                        color: badgeStyle(booking.status_color)
                                            .fg,
                                        borderColor: badgeStyle(
                                            booking.status_color,
                                        ).bd,
                                    }"
                                >
                                    {{ booking.status_label }}
                                </span>
                            </div>

                            <!-- Service items -->
                            <div
                                v-if="booking.items && booking.items.length"
                                class="pt-3 border-t space-y-1.5"
                                style="border-color: #f0e6e0"
                            >
                                <div
                                    v-for="item in booking.items"
                                    :key="item.id"
                                    class="flex items-center justify-between gap-2 text-xs"
                                >
                                    <span
                                        class="truncate"
                                        style="color: #7a5c5c"
                                        >{{ item.service_name }}</span
                                    >
                                    <div
                                        class="flex items-center gap-2 shrink-0"
                                    >
                                        <span class="font-medium">{{
                                            formatPrice(item.service_price)
                                        }}</span>
                                        <span style="color: #a68888"
                                            >{{ item.service_duration }}m</span
                                        >
                                    </div>
                                </div>
                            </div>

                            <!-- Date/time -->
                            <div
                                class="grid grid-cols-2 gap-3 pt-3 border-t"
                                style="border-color: #f0e6e0"
                            >
                                <div>
                                    <p class="text-xs" style="color: #a68888">
                                        Date
                                    </p>
                                    <p class="font-medium text-sm mt-0.5">
                                        {{ formatDate(booking.booking_date) }}
                                    </p>
                                </div>
                                <div>
                                    <p class="text-xs" style="color: #a68888">
                                        Time
                                    </p>
                                    <p class="font-medium text-sm mt-0.5">
                                        {{ booking.time_slot }}
                                    </p>
                                </div>
                            </div>

                            <!-- Totals -->
                            <div
                                class="flex items-center justify-between pt-3 border-t"
                                style="border-color: #f0e6e0"
                            >
                                <span class="font-semibold text-sm">{{
                                    formatPrice(booking.service_price)
                                }}</span>
                                <span class="text-xs" style="color: #a68888"
                                    >{{ booking.service_duration }} min</span
                                >
                            </div>

                            <!-- Notes -->
                            <p
                                v-if="booking.notes"
                                class="text-xs italic line-clamp-2 pt-1"
                                style="color: #a68888"
                            >
                                "{{ booking.notes }}"
                            </p>

                            <!-- Past marker -->
                            <div
                                v-if="
                                    isPast(booking.booking_date) &&
                                    ['pending', 'confirmed'].includes(
                                        booking.status,
                                    )
                                "
                                class="rounded-md border px-3 py-2 text-xs"
                                style="
                                    background-color: #fdf0f3;
                                    border-color: #f4d9dd;
                                    color: #7a2f3d;
                                "
                            >
                                This appointment date has passed.
                            </div>

                            <!-- Actions -->
                            <div
                                v-if="booking.is_editable"
                                class="pt-2 border-t"
                                style="border-color: #f0e6e0"
                            >
                                <Link
                                    :href="
                                        route('appointment.web.index') +
                                        '?edit=' +
                                        booking.id
                                    "
                                    class="btn btn-sm rounded-md w-full normal-case text-xs font-medium"
                                    style="
                                        background-color: #c9a44c;
                                        color: #ffffff;
                                        border: none;
                                    "
                                >
                                    <i
                                        class="hgi hgi-stroke hgi-rounded hgi-edit-02 mr-1"
                                    ></i>
                                    Add or remove services
                                </Link>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Pagination -->
                <div
                    v-if="bookings.links && bookings.links.length > 3"
                    class="mt-8 flex justify-center"
                >
                    <div class="join">
                        <component
                            :is="link.url ? 'a' : 'span'"
                            v-for="(link, i) in bookings.links"
                            :key="i"
                            :href="link.url || '#'"
                            class="join-item btn btn-sm rounded-none"
                            :style="
                                link.active
                                    ? 'background-color: #c9a44c; color: #ffffff; border-color: #c9a44c;'
                                    : ''
                            "
                            :class="{ 'btn-disabled': !link.url }"
                            v-html="link.label"
                        />
                    </div>
                </div>
            </div>
        </section>
    </div>
</template>
