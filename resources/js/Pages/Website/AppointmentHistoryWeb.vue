<!-- resources\js\Pages\Website\AppointmentHistoryWeb.vue -->
<script setup>
import { ref, computed, watch, nextTick } from "vue";
import { Head, Link, router, useForm } from "@inertiajs/vue3";
import { toast } from "vue-sonner";
import WebLayout from "@/Layouts/WebLayout.vue";

defineOptions({ layout: WebLayout });

const props = defineProps({
    bookings: { type: Object, required: true },
    stats: { type: Object, required: true },
    filters: { type: Object, required: true },
    statusOptions: { type: Array, default: () => [] },
    timeSlots: { type: Array, default: () => [] },
    availability: { type: Object, default: () => ({}) },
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

/* ------------------------------------------------------------------ */
/* Cancel modal                                                        */
/* ------------------------------------------------------------------ */
const showCancelModal = ref(false);
const cancelTarget = ref(null);
const cancelReason = ref("");
const cancelNotes = ref("");
const cancelProcessing = ref(false);

const cancelReasons = [
    "Changed my mind",
    "Schedule conflict",
    "Feeling unwell",
    "Found another salon",
    "Financial reasons",
    "Other",
];

function openCancelModal(booking) {
    cancelTarget.value = booking;
    cancelReason.value = "";
    cancelNotes.value = "";
    showCancelModal.value = true;
}
function closeCancelModal() {
    showCancelModal.value = false;
    cancelTarget.value = null;
}

function submitCancel() {
    if (!cancelTarget.value) return;
    if (!cancelReason.value) {
        toast.error("Please pick a reason.");
        return;
    }
    cancelProcessing.value = true;
    router.post(
        route("appointment.web.cancel", cancelTarget.value.id),
        { reason: cancelReason.value, notes: cancelNotes.value || null },
        {
            preserveScroll: true,
            onSuccess: () => {
                closeCancelModal();
                toast.success("Booking cancelled.");
            },
            onError: (errors) => {
                Object.values(errors).forEach((e) => toast.error(e));
            },
            onFinish: () => {
                cancelProcessing.value = false;
            },
        },
    );
}

/* ------------------------------------------------------------------ */
/* Reschedule modal                                                    */
/* ------------------------------------------------------------------ */
const showRescheduleModal = ref(false);
const rescheduleTarget = ref(null);
const rescheduleForm = useForm({
    booking_date: "",
    time_slot: "",
    reason: "",
    notes: "",
});

const rescheduleReasons = [
    "Schedule conflict",
    "Feeling unwell",
    "Transportation issue",
    "Work emergency",
    "Weather",
    "Other",
];

/* Date helpers */
const today = new Date();
today.setHours(0, 0, 0, 0);
const todayIso = toIso(today);

function toIso(d) {
    const y = d.getFullYear();
    const m = String(d.getMonth() + 1).padStart(2, "0");
    const day = String(d.getDate()).padStart(2, "0");
    return `${y}-${m}-${day}`;
}
function pad2(n) {
    return String(n).padStart(2, "0");
}
function parseIso(iso) {
    const [y, m, d] = iso.split("-").map(Number);
    return new Date(y, m - 1, d);
}

const isDateFullyBlocked = (date) => {
    const day = props.availability?.[date];
    if (!day) return false;
    return Object.values(day).every((v) => v === false);
};
const isSlotAvailable = (date, slot) => {
    if (!date) return false;
    const day = props.availability?.[date];
    if (!day) return true;
    return day[slot] !== false;
};
const isPastSlot = (date, slot) => {
    if (!date) return false;
    const [time, meridiem] = slot.split(" ");
    const [hStr, mStr] = time.split(":");
    let h = parseInt(hStr, 10);
    const m = parseInt(mStr, 10);
    if (meridiem === "PM" && h !== 12) h += 12;
    if (meridiem === "AM" && h === 12) h = 0;
    const slotDate = parseIso(date);
    slotDate.setHours(h, m, 0, 0);
    return slotDate.getTime() < Date.now();
};

/* Calendar view state */
const initialRescheduleMonth = () => {
    if (rescheduleForm.booking_date) {
        const d = parseIso(rescheduleForm.booking_date);
        return new Date(d.getFullYear(), d.getMonth(), 1);
    }
    return new Date(today.getFullYear(), today.getMonth(), 1);
};
const rsViewMonth = ref(initialRescheduleMonth());
const rsViewYear = ref(rsViewMonth.value.getFullYear());

const rsMonthLabel = computed(() =>
    rsViewMonth.value.toLocaleDateString("en-US", {
        month: "long",
        year: "numeric",
    }),
);

const rsCalendarDays = computed(() => {
    const first = new Date(rsViewYear.value, rsViewMonth.value.getMonth(), 1);
    const startWeekday = first.getDay();
    const daysInMonth = new Date(
        rsViewYear.value,
        rsViewMonth.value.getMonth() + 1,
        0,
    ).getDate();

    const cells = [];
    for (let i = 0; i < startWeekday; i++) {
        cells.push({ key: `empty-${i}`, empty: true });
    }
    for (let d = 1; d <= daysInMonth; d++) {
        const iso = `${rsViewYear.value}-${pad2(rsViewMonth.value.getMonth() + 1)}-${pad2(d)}`;
        const isOriginal =
            rescheduleTarget.value &&
            rescheduleTarget.value.booking_date === iso;
        cells.push({
            key: iso,
            empty: false,
            day: d,
            iso,
            isToday: iso === todayIso,
            isPast: iso < todayIso,
            isBlocked: isDateFullyBlocked(iso),
            isSelected: rescheduleForm.booking_date === iso,
            isOriginal: !!isOriginal,
        });
    }
    return cells;
});

const rsCanGoPrev = computed(() => {
    const now = new Date(today.getFullYear(), today.getMonth(), 1);
    const cur = new Date(rsViewYear.value, rsViewMonth.value.getMonth(), 1);
    return cur > now;
});
const rsGoPrevMonth = () => {
    if (!rsCanGoPrev.value) return;
    const d = new Date(rsViewYear.value, rsViewMonth.value.getMonth() - 1, 1);
    rsViewMonth.value = d;
    rsViewYear.value = d.getFullYear();
};
const rsGoNextMonth = () => {
    const d = new Date(rsViewYear.value, rsViewMonth.value.getMonth() + 1, 1);
    rsViewMonth.value = d;
    rsViewYear.value = d.getFullYear();
};

const rsSelectDay = (cell) => {
    if (cell.empty || cell.isPast || cell.isBlocked) return;
    rescheduleForm.booking_date = cell.iso;
    rescheduleForm.time_slot = "";
    rescheduleForm.clearErrors("booking_date", "time_slot");
    nextTick(() => {
        document
            .getElementById("rs-time-slot-section")
            ?.scrollIntoView({ behavior: "smooth", block: "center" });
    });
};

const rsDateIsValid = computed(
    () =>
        !!rescheduleForm.booking_date &&
        !isDateFullyBlocked(rescheduleForm.booking_date),
);

const rsCanPickSlot = (slot) =>
    rsDateIsValid.value &&
    isSlotAvailable(rescheduleForm.booking_date, slot) &&
    !isPastSlot(rescheduleForm.booking_date, slot);

/* Slot grouping */
const rsSlotGroups = computed(() => {
    const groups = { Morning: [], Afternoon: [], Evening: [] };
    for (const slot of props.timeSlots) {
        const [time, meridiem] = slot.split(" ");
        const [hStr] = time.split(":");
        let h = parseInt(hStr, 10);
        if (meridiem === "PM" && h !== 12) h += 12;
        if (meridiem === "AM" && h === 12) h = 0;
        if (h < 12) groups.Morning.push(slot);
        else if (h < 17) groups.Afternoon.push(slot);
        else groups.Evening.push(slot);
    }
    return [
        {
            key: "Morning",
            label: "Morning",
            icon: "hgi-sun-01",
            slots: groups.Morning,
        },
        {
            key: "Afternoon",
            label: "Afternoon",
            icon: "hgi-sun-03",
            slots: groups.Afternoon,
        },
        {
            key: "Evening",
            label: "Evening",
            icon: "hgi-moon-02",
            slots: groups.Evening,
        },
    ].filter((g) => g.slots.length > 0);
});

function openRescheduleModal(booking) {
    rescheduleTarget.value = booking;
    rescheduleForm.booking_date = booking.booking_date;
    rescheduleForm.time_slot = booking.time_slot;
    rescheduleForm.reason = "";
    rescheduleForm.notes = "";
    rescheduleForm.clearErrors();

    // Point calendar at the booking's current month
    const d = parseIso(booking.booking_date);
    rsViewMonth.value = new Date(d.getFullYear(), d.getMonth(), 1);
    rsViewYear.value = d.getFullYear();

    showRescheduleModal.value = true;
}
function closeRescheduleModal() {
    showRescheduleModal.value = false;
    rescheduleTarget.value = null;
}

function submitReschedule() {
    if (!rescheduleTarget.value) return;

    // Client guard: same date+slot = no-op
    if (
        rescheduleForm.booking_date === rescheduleTarget.value.booking_date &&
        rescheduleForm.time_slot === rescheduleTarget.value.time_slot
    ) {
        toast.error("Please pick a different date or time.");
        return;
    }

    rescheduleForm.patch(
        route("appointment.web.reschedule", rescheduleTarget.value.id),
        {
            preserveScroll: true,
            onSuccess: () => {
                closeRescheduleModal();
                toast.success("Booking rescheduled.");
            },
            onError: (errors) => {
                Object.values(errors).forEach((e) => toast.error(e));
            },
        },
    );
}

/* ------------------------------------------------------------------ */
/* Helpers                                                             */
/* ------------------------------------------------------------------ */
function actionLabel(a) {
    return a === "cancelled" ? "Cancelled" : "Rescheduled";
}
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
                                v-if="
                                    booking.is_editable ||
                                    booking.is_cancellable ||
                                    booking.is_reschedulable
                                "
                                class="pt-2 border-t space-y-2"
                                style="border-color: #f0e6e0"
                            >
                                <Link
                                    v-if="booking.is_editable"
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

                                <div class="grid grid-cols-2 gap-2">
                                    <button
                                        v-if="booking.is_reschedulable"
                                        type="button"
                                        class="btn btn-sm rounded-md w-full normal-case text-xs font-medium"
                                        style="
                                            background-color: #ffffff;
                                            border: 1px solid #ead9dc;
                                            color: #4a2b2b;
                                        "
                                        @click="openRescheduleModal(booking)"
                                    >
                                        <i
                                            class="hgi hgi-stroke hgi-rounded hgi-calendar-03 mr-1"
                                        ></i>
                                        Reschedule
                                    </button>

                                    <button
                                        v-if="booking.is_cancellable"
                                        type="button"
                                        class="btn btn-sm rounded-md w-full normal-case text-xs font-medium"
                                        style="
                                            background-color: #ffffff;
                                            border: 1px solid #f4d9dd;
                                            color: #a06b76;
                                        "
                                        @click="openCancelModal(booking)"
                                    >
                                        <i
                                            class="hgi hgi-stroke hgi-rounded hgi-cancel-01 mr-1"
                                        ></i>
                                        Cancel
                                    </button>
                                </div>
                            </div>

                            <!-- Actions timeline -->
                            <div
                                v-if="booking.actions && booking.actions.length"
                                class="pt-3 border-t space-y-2"
                                style="border-color: #f0e6e0"
                            >
                                <p
                                    class="text-[10px] uppercase tracking-wider font-medium"
                                    style="color: #a68888"
                                >
                                    History
                                </p>
                                <div
                                    v-for="a in booking.actions"
                                    :key="a.id"
                                    class="rounded-md p-2 text-[11px]"
                                    style="background-color: #fdf0f3"
                                >
                                    <div
                                        class="flex items-center justify-between gap-2"
                                    >
                                        <span
                                            class="font-semibold"
                                            style="color: #7a2f3d"
                                        >
                                            {{ actionLabel(a.action) }}
                                        </span>
                                        <span style="color: #a68888">{{
                                            a.created_at
                                        }}</span>
                                    </div>
                                    <p class="mt-0.5" style="color: #7a5c5c">
                                        <span class="font-medium">Reason:</span>
                                        {{ a.reason }}
                                    </p>
                                    <p
                                        v-if="a.notes"
                                        class="mt-0.5"
                                        style="color: #7a5c5c"
                                    >
                                        <span class="font-medium">Notes:</span>
                                        {{ a.notes }}
                                    </p>
                                    <p
                                        v-if="
                                            a.action === 'rescheduled' && a.meta
                                        "
                                        class="mt-1 text-[10px]"
                                        style="color: #a68888"
                                    >
                                        {{ a.meta.old_date }}
                                        {{ a.meta.old_slot }} →
                                        {{ a.meta.new_date }}
                                        {{ a.meta.new_slot }}
                                    </p>
                                </div>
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

        <!-- CANCEL MODAL -->
        <dialog class="modal" :class="{ 'modal-open': showCancelModal }">
            <div class="modal-box w-11/12 max-w-md p-4 sm:p-6">
                <div class="flex items-center justify-between mb-1">
                    <h3 class="text-sm font-bold">Cancel booking?</h3>
                    <button
                        type="button"
                        class="btn btn-xs btn-circle btn-ghost"
                        @click="closeCancelModal"
                    >
                        ✕
                    </button>
                </div>
                <div class="divider my-1"></div>

                <p class="text-xs" style="color: #7a5c5c">
                    <span class="font-semibold">{{
                        cancelTarget?.reference_no
                    }}</span>
                    — {{ cancelTarget?.service_name }} on
                    {{
                        cancelTarget
                            ? formatDate(cancelTarget.booking_date)
                            : ""
                    }}
                    at {{ cancelTarget?.time_slot }}.
                </p>

                <div class="mt-4 flex flex-col gap-1.5">
                    <label class="text-sm font-medium" style="color: #4a2b2b">
                        Reason <span style="color: #a06b76">*</span>
                    </label>
                    <select
                        v-model="cancelReason"
                        class="select select-bordered w-full rounded-md"
                        style="border-color: #ead9dc"
                    >
                        <option value="" disabled>Select a reason…</option>
                        <option v-for="r in cancelReasons" :key="r" :value="r">
                            {{ r }}
                        </option>
                    </select>
                </div>

                <div class="mt-3 flex flex-col gap-1.5">
                    <label class="text-sm font-medium" style="color: #4a2b2b">
                        Notes (optional)
                    </label>
                    <textarea
                        v-model="cancelNotes"
                        rows="2"
                        placeholder="Anything else we should know?"
                        class="textarea textarea-bordered w-full rounded-md"
                        style="border-color: #ead9dc"
                    ></textarea>
                </div>

                <p
                    class="mt-3 rounded-md border px-3 py-2 text-xs"
                    style="
                        background-color: #fdf0f3;
                        border-color: #f4d9dd;
                        color: #7a2f3d;
                    "
                >
                    <i
                        class="hgi hgi-stroke hgi-rounded hgi-information-circle mr-1"
                    ></i>
                    This cannot be undone. You'll need to make a new booking.
                </p>

                <div class="modal-action mt-4">
                    <button
                        type="button"
                        class="btn btn-xs sm:btn-sm btn-ghost"
                        @click="closeCancelModal"
                    >
                        Keep booking
                    </button>
                    <button
                        type="button"
                        class="btn btn-xs sm:btn-sm btn-error"
                        :disabled="cancelProcessing || !cancelReason"
                        @click="submitCancel"
                    >
                        <span
                            v-if="cancelProcessing"
                            class="loading loading-spinner loading-xs"
                        ></span>
                        Cancel booking
                    </button>
                </div>
            </div>
            <form method="dialog" class="modal-backdrop">
                <button @click="closeCancelModal">close</button>
            </form>
        </dialog>

        <!-- RESCHEDULE MODAL -->
        <dialog class="modal" :class="{ 'modal-open': showRescheduleModal }">
            <div
                class="modal-box w-11/12 max-w-2xl p-4 sm:p-6 max-h-[92vh] overflow-y-auto"
            >
                <div class="flex items-center justify-between mb-1">
                    <h3 class="text-sm font-bold">Reschedule booking</h3>
                    <button
                        type="button"
                        class="btn btn-xs btn-circle btn-ghost"
                        @click="closeRescheduleModal"
                    >
                        ✕
                    </button>
                </div>
                <div class="divider my-1"></div>

                <!-- Original booking info -->
                <div
                    class="rounded-md border p-3 text-xs mb-4"
                    style="
                        background-color: #fdf0f3;
                        border-color: #f4d9dd;
                        color: #7a2f3d;
                    "
                >
                    <p class="font-semibold">
                        {{ rescheduleTarget?.reference_no }}
                    </p>
                    <p class="mt-0.5">
                        {{ rescheduleTarget?.service_name }} — currently on
                        <span class="font-semibold">
                            {{
                                rescheduleTarget
                                    ? formatDate(rescheduleTarget.booking_date)
                                    : ""
                            }}
                        </span>
                        at
                        <span class="font-semibold">{{
                            rescheduleTarget?.time_slot
                        }}</span>
                    </p>
                </div>

                <!-- INTERACTIVE CALENDAR -->
                <div class="flex flex-col gap-2">
                    <div class="flex items-center justify-between">
                        <span
                            class="text-sm font-medium"
                            style="color: #4a2b2b"
                        >
                            New date <span style="color: #a06b76">*</span>
                        </span>
                        <span
                            v-if="rescheduleForm.booking_date"
                            class="text-[10px] sm:text-xs font-medium"
                            style="color: #c9a44c"
                        >
                            {{
                                new Date(
                                    rescheduleForm.booking_date + "T00:00:00",
                                ).toLocaleDateString("en-US", {
                                    month: "short",
                                    day: "numeric",
                                    year: "numeric",
                                })
                            }}
                        </span>
                    </div>

                    <div
                        class="rounded-lg border overflow-hidden"
                        style="border-color: #ead9dc"
                    >
                        <div
                            class="flex items-center justify-between px-2 sm:px-3 py-2 border-b"
                            style="
                                background-color: #fdf0f3;
                                border-color: #f0e6e0;
                            "
                        >
                            <button
                                type="button"
                                class="btn btn-ghost btn-xs btn-circle"
                                :disabled="!rsCanGoPrev"
                                :class="!rsCanGoPrev ? 'opacity-30' : ''"
                                aria-label="Previous month"
                                @click="rsGoPrevMonth"
                            >
                                <i
                                    class="hgi hgi-stroke hgi-rounded hgi-arrow-left-01"
                                ></i>
                            </button>
                            <p class="text-xs sm:text-sm font-semibold">
                                {{ rsMonthLabel }}
                            </p>
                            <button
                                type="button"
                                class="btn btn-ghost btn-xs btn-circle"
                                aria-label="Next month"
                                @click="rsGoNextMonth"
                            >
                                <i
                                    class="hgi hgi-stroke hgi-rounded hgi-arrow-right-01"
                                ></i>
                            </button>
                        </div>

                        <div
                            class="grid grid-cols-7 px-1 sm:px-2 pt-1.5 sm:pt-2 text-[10px] sm:text-xs font-medium text-center"
                            style="color: #a68888"
                        >
                            <div
                                v-for="w in ['S', 'M', 'T', 'W', 'T', 'F', 'S']"
                                :key="w"
                                class="py-1"
                            >
                                <span class="sm:hidden">{{ w }}</span>
                                <span class="hidden sm:inline">
                                    {{
                                        {
                                            S: "Sun",
                                            M: "Mon",
                                            T: "Tue",
                                            W: "Wed",
                                            F: "Fri",
                                        }[w] || w
                                    }}
                                </span>
                            </div>
                        </div>

                        <div
                            class="grid grid-cols-7 gap-0.5 sm:gap-1 p-1 sm:p-2"
                        >
                            <template
                                v-for="cell in rsCalendarDays"
                                :key="cell.key"
                            >
                                <div v-if="cell.empty"></div>
                                <button
                                    v-else
                                    type="button"
                                    class="relative aspect-square rounded text-[11px] sm:text-sm font-medium transition-all flex items-center justify-center"
                                    :style="
                                        cell.isSelected
                                            ? 'background-color: #c9a44c; color: #ffffff;'
                                            : cell.isPast || cell.isBlocked
                                              ? 'background-color: #f7f3f3; color: #c9b9b9; cursor: not-allowed;'
                                              : cell.isOriginal
                                                ? 'background-color: #fdf0f3; color: #7a2f3d; border: 2px dashed #c9a44c;'
                                                : 'background-color: #ffffff; color: #4a2b2b; border: 1px solid #f0e6e0;'
                                    "
                                    :class="[
                                        cell.isToday && !cell.isSelected
                                            ? 'ring-2 ring-offset-1'
                                            : '',
                                        !cell.isPast && !cell.isBlocked
                                            ? 'hover:border-[#c9a44c] hover:shadow-sm'
                                            : '',
                                    ]"
                                    :disabled="cell.isPast || cell.isBlocked"
                                    :title="
                                        cell.isBlocked
                                            ? 'No slots available'
                                            : cell.isPast
                                              ? 'Past date'
                                              : cell.isOriginal
                                                ? 'Current booking date'
                                                : ''
                                    "
                                    @click="rsSelectDay(cell)"
                                >
                                    {{ cell.day }}
                                    <span
                                        v-if="cell.isToday"
                                        class="absolute -bottom-0.5 left-1/2 -translate-x-1/2 w-1 h-1 rounded-full"
                                        :style="
                                            cell.isSelected
                                                ? 'background-color: #ffffff;'
                                                : 'background-color: #c9a44c;'
                                        "
                                    ></span>
                                </button>
                            </template>
                        </div>

                        <!-- Legend -->
                        <div
                            class="flex flex-wrap items-center justify-center gap-x-3 gap-y-1 px-2 sm:px-3 py-1.5 sm:py-2 border-t text-[10px] sm:text-xs"
                            style="
                                background-color: #fdf0f3;
                                border-color: #f0e6e0;
                                color: #7a5c5c;
                            "
                        >
                            <span class="inline-flex items-center gap-1">
                                <span
                                    class="w-2.5 h-2.5 rounded border"
                                    style="
                                        background-color: #ffffff;
                                        border-color: #c9a44c;
                                    "
                                ></span>
                                Available
                            </span>
                            <span class="inline-flex items-center gap-1">
                                <span
                                    class="w-2.5 h-2.5 rounded"
                                    style="background-color: #c9a44c"
                                ></span>
                                Selected
                            </span>
                            <span class="inline-flex items-center gap-1">
                                <span
                                    class="w-2.5 h-2.5 rounded"
                                    style="
                                        background-color: #fdf0f3;
                                        border: 1px dashed #c9a44c;
                                    "
                                ></span>
                                Current booking
                            </span>
                            <span class="inline-flex items-center gap-1">
                                <span
                                    class="w-2.5 h-2.5 rounded"
                                    style="background-color: #f7f3f3"
                                ></span>
                                Unavailable
                            </span>
                        </div>
                    </div>

                    <p
                        v-if="rescheduleForm.errors.booking_date"
                        class="text-error text-xs"
                    >
                        {{ rescheduleForm.errors.booking_date }}
                    </p>
                </div>

                <!-- TIME SLOT PICKER -->
                <div
                    id="rs-time-slot-section"
                    class="flex flex-col gap-2 mt-4 scroll-mt-20"
                >
                    <div class="flex items-center justify-between">
                        <span
                            class="text-sm font-medium"
                            style="color: #4a2b2b"
                        >
                            New time <span style="color: #a06b76">*</span>
                        </span>
                        <span
                            v-if="!rescheduleForm.booking_date"
                            class="text-[10px] sm:text-xs"
                            style="color: #a68888"
                        >
                            Pick a date first
                        </span>
                    </div>

                    <div
                        v-if="!rescheduleForm.booking_date"
                        class="rounded-md border border-dashed flex items-center gap-2 px-3 py-3 text-xs"
                        style="border-color: #ead9dc; color: #a68888"
                    >
                        <i
                            class="hgi hgi-stroke hgi-rounded hgi-calendar-03"
                        ></i>
                        <span>Select a date above to see available times.</span>
                    </div>

                    <div v-else class="space-y-2 sm:space-y-3">
                        <div
                            v-for="group in rsSlotGroups"
                            :key="group.key"
                            class="rounded-md border p-2.5 sm:p-3"
                            style="border-color: #f0e6e0"
                        >
                            <div class="flex items-center gap-2 mb-1.5 sm:mb-2">
                                <i
                                    :class="`hgi hgi-stroke hgi-rounded hgi-${group.icon} text-xs sm:text-sm`"
                                    style="color: #c9a44c"
                                ></i>
                                <span
                                    class="text-[10px] sm:text-xs font-semibold uppercase tracking-wider"
                                    style="color: #7a5c5c"
                                >
                                    {{ group.label }}
                                </span>
                            </div>
                            <div
                                class="grid grid-cols-3 sm:grid-cols-4 gap-1 sm:gap-1.5"
                            >
                                <button
                                    v-for="slot in group.slots"
                                    :key="slot"
                                    type="button"
                                    class="btn btn-xs rounded-md justify-center font-medium"
                                    :class="[
                                        !rsCanPickSlot(slot)
                                            ? 'btn-disabled opacity-40'
                                            : '',
                                        isPastSlot(
                                            rescheduleForm.booking_date,
                                            slot,
                                        )
                                            ? 'line-through'
                                            : '',
                                    ]"
                                    :style="
                                        rescheduleForm.time_slot === slot &&
                                        rsCanPickSlot(slot)
                                            ? 'background-color: #c9a44c; color: #ffffff; border: none;'
                                            : 'background-color: #ffffff; color: #4a2b2b; border: 1px solid #ead9dc;'
                                    "
                                    :disabled="!rsCanPickSlot(slot)"
                                    :title="
                                        isPastSlot(
                                            rescheduleForm.booking_date,
                                            slot,
                                        )
                                            ? 'This time slot has already passed'
                                            : !isSlotAvailable(
                                                    rescheduleForm.booking_date,
                                                    slot,
                                                )
                                              ? 'This time slot is fully booked or blocked'
                                              : ''
                                    "
                                    @click="rescheduleForm.time_slot = slot"
                                >
                                    {{ slot }}
                                </button>
                            </div>
                        </div>
                    </div>

                    <p
                        v-if="rescheduleForm.errors.time_slot"
                        class="text-error text-xs"
                    >
                        {{ rescheduleForm.errors.time_slot }}
                    </p>
                </div>

                <!-- REASON -->
                <div class="mt-4 flex flex-col gap-1.5">
                    <label class="text-sm font-medium" style="color: #4a2b2b">
                        Reason <span style="color: #a06b76">*</span>
                    </label>
                    <select
                        v-model="rescheduleForm.reason"
                        class="select select-bordered w-full rounded-md"
                        style="border-color: #ead9dc"
                        :class="{
                            'select-error': rescheduleForm.errors.reason,
                        }"
                    >
                        <option value="" disabled>Select a reason…</option>
                        <option
                            v-for="r in rescheduleReasons"
                            :key="r"
                            :value="r"
                        >
                            {{ r }}
                        </option>
                    </select>
                    <p
                        v-if="rescheduleForm.errors.reason"
                        class="text-error text-xs"
                    >
                        {{ rescheduleForm.errors.reason }}
                    </p>
                </div>

                <!-- NOTES -->
                <div class="mt-3 flex flex-col gap-1.5">
                    <label class="text-sm font-medium" style="color: #4a2b2b">
                        Notes (optional)
                    </label>
                    <textarea
                        v-model="rescheduleForm.notes"
                        rows="2"
                        placeholder="Anything else we should know?"
                        class="textarea textarea-bordered w-full rounded-md"
                        style="border-color: #ead9dc"
                    ></textarea>
                </div>

                <p
                    class="mt-3 rounded-md border px-3 py-2 text-xs"
                    style="
                        background-color: #fdf0f3;
                        border-color: #f4d9dd;
                        color: #7a2f3d;
                    "
                >
                    <i
                        class="hgi hgi-stroke hgi-rounded hgi-information-circle mr-1"
                    ></i>
                    You can reschedule again later as long as the booking stays
                    pending or confirmed.
                </p>

                <div class="modal-action mt-4">
                    <button
                        type="button"
                        class="btn btn-xs sm:btn-sm btn-ghost"
                        @click="closeRescheduleModal"
                    >
                        Cancel
                    </button>
                    <button
                        type="button"
                        class="btn btn-xs sm:btn-sm"
                        style="
                            background-color: #c9a44c;
                            color: #ffffff;
                            border: none;
                        "
                        :disabled="
                            rescheduleForm.processing ||
                            !rescheduleForm.booking_date ||
                            !rescheduleForm.time_slot ||
                            !rescheduleForm.reason
                        "
                        @click="submitReschedule"
                    >
                        <span
                            v-if="rescheduleForm.processing"
                            class="loading loading-spinner loading-xs"
                        ></span>
                        Confirm reschedule
                    </button>
                </div>
            </div>
            <form method="dialog" class="modal-backdrop">
                <button @click="closeRescheduleModal">close</button>
            </form>
        </dialog>
    </div>
</template>
