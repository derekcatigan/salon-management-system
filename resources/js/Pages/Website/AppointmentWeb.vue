<!-- resources\js\Pages\Website\AppointmentWeb.vue -->
<script setup>
import { ref, computed, watch, onMounted, nextTick } from "vue";
import { Head, router, useForm, usePage } from "@inertiajs/vue3";
import WebLayout from "@/Layouts/WebLayout.vue";
import PromoBanner from "@/Components/PromoBanner.vue";

defineOptions({ layout: WebLayout });

const props = defineProps({
    services: { type: Array, default: () => [] },
    categories: { type: Array, default: () => [] },
    timeSlots: { type: Array, default: () => [] },
    availability: { type: Object, default: () => ({}) },
    isAuthenticated: { type: Boolean, default: false },
    slotMeta: { type: Object, default: () => ({}) },
    defaults: {
        type: Object,
        default: () => ({ full_name: "", phone: "", email: "" }),
    },
    editing: { type: Object, default: null },
    promos: { type: Array, default: () => [] },
});

const page = usePage();
const isEditing = computed(() => !!props.editing);

const form = useForm({
    service_ids: props.editing?.service_ids ?? [],
    full_name: props.editing?.full_name ?? props.defaults.full_name,
    phone: props.editing?.phone ?? props.defaults.phone,
    email: props.editing?.email ?? props.defaults.email,
    booking_date: props.editing?.booking_date ?? "",
    time_slot: props.editing?.time_slot ?? "",
    notes: props.editing?.notes ?? "",
});

const hasPrefilledProfile = computed(
    () =>
        props.isAuthenticated &&
        (props.defaults.full_name || props.defaults.phone),
);
const editingDetails = ref(isEditing.value || !hasPrefilledProfile.value);
const activeCategory = ref("all");
const searchQuery = ref("");

const showSuccess = ref(false);
const successMessage = ref("");

watch(
    () => page.props.flash?.success,
    (val) => {
        if (val) {
            successMessage.value = val;
            showSuccess.value = true;
            setTimeout(() => (showSuccess.value = false), 6000);
        }
    },
    { immediate: true },
);

const selectedServices = computed(() =>
    props.services.filter((s) => form.service_ids.includes(s.id)),
);

const totalPrice = computed(() =>
    selectedServices.value.reduce(
        (sum, s) => sum + (s.discounted_price ?? s.price),
        0,
    ),
);
const totalDuration = computed(() =>
    selectedServices.value.reduce((sum, s) => sum + s.duration, 0),
);

const filteredServices = computed(() =>
    props.services.filter((s) => {
        const mc =
            activeCategory.value === "all" ||
            s.category === activeCategory.value;
        const ms =
            !searchQuery.value ||
            s.name.toLowerCase().includes(searchQuery.value.toLowerCase());
        return mc && ms;
    }),
);

const formatPrice = (v) =>
    new Intl.NumberFormat("en-PH", {
        style: "currency",
        currency: "PHP",
        minimumFractionDigits: 0,
    }).format(v);

/* Date helpers */
const today = new Date();
today.setHours(0, 0, 0, 0);
const toIso = (d) => {
    const y = d.getFullYear();
    const m = String(d.getMonth() + 1).padStart(2, "0");
    const day = String(d.getDate()).padStart(2, "0");
    return `${y}-${m}-${day}`;
};
const todayIso = toIso(today);
const pad2 = (n) => String(n).padStart(2, "0");
const parseIso = (iso) => {
    const [y, m, d] = iso.split("-").map(Number);
    return new Date(y, m - 1, d);
};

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

/* Calendar */
const initialMonth = () => {
    if (form.booking_date) {
        const d = parseIso(form.booking_date);
        return new Date(d.getFullYear(), d.getMonth(), 1);
    }
    return new Date(today.getFullYear(), today.getMonth(), 1);
};
const viewMonth = ref(initialMonth());
const viewYear = ref(viewMonth.value.getFullYear());
const monthLabel = computed(() =>
    viewMonth.value.toLocaleDateString("en-US", {
        month: "long",
        year: "numeric",
    }),
);
const calendarDays = computed(() => {
    const first = new Date(viewYear.value, viewMonth.value.getMonth(), 1);
    const startWeekday = first.getDay();
    const daysInMonth = new Date(
        viewYear.value,
        viewMonth.value.getMonth() + 1,
        0,
    ).getDate();
    const cells = [];
    for (let i = 0; i < startWeekday; i++)
        cells.push({ key: `empty-${i}`, empty: true });
    for (let d = 1; d <= daysInMonth; d++) {
        const iso = `${viewYear.value}-${pad2(viewMonth.value.getMonth() + 1)}-${pad2(d)}`;
        cells.push({
            key: iso,
            empty: false,
            day: d,
            iso,
            isToday: iso === todayIso,
            isPast: iso < todayIso,
            isBlocked: isDateFullyBlocked(iso),
            isSelected: form.booking_date === iso,
        });
    }
    return cells;
});
const canGoPrev = computed(() => {
    const now = new Date(today.getFullYear(), today.getMonth(), 1);
    const cur = new Date(viewYear.value, viewMonth.value.getMonth(), 1);
    return cur > now;
});
const goPrevMonth = () => {
    if (!canGoPrev.value) return;
    const d = new Date(viewYear.value, viewMonth.value.getMonth() - 1, 1);
    viewMonth.value = d;
    viewYear.value = d.getFullYear();
};
const goNextMonth = () => {
    const d = new Date(viewYear.value, viewMonth.value.getMonth() + 1, 1);
    viewMonth.value = d;
    viewYear.value = d.getFullYear();
};
const selectDay = (cell) => {
    if (cell.empty || cell.isPast || cell.isBlocked) return;
    form.booking_date = cell.iso;
    form.time_slot = "";
    nextTick(() => {
        document
            .getElementById("time-slot-section")
            ?.scrollIntoView({ behavior: "smooth", block: "center" });
    });
};

watch(
    () => form.booking_date,
    (d) => {
        if (!d) return;
        if (form.time_slot && !isSlotAvailable(d, form.time_slot))
            form.time_slot = "";
        if (form.time_slot && isPastSlot(d, form.time_slot))
            form.time_slot = "";
    },
);

const dateIsValid = computed(
    () => !!form.booking_date && !isDateFullyBlocked(form.booking_date),
);
const canPickSlot = (slot) =>
    dateIsValid.value &&
    isSlotAvailable(form.booking_date, slot) &&
    !isPastSlot(form.booking_date, slot);

/* Slot grouping */
const slotGroups = computed(() => {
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

/* Actions */
const scrollTo = (id) =>
    document
        .getElementById(id)
        ?.scrollIntoView({ behavior: "smooth", block: "start" });

const toggleService = (service) => {
    if (!service.is_active) return;
    const idx = form.service_ids.indexOf(service.id);
    if (idx >= 0) form.service_ids.splice(idx, 1);
    else form.service_ids.push(service.id);
};

const isSelected = (id) => form.service_ids.includes(id);

const clearSelection = () => {
    form.service_ids = [];
};

const confirmBooking = () => {
    if (!props.isAuthenticated) {
        router.visit(route("auth.web.index"));
        return;
    }

    if (isEditing.value) {
        form.patch(route("appointment.web.update", props.editing.id), {
            preserveScroll: true,
        });
        return;
    }

    form.post(route("appointment.web.store"), {
        preserveScroll: true,
        onSuccess: () => {
            form.reset("service_ids", "booking_date", "time_slot", "notes");
        },
    });
};

onMounted(() => {
    if (form.booking_date) {
        const d = parseIso(form.booking_date);
        viewMonth.value = new Date(d.getFullYear(), d.getMonth(), 1);
        viewYear.value = d.getFullYear();
    }
});
</script>

<template>
    <Head :title="isEditing ? 'Edit Appointment' : 'Book an Appointment'" />
    <PromoBanner :promos="props.promos" />

    <div
        class="overflow-x-hidden pb-24 lg:pb-0"
        style="background-color: #ffffff; color: #4a2b2b"
    >
        <!-- SUCCESS ALERT -->
        <Transition
            enter-active-class="transition duration-200 ease-out"
            enter-from-class="opacity-0 -translate-y-1"
            enter-to-class="opacity-100 translate-y-0"
            leave-active-class="transition duration-150 ease-in"
            leave-from-class="opacity-100"
            leave-to-class="opacity-0"
        >
            <div
                v-if="showSuccess"
                class="fixed top-20 left-1/2 -translate-x-1/2 z-60 w-[calc(100%-2rem)] max-w-md"
            >
                <div
                    class="rounded-lg shadow-lg border flex items-start gap-3 p-4"
                    style="
                        background-color: #ffffff;
                        border-color: #f4d9dd;
                        color: #7a2f3d;
                    "
                    role="alert"
                >
                    <i
                        class="hgi hgi-stroke hgi-rounded hgi-checkmark-circle-02 text-xl shrink-0"
                        style="color: #c9a44c"
                    ></i>
                    <div class="flex-1 min-w-0">
                        <p class="font-semibold leading-tight text-sm">
                            {{
                                isEditing
                                    ? "Booking updated"
                                    : "Booking confirmed"
                            }}
                        </p>
                        <p class="text-xs mt-0.5 opacity-80 wrap-break-word">
                            {{ successMessage }}
                        </p>
                    </div>
                    <button
                        type="button"
                        class="btn btn-ghost btn-xs btn-circle"
                        aria-label="Close"
                        @click="showSuccess = false"
                    >
                        <i class="hgi hgi-stroke hgi-rounded hgi-cancel-01"></i>
                    </button>
                </div>
            </div>
        </Transition>

        <!-- HERO -->
        <section class="pt-16 sm:pt-20 pb-6 sm:pb-10">
            <div class="container mx-auto px-4 sm:px-6 lg:px-10">
                <div class="max-w-2xl">
                    <p
                        class="text-[10px] sm:text-xs uppercase tracking-[0.2em] font-medium mb-2 sm:mb-3"
                        style="color: #a68888"
                    >
                        {{
                            isEditing
                                ? `Editing ${editing.reference_no}`
                                : "Reservations"
                        }}
                    </p>
                    <h1
                        class="text-2xl sm:text-4xl lg:text-5xl font-bold tracking-tight leading-tight"
                    >
                        {{
                            isEditing
                                ? "Edit your appointment."
                                : "Book an appointment."
                        }}
                    </h1>
                    <p
                        class="mt-2 sm:mt-3 max-w-xl text-sm sm:text-base leading-relaxed"
                        style="color: #7a5c5c"
                    >
                        {{
                            isEditing
                                ? "Add or remove services, or change the date and time."
                                : "Pick one or more services, choose a date and time, and we'll handle the rest."
                        }}
                    </p>

                    <div
                        v-if="isEditing"
                        class="mt-4 sm:mt-5 inline-flex items-center gap-2 rounded-md border px-3 py-2 text-xs sm:text-sm"
                        style="
                            background-color: #fdf0f3;
                            border-color: #f4d9dd;
                            color: #7a2f3d;
                        "
                    >
                        <i
                            class="hgi hgi-stroke hgi-rounded hgi-information-circle"
                        ></i>
                        <span
                            >You're editing a pending booking. Changes apply
                            immediately on save.</span
                        >
                    </div>

                    <div
                        v-if="!props.isAuthenticated"
                        class="mt-4 sm:mt-5 inline-flex items-center gap-2 rounded-md border px-3 py-2 text-xs sm:text-sm"
                        style="
                            background-color: #fdf0f3;
                            border-color: #f4d9dd;
                            color: #7a2f3d;
                        "
                    >
                        <i
                            class="hgi hgi-stroke hgi-rounded hgi-information-circle"
                        ></i>
                        <span>
                            Please
                            <a
                                href="/mi-bella-la-vida/login"
                                class="font-semibold underline"
                                >sign in</a
                            >
                            to complete your booking.
                        </span>
                    </div>
                </div>
            </div>
        </section>

        <!-- MAIN GRID -->
        <section class="pb-12 sm:pb-20">
            <div
                class="container mx-auto px-4 sm:px-6 lg:px-10 grid grid-cols-1 lg:grid-cols-12 gap-6 lg:gap-8"
            >
                <!-- BOOKING FORM (order 1 on mobile, 2 on lg) -->
                <div class="lg:col-span-5 xl:col-span-4 order-1 lg:order-2">
                    <div class="lg:sticky lg:top-24">
                        <div
                            id="booking-form"
                            class="rounded-lg border overflow-hidden scroll-mt-20"
                            style="border-color: #f0e6e0"
                        >
                            <!-- Selection header -->
                            <div
                                class="p-4 sm:p-6 border-b"
                                :style="{
                                    backgroundColor: selectedServices.length
                                        ? '#fdf0f3'
                                        : '#ffffff',
                                    borderColor: '#f0e6e0',
                                }"
                            >
                                <div
                                    class="flex items-start justify-between gap-3"
                                >
                                    <div class="min-w-0 flex-1">
                                        <p
                                            class="text-[10px] sm:text-xs uppercase tracking-wider font-medium"
                                            style="color: #a68888"
                                        >
                                            {{
                                                selectedServices.length
                                                    ? `${selectedServices.length} service(s) selected`
                                                    : "No service yet"
                                            }}
                                        </p>

                                        <!-- Selection summary -->
                                        <div
                                            v-if="selectedServices.length"
                                            class="mt-2 space-y-1.5"
                                        >
                                            <div
                                                v-for="s in selectedServices"
                                                :key="s.id"
                                                class="flex items-center justify-between gap-2 text-xs sm:text-sm"
                                            >
                                                <span class="truncate">{{
                                                    s.name
                                                }}</span>
                                                <div
                                                    class="flex items-center gap-2 shrink-0"
                                                >
                                                    <template
                                                        v-if="
                                                            s.discount_amount >
                                                            0
                                                        "
                                                    >
                                                        <span
                                                            class="line-through text-[10px]"
                                                            style="
                                                                color: #a68888;
                                                            "
                                                        >
                                                            {{
                                                                formatPrice(
                                                                    s.price,
                                                                )
                                                            }}
                                                        </span>
                                                        <span
                                                            class="font-medium"
                                                            style="
                                                                color: #7a2f3d;
                                                            "
                                                        >
                                                            {{
                                                                formatPrice(
                                                                    s.discounted_price,
                                                                )
                                                            }}
                                                        </span>
                                                    </template>
                                                    <span
                                                        v-else
                                                        class="font-medium"
                                                    >
                                                        {{
                                                            formatPrice(s.price)
                                                        }}
                                                    </span>
                                                    <button
                                                        type="button"
                                                        class="btn btn-ghost btn-xs btn-circle"
                                                        @click="
                                                            toggleService(s)
                                                        "
                                                    >
                                                        <i
                                                            class="hgi hgi-stroke hgi-rounded hgi-cancel-01"
                                                        ></i>
                                                    </button>
                                                </div>
                                            </div>
                                            <div
                                                class="pt-2 mt-2 border-t flex items-center justify-between text-xs sm:text-sm"
                                                style="border-color: #f4d9dd"
                                            >
                                                <span class="font-semibold"
                                                    >Total</span
                                                >
                                                <span
                                                    class="font-semibold"
                                                    style="color: #7a2f3d"
                                                >
                                                    {{
                                                        formatPrice(totalPrice)
                                                    }}
                                                    · {{ totalDuration }} min
                                                </span>
                                            </div>
                                        </div>
                                        <p
                                            v-else
                                            class="text-xs sm:text-sm mt-1"
                                            style="color: #a68888"
                                        >
                                            Pick one or more from the list
                                            below.
                                        </p>

                                        <button
                                            v-if="!selectedServices.length"
                                            type="button"
                                            class="lg:hidden mt-3 btn btn-xs rounded-md normal-case font-medium"
                                            style="
                                                background-color: #c9a44c;
                                                color: #ffffff;
                                                border: none;
                                            "
                                            @click="scrollTo('service-list')"
                                        >
                                            <i
                                                class="hgi hgi-stroke hgi-rounded hgi-arrow-down-01"
                                            ></i>
                                            Browse services
                                        </button>

                                        <div
                                            v-if="form.errors.service_ids"
                                            class="mt-3 rounded-md border px-3 py-2 text-xs"
                                            style="
                                                background-color: #fdf0f3;
                                                border-color: #f4d9dd;
                                                color: #7a2f3d;
                                            "
                                            role="alert"
                                        >
                                            <div class="flex items-start gap-2">
                                                <i
                                                    class="hgi hgi-stroke hgi-rounded hgi-information-circle text-sm mt-0.5 shrink-0"
                                                    style="color: #c9a44c"
                                                ></i>
                                                <span>{{
                                                    form.errors.service_ids
                                                }}</span>
                                            </div>
                                        </div>
                                    </div>
                                    <button
                                        v-if="selectedServices.length"
                                        type="button"
                                        class="btn btn-ghost btn-xs btn-circle"
                                        title="Clear all"
                                        @click="clearSelection"
                                    >
                                        <i
                                            class="hgi hgi-stroke hgi-rounded hgi-trash-01"
                                        ></i>
                                    </button>
                                </div>
                            </div>

                            <form
                                class="p-4 sm:p-6 space-y-4 sm:space-y-5"
                                @submit.prevent="confirmBooking"
                            >
                                <!-- Profile -->
                                <div
                                    v-if="
                                        hasPrefilledProfile && !editingDetails
                                    "
                                    class="rounded-md border p-3 sm:p-4 space-y-2"
                                    style="
                                        background-color: #fdf0f3;
                                        border-color: #f4d9dd;
                                    "
                                >
                                    <div
                                        class="flex items-start justify-between gap-3"
                                    >
                                        <div class="min-w-0">
                                            <p
                                                class="text-[10px] sm:text-xs uppercase tracking-wider font-medium"
                                                style="color: #a06b76"
                                            >
                                                Booking as
                                            </p>
                                            <p
                                                class="font-semibold text-sm truncate mt-1"
                                            >
                                                {{ form.full_name || "—" }}
                                            </p>
                                            <p
                                                class="text-xs sm:text-sm truncate"
                                                style="color: #7a5c5c"
                                            >
                                                {{ form.phone || form.email }}
                                            </p>
                                        </div>
                                        <button
                                            type="button"
                                            class="btn btn-ghost btn-xs rounded-md shrink-0"
                                            @click="editingDetails = true"
                                        >
                                            Edit
                                        </button>
                                    </div>
                                </div>

                                <div v-else class="space-y-4 sm:space-y-5">
                                    <div class="flex flex-col gap-1.5">
                                        <label
                                            for="full_name"
                                            class="text-sm font-medium"
                                            style="color: #4a2b2b"
                                            >Full name</label
                                        >
                                        <input
                                            id="full_name"
                                            v-model="form.full_name"
                                            type="text"
                                            placeholder="Jane Doe"
                                            class="input input-bordered input-sm sm:input-md w-full rounded-md"
                                            style="border-color: #ead9dc"
                                            :class="{
                                                'input-error':
                                                    form.errors.full_name,
                                            }"
                                        />
                                        <p
                                            v-if="form.errors.full_name"
                                            class="text-error text-xs"
                                        >
                                            {{ form.errors.full_name }}
                                        </p>
                                    </div>
                                    <div class="flex flex-col gap-1.5">
                                        <label
                                            for="phone"
                                            class="text-sm font-medium"
                                            style="color: #4a2b2b"
                                            >Phone number</label
                                        >
                                        <input
                                            id="phone"
                                            v-model="form.phone"
                                            type="tel"
                                            placeholder="+63 912 345 6789"
                                            class="input input-bordered input-sm sm:input-md w-full rounded-md"
                                            style="border-color: #ead9dc"
                                            :class="{
                                                'input-error':
                                                    form.errors.phone,
                                            }"
                                        />
                                        <p
                                            v-if="form.errors.phone"
                                            class="text-error text-xs"
                                        >
                                            {{ form.errors.phone }}
                                        </p>
                                    </div>
                                    <div class="flex flex-col gap-1.5">
                                        <label
                                            for="email"
                                            class="text-sm font-medium"
                                            style="color: #4a2b2b"
                                            >Email (optional)</label
                                        >
                                        <input
                                            id="email"
                                            v-model="form.email"
                                            type="email"
                                            placeholder="you@example.com"
                                            class="input input-bordered input-sm sm:input-md w-full rounded-md"
                                            style="border-color: #ead9dc"
                                            :class="{
                                                'input-error':
                                                    form.errors.email,
                                            }"
                                        />
                                        <p
                                            v-if="form.errors.email"
                                            class="text-error text-xs"
                                        >
                                            {{ form.errors.email }}
                                        </p>
                                    </div>
                                    <button
                                        v-if="hasPrefilledProfile"
                                        type="button"
                                        class="btn btn-ghost btn-xs self-start"
                                        @click="editingDetails = false"
                                    >
                                        Use my account details
                                    </button>
                                </div>

                                <!-- Calendar -->
                                <div class="flex flex-col gap-2">
                                    <div
                                        class="flex items-center justify-between"
                                    >
                                        <span
                                            class="text-sm font-medium"
                                            style="color: #4a2b2b"
                                            >Preferred date</span
                                        >
                                        <span
                                            v-if="form.booking_date"
                                            class="text-[10px] sm:text-xs font-medium"
                                            style="color: #c9a44c"
                                        >
                                            {{
                                                new Date(
                                                    form.booking_date +
                                                        "T00:00:00",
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
                                                :disabled="!canGoPrev"
                                                :class="
                                                    !canGoPrev
                                                        ? 'opacity-30'
                                                        : ''
                                                "
                                                aria-label="Previous month"
                                                @click="goPrevMonth"
                                            >
                                                <i
                                                    class="hgi hgi-stroke hgi-rounded hgi-arrow-left-01"
                                                ></i>
                                            </button>
                                            <p
                                                class="text-xs sm:text-sm font-semibold"
                                            >
                                                {{ monthLabel }}
                                            </p>
                                            <button
                                                type="button"
                                                class="btn btn-ghost btn-xs btn-circle"
                                                aria-label="Next month"
                                                @click="goNextMonth"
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
                                                v-for="w in [
                                                    'S',
                                                    'M',
                                                    'T',
                                                    'W',
                                                    'T',
                                                    'F',
                                                    'S',
                                                ]"
                                                :key="w"
                                                class="py-1"
                                            >
                                                <span class="sm:hidden">{{
                                                    w
                                                }}</span>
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
                                                v-for="cell in calendarDays"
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
                                                            : cell.isPast ||
                                                                cell.isBlocked
                                                              ? 'background-color: #f7f3f3; color: #c9b9b9; cursor: not-allowed;'
                                                              : 'background-color: #ffffff; color: #4a2b2b; border: 1px solid #f0e6e0;'
                                                    "
                                                    :class="[
                                                        cell.isToday &&
                                                        !cell.isSelected
                                                            ? 'ring-2 ring-offset-1'
                                                            : '',
                                                        !cell.isPast &&
                                                        !cell.isBlocked
                                                            ? 'hover:border-[#c9a44c] hover:shadow-sm'
                                                            : '',
                                                    ]"
                                                    :disabled="
                                                        cell.isPast ||
                                                        cell.isBlocked
                                                    "
                                                    :title="
                                                        cell.isBlocked
                                                            ? 'No slots available'
                                                            : cell.isPast
                                                              ? 'Past date'
                                                              : ''
                                                    "
                                                    @click="selectDay(cell)"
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

                                        <div
                                            class="flex flex-wrap items-center justify-center gap-x-3 sm:gap-x-4 gap-y-1 px-2 sm:px-3 py-1.5 sm:py-2 border-t text-[10px] sm:text-xs"
                                            style="
                                                background-color: #fdf0f3;
                                                border-color: #f0e6e0;
                                                color: #7a5c5c;
                                            "
                                        >
                                            <span
                                                class="inline-flex items-center gap-1"
                                            >
                                                <span
                                                    class="w-2.5 h-2.5 rounded border"
                                                    style="
                                                        background-color: #ffffff;
                                                        border-color: #c9a44c;
                                                    "
                                                ></span>
                                                Available
                                            </span>
                                            <span
                                                class="inline-flex items-center gap-1"
                                            >
                                                <span
                                                    class="w-2.5 h-2.5 rounded"
                                                    style="
                                                        background-color: #c9a44c;
                                                    "
                                                ></span>
                                                Selected
                                            </span>
                                            <span
                                                class="inline-flex items-center gap-1"
                                            >
                                                <span
                                                    class="w-2.5 h-2.5 rounded"
                                                    style="
                                                        background-color: #f7f3f3;
                                                    "
                                                ></span>
                                                Unavailable
                                            </span>
                                        </div>
                                    </div>

                                    <div
                                        v-if="form.errors.booking_date"
                                        class="rounded-md border px-3 py-2 text-xs"
                                        style="
                                            background-color: #fdf0f3;
                                            border-color: #f4d9dd;
                                            color: #7a2f3d;
                                        "
                                        role="alert"
                                    >
                                        <div class="flex items-start gap-2">
                                            <i
                                                class="hgi hgi-stroke hgi-rounded hgi-information-circle text-sm mt-0.5 shrink-0"
                                                style="color: #c9a44c"
                                            ></i>
                                            <span>{{
                                                form.errors.booking_date
                                            }}</span>
                                        </div>
                                    </div>
                                </div>

                                <!-- Time slots -->
                                <div
                                    id="time-slot-section"
                                    class="flex flex-col gap-2 scroll-mt-20"
                                >
                                    <div
                                        class="flex items-center justify-between"
                                    >
                                        <span
                                            class="text-sm font-medium"
                                            style="color: #4a2b2b"
                                            >Preferred time</span
                                        >
                                        <span
                                            v-if="!form.booking_date"
                                            class="text-[10px] sm:text-xs"
                                            style="color: #a68888"
                                        >
                                            Pick a date first
                                        </span>
                                    </div>

                                    <div
                                        v-if="!form.booking_date"
                                        class="rounded-md border border-dashed flex items-center gap-2 px-3 py-3 text-xs"
                                        style="
                                            border-color: #ead9dc;
                                            color: #a68888;
                                        "
                                    >
                                        <i
                                            class="hgi hgi-stroke hgi-rounded hgi-calendar-03"
                                        ></i>
                                        <span
                                            >Select a date above to see
                                            available times.</span
                                        >
                                    </div>

                                    <div v-else class="space-y-2 sm:space-y-3">
                                        <div
                                            v-for="group in slotGroups"
                                            :key="group.key"
                                            class="rounded-md border p-2.5 sm:p-3"
                                            style="border-color: #f0e6e0"
                                        >
                                            <div
                                                class="flex items-center gap-2 mb-1.5 sm:mb-2"
                                            >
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
                                                        !canPickSlot(slot)
                                                            ? 'btn-disabled opacity-40'
                                                            : '',
                                                        isPastSlot(
                                                            form.booking_date,
                                                            slot,
                                                        )
                                                            ? 'line-through'
                                                            : '',
                                                    ]"
                                                    :style="
                                                        form.time_slot ===
                                                            slot &&
                                                        canPickSlot(slot)
                                                            ? 'background-color: #c9a44c; color: #ffffff; border: none;'
                                                            : 'background-color: #ffffff; color: #4a2b2b; border: 1px solid #ead9dc;'
                                                    "
                                                    :disabled="
                                                        !canPickSlot(slot)
                                                    "
                                                    :title="
                                                        isPastSlot(
                                                            form.booking_date,
                                                            slot,
                                                        )
                                                            ? 'This time slot has already passed'
                                                            : !isSlotAvailable(
                                                                    form.booking_date,
                                                                    slot,
                                                                )
                                                              ? 'This time slot is fully booked or blocked'
                                                              : ''
                                                    "
                                                    @click="
                                                        form.time_slot = slot
                                                    "
                                                >
                                                    {{ slot }}
                                                </button>
                                            </div>
                                        </div>
                                    </div>

                                    <div
                                        v-if="form.errors.time_slot"
                                        class="rounded-md border px-3 py-2 text-xs"
                                        style="
                                            background-color: #fdf0f3;
                                            border-color: #f4d9dd;
                                            color: #7a2f3d;
                                        "
                                        role="alert"
                                    >
                                        <div class="flex items-start gap-2">
                                            <i
                                                class="hgi hgi-stroke hgi-rounded hgi-information-circle text-sm mt-0.5 shrink-0"
                                                style="color: #c9a44c"
                                            ></i>
                                            <span>{{
                                                form.errors.time_slot
                                            }}</span>
                                        </div>
                                    </div>
                                </div>

                                <!-- Notes -->
                                <div class="flex flex-col gap-1.5">
                                    <label
                                        for="notes"
                                        class="text-sm font-medium"
                                        style="color: #4a2b2b"
                                        >Notes (optional)</label
                                    >
                                    <textarea
                                        id="notes"
                                        v-model="form.notes"
                                        rows="2"
                                        placeholder="Any preferences or special requests?"
                                        class="textarea textarea-bordered textarea-sm sm:textarea-md w-full rounded-md"
                                        style="border-color: #ead9dc"
                                    ></textarea>
                                    <p
                                        v-if="form.errors.notes"
                                        class="text-error text-xs"
                                    >
                                        {{ form.errors.notes }}
                                    </p>
                                </div>

                                <!-- Submit -->
                                <div class="pt-1">
                                    <button
                                        type="submit"
                                        class="btn rounded-md w-full h-10 sm:h-11 normal-case text-sm font-medium border-0"
                                        style="
                                            background-color: #c9a44c;
                                            color: #ffffff;
                                        "
                                        :disabled="
                                            form.processing ||
                                            !selectedServices.length ||
                                            !form.booking_date ||
                                            !form.time_slot
                                        "
                                    >
                                        <span
                                            v-if="form.processing"
                                            class="loading loading-spinner loading-sm"
                                        ></span>
                                        <template v-else>{{
                                            isEditing
                                                ? "Save changes"
                                                : "Confirm booking"
                                        }}</template>
                                    </button>
                                    <p
                                        class="text-[10px] sm:text-xs text-center mt-2"
                                        style="color: #a68888"
                                    >
                                        {{
                                            isEditing
                                                ? "Your changes will be saved to the existing booking."
                                                : "You'll receive a confirmation shortly after submitting."
                                        }}
                                    </p>
                                </div>
                            </form>
                        </div>

                        <details
                            class="mt-3 lg:mt-4 rounded-lg border p-3 sm:p-4 group"
                            style="
                                background-color: #fdf0f3;
                                border-color: #f4d9dd;
                            "
                        >
                            <summary
                                class="flex items-center gap-3 cursor-pointer list-none font-semibold text-sm"
                            >
                                <div
                                    class="rounded-full p-1.5 sm:p-2 shrink-0"
                                    style="background-color: #f9d9e0"
                                >
                                    <i
                                        class="hgi hgi-stroke hgi-rounded hgi-customer-support text-sm"
                                        style="color: #7a2f3d"
                                    ></i>
                                </div>
                                <span>Need help booking?</span>
                                <i
                                    class="hgi hgi-stroke hgi-rounded hgi-arrow-down-01 ml-auto group-open:rotate-180 transition-transform"
                                ></i>
                            </summary>
                            <p
                                class="mt-2 text-xs sm:text-sm pl-10"
                                style="color: #7a5c5c"
                            >
                                Call us at
                                <span class="font-medium"
                                    >+63 912 345 6789</span
                                >
                                or visit us during opening hours.
                            </p>
                        </details>
                    </div>
                </div>

                <!-- SERVICES (order 2 on mobile, 1 on lg) -->
                <div
                    id="service-list"
                    class="lg:col-span-7 xl:col-span-8 space-y-4 sm:space-y-6 order-2 lg:order-1 scroll-mt-20"
                >
                    <div
                        class="rounded-lg border"
                        style="border-color: #f0e6e0"
                    >
                        <div class="p-3 sm:p-6 space-y-3 sm:space-y-4">
                            <div class="relative">
                                <span
                                    class="absolute inset-y-0 left-0 flex items-center pl-3"
                                    style="color: #a68888"
                                >
                                    <i
                                        class="hgi hgi-stroke hgi-rounded hgi-search-01 text-base sm:text-lg"
                                    ></i>
                                </span>
                                <input
                                    v-model="searchQuery"
                                    type="text"
                                    placeholder="Search services…"
                                    class="input input-bordered input-sm sm:input-md w-full rounded-md pl-9 sm:pl-10 text-sm"
                                    style="border-color: #ead9dc"
                                />
                            </div>

                            <div
                                class="flex gap-1.5 sm:gap-2 overflow-x-auto pb-1 -mx-1 px-1"
                            >
                                <button
                                    v-for="cat in props.categories"
                                    :key="cat.key"
                                    type="button"
                                    class="btn btn-xs sm:btn-sm rounded-md normal-case text-xs font-medium shrink-0"
                                    :style="
                                        activeCategory === cat.key
                                            ? 'background-color: #c9a44c; color: #ffffff; border: none;'
                                            : 'background-color: #ffffff; color: #4a2b2b; border: 1px solid #ead9dc;'
                                    "
                                    @click="activeCategory = cat.key"
                                >
                                    {{ cat.label }}
                                </button>
                            </div>
                        </div>
                    </div>

                    <div
                        v-if="filteredServices.length"
                        class="grid grid-cols-1 sm:grid-cols-2 gap-3 sm:gap-4"
                    >
                        <button
                            v-for="service in filteredServices"
                            :key="service.id"
                            type="button"
                            class="group text-left rounded-lg border transition-all duration-200 overflow-hidden"
                            :style="{
                                borderColor: isSelected(service.id)
                                    ? '#c9a44c'
                                    : '#f0e6e0',
                                backgroundColor: isSelected(service.id)
                                    ? '#fdf0f3'
                                    : '#ffffff',
                                opacity: !service.is_active ? 0.6 : 1,
                                cursor: !service.is_active
                                    ? 'not-allowed'
                                    : 'pointer',
                            }"
                            :disabled="!service.is_active"
                            @click="toggleService(service)"
                        >
                            <div class="p-3 sm:p-5">
                                <div
                                    class="flex items-start justify-between gap-3"
                                >
                                    <div class="min-w-0 flex-1">
                                        <p
                                            class="text-[10px] sm:text-xs uppercase tracking-wider font-medium"
                                            style="color: #a68888"
                                        >
                                            {{ service.category }}
                                        </p>
                                        <h3
                                            class="font-semibold text-sm sm:text-lg leading-tight mt-0.5 sm:mt-1 truncate"
                                        >
                                            {{ service.name }}
                                        </h3>
                                        <div
                                            class="mt-1.5 sm:mt-3 flex items-center gap-2 sm:gap-3 text-xs sm:text-sm"
                                        >
                                            <template
                                                v-if="
                                                    service.discount_amount > 0
                                                "
                                            >
                                                <span
                                                    class="line-through text-[10px] sm:text-xs"
                                                    style="color: #a68888"
                                                >
                                                    {{
                                                        formatPrice(
                                                            service.price,
                                                        )
                                                    }}
                                                </span>
                                                <span
                                                    class="font-semibold"
                                                    style="color: #7a2f3d"
                                                >
                                                    {{
                                                        formatPrice(
                                                            service.discounted_price,
                                                        )
                                                    }}
                                                </span>
                                                <span
                                                    class="rounded px-1.5 py-0.5 text-[10px] font-semibold"
                                                    style="
                                                        background-color: #fdf0f3;
                                                        color: #7a2f3d;
                                                    "
                                                >
                                                    {{ service.promo_code }}
                                                </span>
                                            </template>
                                            <template v-else>
                                                <span class="font-semibold">{{
                                                    formatPrice(service.price)
                                                }}</span>
                                            </template>
                                            <span
                                                class="text-[10px] sm:text-xs"
                                                style="color: #a68888"
                                            >
                                                {{ service.duration }} min
                                            </span>
                                        </div>
                                    </div>
                                    <!-- Checkbox indicator -->
                                    <div
                                        class="shrink-0 w-7 h-7 sm:w-8 sm:h-8 rounded-md flex items-center justify-center"
                                        :style="
                                            !service.is_active
                                                ? 'background-color: #f0e6e0; color: #a68888;'
                                                : isSelected(service.id)
                                                  ? 'background-color: #c9a44c; color: #ffffff;'
                                                  : 'background-color: #fdf0f3; color: #a06b76;'
                                        "
                                    >
                                        <i
                                            v-if="!service.is_active"
                                            class="hgi hgi-stroke hgi-rounded hgi-lock-01 text-sm"
                                        ></i>
                                        <i
                                            v-else-if="isSelected(service.id)"
                                            class="hgi hgi-stroke hgi-rounded hgi-checkmark-01 text-sm"
                                        ></i>
                                        <i
                                            v-else
                                            class="hgi hgi-stroke hgi-rounded hgi-add-01 text-sm"
                                        ></i>
                                    </div>
                                </div>

                                <div
                                    v-if="!service.is_active"
                                    class="mt-2 inline-flex items-center gap-1.5 rounded-md px-2 py-0.5 text-[10px] font-medium border"
                                    style="
                                        background-color: #fdf0f3;
                                        border-color: #f4d9dd;
                                        color: #a06b76;
                                    "
                                >
                                    Unavailable
                                </div>
                            </div>
                        </button>
                    </div>

                    <div
                        v-else
                        class="rounded-lg border border-dashed"
                        style="border-color: #ead9dc"
                    >
                        <div
                            class="flex flex-col items-center text-center py-10 px-4"
                        >
                            <i
                                class="hgi hgi-stroke hgi-rounded hgi-search-x text-3xl sm:text-4xl"
                                style="color: #a68888; opacity: 0.5"
                            ></i>
                            <p class="font-medium mt-2 text-sm sm:text-base">
                                No services found
                            </p>
                            <p
                                class="text-xs sm:text-sm mt-1"
                                style="color: #a68888"
                            >
                                Try a different keyword or category.
                            </p>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- STICKY MOBILE SUMMARY BAR -->
        <div
            class="lg:hidden fixed bottom-0 left-0 right-0 z-40 border-t"
            style="background-color: #ffffff; border-color: #f0e6e0"
        >
            <div class="container mx-auto px-4 py-2.5 flex items-center gap-3">
                <div class="min-w-0 flex-1">
                    <p
                        class="text-[10px] uppercase tracking-wider font-medium"
                        style="color: #a68888"
                    >
                        {{
                            selectedServices.length
                                ? `${selectedServices.length} service(s)`
                                : "No service selected"
                        }}
                    </p>
                    <p class="text-xs font-semibold truncate">
                        {{
                            selectedServices.length
                                ? selectedServices.map((s) => s.name).join(", ")
                                : "Tap to choose"
                        }}
                    </p>
                    <p
                        v-if="selectedServices.length"
                        class="text-[10px]"
                        style="color: #a68888"
                    >
                        {{ formatPrice(totalPrice) }} · {{ totalDuration }} min
                    </p>
                </div>
                <button
                    v-if="!selectedServices.length"
                    type="button"
                    class="btn btn-sm rounded-md normal-case font-medium shrink-0"
                    style="
                        background-color: #c9a44c;
                        color: #ffffff;
                        border: none;
                    "
                    @click="scrollTo('service-list')"
                >
                    Choose
                </button>
                <button
                    v-else-if="!form.booking_date || !form.time_slot"
                    type="button"
                    class="btn btn-sm rounded-md normal-case font-medium shrink-0"
                    style="
                        background-color: #c9a44c;
                        color: #ffffff;
                        border: none;
                    "
                    @click="scrollTo('booking-form')"
                >
                    Schedule
                </button>
                <button
                    v-else
                    type="button"
                    class="btn btn-sm rounded-md normal-case font-medium shrink-0"
                    style="
                        background-color: #c9a44c;
                        color: #ffffff;
                        border: none;
                    "
                    :disabled="form.processing"
                    @click="confirmBooking"
                >
                    <span
                        v-if="form.processing"
                        class="loading loading-spinner loading-xs"
                    ></span>
                    <span v-else>{{ isEditing ? "Save" : "Book" }}</span>
                </button>
            </div>
        </div>
    </div>
</template>
