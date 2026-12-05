<!-- resources\js\Pages\Website\AppointmentWeb.vue -->
<script setup>
import { ref, computed, watch } from "vue";
import { Head, router, useForm, usePage } from "@inertiajs/vue3";
import WebLayout from "@/Layouts/WebLayout.vue";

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
});

const page = usePage();

const form = useForm({
    service_id: null,
    full_name: props.defaults.full_name,
    phone: props.defaults.phone,
    email: props.defaults.email,
    booking_date: "",
    time_slot: "",
    notes: "",
});

const hasPrefilledProfile = computed(
    () =>
        props.isAuthenticated &&
        (props.defaults.full_name || props.defaults.phone),
);

const editingDetails = ref(!hasPrefilledProfile.value);
const activeCategory = ref("all");
const searchQuery = ref("");
const selectedService = ref(null);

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

const todayIso = new Date().toISOString().slice(0, 10);

const isSlotAvailable = (date, slot) => {
    if (!date) return false;
    const day = props.availability?.[date];
    if (!day) return true;
    return day[slot] !== false;
};

const isDateFullyBlocked = (date) => {
    const day = props.availability?.[date];
    if (!day) return false;
    return Object.values(day).every((v) => v === false);
};

const isPastSlot = (date, slot) => {
    if (!date) return false;
    const [time, meridiem] = slot.split(" ");
    const [hStr, mStr] = time.split(":");
    let h = parseInt(hStr, 10);
    const m = parseInt(mStr, 10);
    if (meridiem === "PM" && h !== 12) h += 12;
    if (meridiem === "AM" && h === 12) h = 0;
    const slotDate = new Date(date + "T00:00:00");
    slotDate.setHours(h, m, 0, 0);
    return slotDate.getTime() < Date.now();
};

const dateIsValid = computed(
    () => !!form.booking_date && !isDateFullyBlocked(form.booking_date),
);

watch(
    () => form.booking_date,
    (d) => {
        if (d && form.time_slot && !isSlotAvailable(d, form.time_slot)) {
            form.time_slot = "";
        }
        if (d && form.time_slot && isPastSlot(d, form.time_slot)) {
            form.time_slot = "";
        }
    },
);

const canPickSlot = (slot) =>
    dateIsValid.value &&
    isSlotAvailable(form.booking_date, slot) &&
    !isPastSlot(form.booking_date, slot);

const selectService = (service) => {
    if (!service.is_active) return;
    selectedService.value = service;
    form.service_id = service.id;
    if (window.innerWidth < 1024) {
        setTimeout(() => {
            document
                .getElementById("booking-form")
                ?.scrollIntoView({ behavior: "smooth", block: "start" });
        }, 100);
    }
};

const clearSelection = () => {
    selectedService.value = null;
    form.service_id = null;
};

const confirmBooking = () => {
    if (!props.isAuthenticated) {
        router.visit(route("auth.web.index"));
        return;
    }

    form.post(route("appointment.web.store"), {
        preserveScroll: true,
        onSuccess: () => {
            form.reset("service_id", "booking_date", "time_slot", "notes");
            selectedService.value = null;
        },
        onError: () => {
            form.time_slot = "";
            form.service_id = null;
            selectedService.value = null;
        },
    });
};
</script>

<template>
    <Head title="Book an Appointment" />

    <div
        class="overflow-x-hidden"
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
                            Booking confirmed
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
        <section class="pt-20 pb-10">
            <div class="container mx-auto px-6 lg:px-10">
                <div class="max-w-2xl">
                    <p
                        class="text-xs uppercase tracking-[0.2em] font-medium mb-3"
                        style="color: #a68888"
                    >
                        Reservations
                    </p>
                    <h1
                        class="text-3xl sm:text-4xl lg:text-5xl font-bold tracking-tight leading-tight"
                    >
                        Book an appointment.
                    </h1>
                    <p
                        class="mt-3 max-w-xl leading-relaxed"
                        style="color: #7a5c5c"
                    >
                        Pick a service, choose a date and time, and we'll handle
                        the rest. It only takes a minute.
                    </p>

                    <div
                        v-if="!props.isAuthenticated"
                        class="mt-5 inline-flex items-center gap-2 rounded-md border px-3 py-2 text-sm"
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
        <section class="pb-20">
            <div
                class="container mx-auto px-4 sm:px-6 lg:px-10 grid grid-cols-1 lg:grid-cols-12 gap-8"
            >
                <!-- LEFT: services -->
                <div class="lg:col-span-7 xl:col-span-8 space-y-6">
                    <div
                        class="rounded-lg border"
                        style="border-color: #f0e6e0"
                    >
                        <div class="p-5 sm:p-6 space-y-4">
                            <div class="relative">
                                <span
                                    class="absolute inset-y-0 left-0 flex items-center pl-3"
                                    style="color: #a68888"
                                >
                                    <i
                                        class="hgi hgi-stroke hgi-rounded hgi-search-01 text-lg"
                                    ></i>
                                </span>
                                <input
                                    v-model="searchQuery"
                                    type="text"
                                    placeholder="Search services (e.g. haircut, rebond, manicure)"
                                    class="input input-bordered w-full rounded-md pl-10"
                                    style="border-color: #ead9dc"
                                />
                            </div>

                            <div class="flex flex-wrap gap-2">
                                <button
                                    v-for="cat in props.categories"
                                    :key="cat.key"
                                    type="button"
                                    class="btn btn-sm rounded-md normal-case text-xs font-medium"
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
                        class="grid grid-cols-1 sm:grid-cols-2 gap-4"
                    >
                        <button
                            v-for="service in filteredServices"
                            :key="service.id"
                            type="button"
                            class="group text-left rounded-lg border transition-all duration-200 overflow-hidden"
                            :style="{
                                borderColor:
                                    selectedService?.id === service.id
                                        ? '#c9a44c'
                                        : '#f0e6e0',
                                backgroundColor: '#ffffff',
                                opacity: !service.is_active ? 0.6 : 1,
                                cursor: !service.is_active
                                    ? 'not-allowed'
                                    : 'pointer',
                            }"
                            :disabled="!service.is_active"
                            @click="selectService(service)"
                        >
                            <div class="p-4 sm:p-5">
                                <div
                                    class="flex items-start justify-between gap-3"
                                >
                                    <div class="min-w-0">
                                        <p
                                            class="text-xs uppercase tracking-wider font-medium"
                                            style="color: #a68888"
                                        >
                                            {{ service.category }}
                                        </p>
                                        <h3
                                            class="font-semibold text-base sm:text-lg leading-tight mt-1 truncate"
                                        >
                                            {{ service.name }}
                                        </h3>
                                    </div>
                                    <div
                                        class="shrink-0 w-8 h-8 rounded-md flex items-center justify-center"
                                        :style="
                                            !service.is_active
                                                ? 'background-color: #f0e6e0; color: #a68888;'
                                                : selectedService?.id ===
                                                    service.id
                                                  ? 'background-color: #c9a44c; color: #ffffff;'
                                                  : 'background-color: #fdf0f3; color: #a06b76;'
                                        "
                                    >
                                        <i
                                            v-if="!service.is_active"
                                            class="hgi hgi-stroke hgi-rounded hgi-lock-01"
                                        ></i>
                                        <i
                                            v-else
                                            :class="
                                                selectedService?.id ===
                                                service.id
                                                    ? 'hgi hgi-stroke hgi-rounded hgi-checkmark-01'
                                                    : 'hgi hgi-stroke hgi-rounded hgi-add-01'
                                            "
                                        ></i>
                                    </div>
                                </div>

                                <div
                                    class="mt-3 flex items-center justify-between text-sm"
                                >
                                    <span class="font-semibold">
                                        {{ formatPrice(service.price) }}
                                    </span>
                                    <span
                                        class="text-xs"
                                        style="color: #a68888"
                                    >
                                        {{ service.duration }} min
                                    </span>
                                </div>

                                <div
                                    v-if="!service.is_active"
                                    class="mt-2 inline-flex items-center gap-1.5 rounded-md px-2 py-1 text-xs font-medium border"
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
                            class="flex flex-col items-center text-center py-12 px-4"
                        >
                            <i
                                class="hgi hgi-stroke hgi-rounded hgi-search-x text-4xl"
                                style="color: #a68888; opacity: 0.5"
                            ></i>
                            <p class="font-medium mt-2">No services found</p>
                            <p class="text-sm mt-1" style="color: #a68888">
                                Try a different keyword or category.
                            </p>
                        </div>
                    </div>
                </div>

                <!-- RIGHT: booking form -->
                <div class="lg:col-span-5 xl:col-span-4">
                    <div class="lg:sticky lg:top-24">
                        <div
                            id="booking-form"
                            class="rounded-lg border overflow-hidden scroll-mt-24"
                            style="border-color: #f0e6e0"
                        >
                            <!-- Selected service header -->
                            <div
                                class="p-5 sm:p-6 border-b"
                                :style="{
                                    backgroundColor: selectedService
                                        ? '#fdf0f3'
                                        : '#ffffff',
                                    borderColor: '#f0e6e0',
                                }"
                            >
                                <div
                                    class="flex items-start justify-between gap-3"
                                >
                                    <div class="min-w-0">
                                        <p
                                            class="text-xs uppercase tracking-wider font-medium"
                                            style="color: #a68888"
                                        >
                                            {{
                                                selectedService
                                                    ? "Selected"
                                                    : "No service yet"
                                            }}
                                        </p>
                                        <h2
                                            class="font-semibold text-base leading-tight mt-1 truncate"
                                        >
                                            {{
                                                selectedService
                                                    ? selectedService.name
                                                    : "Choose a service"
                                            }}
                                        </h2>
                                        <p
                                            v-if="selectedService"
                                            class="text-sm mt-1"
                                            style="color: #7a5c5c"
                                        >
                                            {{
                                                formatPrice(
                                                    selectedService.price,
                                                )
                                            }}
                                            · {{ selectedService.duration }} min
                                        </p>
                                        <p
                                            v-else
                                            class="text-sm mt-1"
                                            style="color: #a68888"
                                        >
                                            Pick one on the left to continue.
                                        </p>
                                        <div
                                            v-if="form.errors.service_id"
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
                                                    form.errors.service_id
                                                }}</span>
                                            </div>
                                        </div>
                                    </div>
                                    <button
                                        v-if="selectedService"
                                        type="button"
                                        class="btn btn-ghost btn-xs btn-circle"
                                        title="Remove"
                                        @click="clearSelection"
                                    >
                                        <i
                                            class="hgi hgi-stroke hgi-rounded hgi-cancel-01"
                                        ></i>
                                    </button>
                                </div>
                            </div>

                            <form
                                class="p-5 sm:p-6 space-y-5"
                                @submit.prevent="confirmBooking"
                            >
                                <!-- Prefilled profile block -->
                                <div
                                    v-if="
                                        hasPrefilledProfile && !editingDetails
                                    "
                                    class="rounded-md border p-4 space-y-2"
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
                                                class="text-xs uppercase tracking-wider font-medium"
                                                style="color: #a06b76"
                                            >
                                                Booking as
                                            </p>
                                            <p
                                                class="font-semibold truncate mt-1"
                                            >
                                                {{ form.full_name || "—" }}
                                            </p>
                                            <p
                                                class="text-sm truncate"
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
                                    <p class="text-xs" style="color: #a68888">
                                        We'll use your account details for this
                                        booking.
                                    </p>
                                </div>

                                <div v-else class="space-y-5">
                                    <!-- Full Name -->
                                    <div class="flex flex-col gap-1.5">
                                        <label
                                            for="full_name"
                                            class="text-sm font-medium"
                                            style="color: #4a2b2b"
                                        >
                                            Full name
                                        </label>
                                        <input
                                            id="full_name"
                                            v-model="form.full_name"
                                            type="text"
                                            placeholder="Jane Doe"
                                            class="input input-bordered w-full rounded-md"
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

                                    <!-- Phone -->
                                    <div class="flex flex-col gap-1.5">
                                        <label
                                            for="phone"
                                            class="text-sm font-medium"
                                            style="color: #4a2b2b"
                                        >
                                            Phone number
                                        </label>
                                        <input
                                            id="phone"
                                            v-model="form.phone"
                                            type="tel"
                                            placeholder="+63 912 345 6789"
                                            class="input input-bordered w-full rounded-md"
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

                                    <!-- Email -->
                                    <div class="flex flex-col gap-1.5">
                                        <label
                                            for="email"
                                            class="text-sm font-medium"
                                            style="color: #4a2b2b"
                                        >
                                            Email (optional)
                                        </label>
                                        <input
                                            id="email"
                                            v-model="form.email"
                                            type="email"
                                            placeholder="you@example.com"
                                            class="input input-bordered w-full rounded-md"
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

                                <!-- Date -->
                                <div class="flex flex-col gap-1.5">
                                    <label
                                        for="booking_date"
                                        class="text-sm font-medium"
                                        style="color: #4a2b2b"
                                    >
                                        Preferred date
                                    </label>
                                    <input
                                        id="booking_date"
                                        v-model="form.booking_date"
                                        type="date"
                                        :min="todayIso"
                                        class="input input-bordered w-full rounded-md"
                                        style="border-color: #ead9dc"
                                        :class="{
                                            'input-error':
                                                (form.booking_date &&
                                                    isDateFullyBlocked(
                                                        form.booking_date,
                                                    )) ||
                                                form.errors.booking_date,
                                        }"
                                    />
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

                                <!-- Time -->
                                <div class="flex flex-col gap-1.5">
                                    <div
                                        class="flex items-center justify-between"
                                    >
                                        <span
                                            class="text-sm font-medium"
                                            style="color: #4a2b2b"
                                        >
                                            Preferred time
                                        </span>
                                        <span
                                            v-if="!form.booking_date"
                                            class="text-xs"
                                            style="color: #a68888"
                                        >
                                            Pick a date first
                                        </span>
                                    </div>
                                    <div
                                        class="grid grid-cols-3 sm:grid-cols-4 gap-2"
                                    >
                                        <button
                                            v-for="slot in props.timeSlots"
                                            :key="slot"
                                            type="button"
                                            class="btn btn-sm rounded-md justify-center font-medium relative"
                                            :style="
                                                form.time_slot === slot &&
                                                isSlotAvailable(
                                                    form.booking_date,
                                                    slot,
                                                ) &&
                                                !isPastSlot(
                                                    form.booking_date,
                                                    slot,
                                                )
                                                    ? 'background-color: #c9a44c; color: #ffffff; border: none;'
                                                    : 'background-color: #ffffff; color: #4a2b2b; border: 1px solid #ead9dc;'
                                            "
                                            :class="[
                                                !canPickSlot(slot)
                                                    ? 'btn-disabled opacity-50'
                                                    : '',
                                                isPastSlot(
                                                    form.booking_date,
                                                    slot,
                                                )
                                                    ? 'line-through'
                                                    : '',
                                            ]"
                                            :disabled="!canPickSlot(slot)"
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
                                            @click="form.time_slot = slot"
                                        >
                                            {{ slot }}
                                        </button>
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
                                    >
                                        Notes (optional)
                                    </label>
                                    <textarea
                                        id="notes"
                                        v-model="form.notes"
                                        rows="3"
                                        placeholder="Any preferences or special requests?"
                                        class="textarea textarea-bordered w-full rounded-md"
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
                                        class="btn rounded-md w-full h-11 normal-case text-sm font-medium border-0"
                                        style="
                                            background-color: #c9a44c;
                                            color: #ffffff;
                                        "
                                        :disabled="
                                            form.processing ||
                                            !selectedService ||
                                            !form.booking_date ||
                                            !form.time_slot
                                        "
                                    >
                                        <span
                                            v-if="form.processing"
                                            class="loading loading-spinner loading-sm"
                                        ></span>
                                        <template v-else>
                                            Confirm booking
                                        </template>
                                    </button>
                                    <p
                                        class="text-xs text-center mt-2"
                                        style="color: #a68888"
                                    >
                                        You'll receive a confirmation shortly
                                        after submitting.
                                    </p>
                                </div>
                            </form>
                        </div>

                        <!-- Help card -->
                        <div
                            class="mt-4 rounded-lg border p-4"
                            style="
                                background-color: #fdf0f3;
                                border-color: #f4d9dd;
                            "
                        >
                            <div class="flex items-start gap-3">
                                <div
                                    class="rounded-full p-2 shrink-0"
                                    style="background-color: #f9d9e0"
                                >
                                    <i
                                        class="hgi hgi-stroke hgi-rounded hgi-customer-support"
                                        style="color: #7a2f3d"
                                    ></i>
                                </div>
                                <div class="text-sm">
                                    <p class="font-semibold">
                                        Need help booking?
                                    </p>
                                    <p class="mt-0.5" style="color: #7a5c5c">
                                        Call us at
                                        <span class="font-medium"
                                            >+63 912 345 6789</span
                                        >
                                        or visit us during opening hours.
                                    </p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </div>
</template>
