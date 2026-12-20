<!-- resources\js\Pages\Website\ProfileWeb.vue -->
<script setup>
import { ref, watch, computed } from "vue";
import { Head, useForm, usePage } from "@inertiajs/vue3";
import WebLayout from "@/Layouts/WebLayout.vue";
import BirthdatePicker from "@/Components/BirthdatePicker.vue";

defineOptions({ layout: WebLayout });

const props = defineProps({
    profile: { type: Object, required: true },
});

const page = usePage();

/* ------------------------------------------------------------------ */
/* Profile form                                                       */
/* ------------------------------------------------------------------ */
const profileForm = useForm({
    firstname: props.profile.firstname ?? "",
    middlename: props.profile.middlename ?? "",
    lastname: props.profile.lastname ?? "",
    suffix: props.profile.suffix ?? "",
    contact: props.profile.contact ?? "",
    birthdate: props.profile.birthdate ?? "",
    address: props.profile.address ?? "",
});

const submitProfile = () => {
    profileForm.patch(route("profile.web.update"), {
        preserveScroll: true,
    });
};

/* ------------------------------------------------------------------ */
/* First-visit helper                                                 */
/* ------------------------------------------------------------------ */
const isNewProfile = computed(() => {
    const p = props.profile;
    return (
        !p.firstname && !p.lastname && !p.contact && !p.birthdate && !p.address
    );
});

/* ------------------------------------------------------------------ */
/* Password form                                                      */
/* ------------------------------------------------------------------ */
const passwordForm = useForm({
    firstname: props.profile.firstname ?? "",
    middlename: props.profile.middlename ?? "",
    lastname: props.profile.lastname ?? "",
    suffix: props.profile.suffix ?? "",
    contact: props.profile.contact ?? "",
    birthdate: props.profile.birthdate ?? "",
    address: props.profile.address ?? "",
    current_password: "",
    password: "",
    password_confirmation: "",
});

const showCurrent = ref(false);
const showNew = ref(false);
const showConfirm = ref(false);

const submitPassword = () => {
    passwordForm.patch(route("profile.web.update"), {
        preserveScroll: true,
        onSuccess: () => {
            passwordForm.reset(
                "current_password",
                "password",
                "password_confirmation",
            );
            showCurrent.value = false;
            showNew.value = false;
            showConfirm.value = false;
        },
    });
};

/* ------------------------------------------------------------------ */
/* Success alert                                                      */
/* ------------------------------------------------------------------ */
const showSuccess = ref(false);
const successMessage = ref("");

watch(
    () => page.props.flash?.success,
    (val) => {
        if (val) {
            successMessage.value = val;
            showSuccess.value = true;
            setTimeout(() => (showSuccess.value = false), 5000);
        }
    },
    { immediate: true },
);

/* ------------------------------------------------------------------ */
/* Helpers                                                            */
/* ------------------------------------------------------------------ */
const initials = () => {
    const f = profileForm.firstname?.charAt(0) ?? "";
    const l = profileForm.lastname?.charAt(0) ?? "";
    const e = props.profile.email?.charAt(0) ?? "?";
    return (f + l || e).toUpperCase();
};

const formatBirthdate = (iso) => {
    if (!iso) return "—";
    const d = new Date(iso + "T00:00:00");
    if (isNaN(d.getTime())) return "—";
    return d.toLocaleDateString("en-US", {
        month: "long",
        day: "numeric",
        year: "numeric",
    });
};
</script>

<template>
    <Head title="My Profile" />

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
                            Profile updated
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
                <p
                    class="text-xs uppercase tracking-[0.2em] font-medium mb-3"
                    style="color: #a68888"
                >
                    My account
                </p>
                <h1
                    class="text-3xl sm:text-4xl lg:text-5xl font-bold tracking-tight leading-tight"
                >
                    Your profile.
                </h1>
                <p class="mt-3 max-w-xl leading-relaxed" style="color: #7a5c5c">
                    Keep your personal details up to date. Your info is only
                    used to contact you about your appointments.
                </p>
            </div>
        </section>

        <!-- MAIN GRID -->
        <section class="pb-20">
            <div
                class="container mx-auto px-4 sm:px-6 lg:px-10 grid grid-cols-1 lg:grid-cols-3 gap-6"
            >
                <!-- LEFT: avatar + summary -->
                <div class="lg:col-span-1">
                    <div
                        class="rounded-lg border lg:sticky lg:top-24"
                        style="border-color: #f0e6e0"
                    >
                        <div class="p-6 flex flex-col items-center text-center">
                            <div
                                class="avatar avatar-placeholder w-20 h-20 rounded-full"
                                style="
                                    background-color: #f9d9e0;
                                    color: #7a2f3d;
                                "
                            >
                                <div
                                    class="flex items-center justify-center w-full h-full text-2xl font-bold uppercase"
                                >
                                    {{ initials() }}
                                </div>
                            </div>

                            <div class="mt-4 min-w-0 w-full">
                                <p class="font-semibold text-base truncate">
                                    {{
                                        [
                                            profileForm.firstname,
                                            profileForm.lastname,
                                        ]
                                            .filter(Boolean)
                                            .join(" ") || "Customer"
                                    }}
                                </p>
                                <p
                                    class="text-sm truncate"
                                    style="color: #a68888"
                                >
                                    {{ props.profile.email }}
                                </p>
                            </div>

                            <div
                                class="mt-5 w-full text-sm space-y-2 text-left pt-5 border-t"
                                style="border-color: #f0e6e0"
                            >
                                <div
                                    class="flex items-center justify-between gap-2"
                                >
                                    <span style="color: #a68888">Contact</span>
                                    <span class="font-medium truncate">
                                        {{ profileForm.contact || "—" }}
                                    </span>
                                </div>
                                <div
                                    class="flex items-center justify-between gap-2"
                                >
                                    <span style="color: #a68888"
                                        >Birthdate</span
                                    >
                                    <span class="font-medium truncate">
                                        {{
                                            formatBirthdate(
                                                profileForm.birthdate,
                                            )
                                        }}
                                    </span>
                                </div>
                                <div
                                    class="flex items-start justify-between gap-2"
                                >
                                    <span
                                        class="shrink-0"
                                        style="color: #a68888"
                                        >Address</span
                                    >
                                    <span
                                        class="font-medium truncate text-right"
                                    >
                                        {{ profileForm.address || "—" }}
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- RIGHT: forms -->
                <div class="lg:col-span-2 space-y-6">
                    <!-- Personal information -->
                    <div
                        class="rounded-lg border"
                        style="border-color: #f0e6e0"
                    >
                        <div class="p-5 sm:p-6">
                            <div class="mb-5">
                                <h2 class="font-semibold text-lg leading-tight">
                                    Personal information
                                </h2>
                                <p
                                    class="text-sm mt-0.5"
                                    style="color: #a68888"
                                >
                                    Update your name, contact, and address.
                                </p>
                            </div>

                            <!-- First-visit welcome banner -->
                            <div
                                v-if="isNewProfile"
                                class="mb-5 rounded-md border p-4 flex items-start gap-3"
                                style="
                                    background-color: #fdf0f3;
                                    border-color: #f4d9dd;
                                    color: #7a2f3d;
                                "
                            >
                                <i
                                    class="hgi hgi-stroke hgi-rounded hgi-user-circle text-xl shrink-0 mt-0.5"
                                    style="color: #c9a44c"
                                ></i>
                                <div class="min-w-0">
                                    <p
                                        class="font-semibold text-sm leading-tight"
                                    >
                                        Welcome — let's finish setting up your
                                        account.
                                    </p>
                                    <p class="text-xs mt-1 opacity-80">
                                        Add your name, contact, and a few
                                        details below so we can reach you about
                                        your appointments. You can update these
                                        any time.
                                    </p>
                                </div>
                            </div>

                            <form
                                class="grid grid-cols-1 sm:grid-cols-2 gap-4"
                                @submit.prevent="submitProfile"
                            >
                                <!-- First name -->
                                <div class="flex flex-col gap-1.5">
                                    <label
                                        for="firstname"
                                        class="text-sm font-medium"
                                        style="color: #4a2b2b"
                                    >
                                        First name
                                    </label>
                                    <input
                                        id="firstname"
                                        v-model="profileForm.firstname"
                                        type="text"
                                        placeholder="Jane"
                                        class="input input-bordered w-full rounded-md"
                                        style="border-color: #ead9dc"
                                        :class="{
                                            'input-error':
                                                profileForm.errors.firstname,
                                        }"
                                    />
                                    <p
                                        v-if="profileForm.errors.firstname"
                                        class="text-error text-xs"
                                    >
                                        {{ profileForm.errors.firstname }}
                                    </p>
                                </div>

                                <!-- Middle name -->
                                <div class="flex flex-col gap-1.5">
                                    <label
                                        for="middlename"
                                        class="text-sm font-medium"
                                        style="color: #4a2b2b"
                                    >
                                        Middle name
                                    </label>
                                    <input
                                        id="middlename"
                                        v-model="profileForm.middlename"
                                        type="text"
                                        placeholder="Optional"
                                        class="input input-bordered w-full rounded-md"
                                        style="border-color: #ead9dc"
                                        :class="{
                                            'input-error':
                                                profileForm.errors.middlename,
                                        }"
                                    />
                                    <p
                                        v-if="profileForm.errors.middlename"
                                        class="text-error text-xs"
                                    >
                                        {{ profileForm.errors.middlename }}
                                    </p>
                                </div>

                                <!-- Last name -->
                                <div class="flex flex-col gap-1.5">
                                    <label
                                        for="lastname"
                                        class="text-sm font-medium"
                                        style="color: #4a2b2b"
                                    >
                                        Last name
                                    </label>
                                    <input
                                        id="lastname"
                                        v-model="profileForm.lastname"
                                        type="text"
                                        placeholder="Doe"
                                        class="input input-bordered w-full rounded-md"
                                        style="border-color: #ead9dc"
                                        :class="{
                                            'input-error':
                                                profileForm.errors.lastname,
                                        }"
                                    />
                                    <p
                                        v-if="profileForm.errors.lastname"
                                        class="text-error text-xs"
                                    >
                                        {{ profileForm.errors.lastname }}
                                    </p>
                                </div>

                                <!-- Suffix -->
                                <div class="flex flex-col gap-1.5">
                                    <label
                                        for="suffix"
                                        class="text-sm font-medium"
                                        style="color: #4a2b2b"
                                    >
                                        Suffix
                                    </label>
                                    <input
                                        id="suffix"
                                        v-model="profileForm.suffix"
                                        type="text"
                                        placeholder="Jr. / Sr. / III"
                                        class="input input-bordered w-full rounded-md"
                                        style="border-color: #ead9dc"
                                        :class="{
                                            'input-error':
                                                profileForm.errors.suffix,
                                        }"
                                    />
                                    <p
                                        v-if="profileForm.errors.suffix"
                                        class="text-error text-xs"
                                    >
                                        {{ profileForm.errors.suffix }}
                                    </p>
                                </div>

                                <!-- Contact -->
                                <div class="flex flex-col gap-1.5">
                                    <label
                                        for="contact"
                                        class="text-sm font-medium"
                                        style="color: #4a2b2b"
                                    >
                                        Contact number
                                    </label>
                                    <input
                                        id="contact"
                                        v-model="profileForm.contact"
                                        type="tel"
                                        placeholder="+63 912 345 6789"
                                        class="input input-bordered w-full rounded-md"
                                        style="border-color: #ead9dc"
                                        :class="{
                                            'input-error':
                                                profileForm.errors.contact,
                                        }"
                                    />
                                    <p
                                        v-if="profileForm.errors.contact"
                                        class="text-error text-xs"
                                    >
                                        {{ profileForm.errors.contact }}
                                    </p>
                                </div>

                                <!-- Birthdate -->
                                <div class="flex flex-col gap-1.5">
                                    <label
                                        class="text-sm font-medium"
                                        style="color: #4a2b2b"
                                    >
                                        Birthdate
                                    </label>
                                    <BirthdatePicker
                                        v-model="profileForm.birthdate"
                                        placeholder="Tap to pick your birthdate"
                                    />
                                    <p
                                        v-if="profileForm.errors.birthdate"
                                        class="text-error text-xs"
                                    >
                                        {{ profileForm.errors.birthdate }}
                                    </p>
                                </div>

                                <!-- Address -->
                                <div
                                    class="flex flex-col gap-1.5 sm:col-span-2"
                                >
                                    <label
                                        for="address"
                                        class="text-sm font-medium"
                                        style="color: #4a2b2b"
                                    >
                                        Address
                                    </label>
                                    <textarea
                                        id="address"
                                        v-model="profileForm.address"
                                        rows="2"
                                        placeholder="House no., street, city"
                                        class="textarea textarea-bordered w-full rounded-md"
                                        style="border-color: #ead9dc"
                                    ></textarea>
                                    <p
                                        v-if="profileForm.errors.address"
                                        class="text-error text-xs"
                                    >
                                        {{ profileForm.errors.address }}
                                    </p>
                                </div>

                                <!-- Submit -->
                                <div
                                    class="sm:col-span-2 flex justify-end pt-1"
                                >
                                    <button
                                        type="submit"
                                        class="btn rounded-md px-6 h-10 normal-case text-sm font-medium border-0"
                                        style="
                                            background-color: #c9a44c;
                                            color: #ffffff;
                                        "
                                        :disabled="profileForm.processing"
                                    >
                                        <span
                                            v-if="profileForm.processing"
                                            class="loading loading-spinner loading-sm"
                                        ></span>
                                        <template v-else>
                                            Save changes
                                        </template>
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>

                    <!-- Password -->
                    <div
                        class="rounded-lg border"
                        style="border-color: #f0e6e0"
                    >
                        <div class="p-5 sm:p-6">
                            <div class="mb-5">
                                <h2 class="font-semibold text-lg leading-tight">
                                    Change password
                                </h2>
                                <p
                                    class="text-sm mt-0.5"
                                    style="color: #a68888"
                                >
                                    Leave blank if you don't want to change it.
                                </p>
                            </div>

                            <form
                                class="grid grid-cols-1 sm:grid-cols-2 gap-4"
                                @submit.prevent="submitPassword"
                            >
                                <!-- Current -->
                                <div
                                    class="flex flex-col gap-1.5 sm:col-span-2"
                                >
                                    <label
                                        for="current_password"
                                        class="text-sm font-medium"
                                        style="color: #4a2b2b"
                                    >
                                        Current password
                                    </label>
                                    <div class="relative">
                                        <input
                                            id="current_password"
                                            v-model="
                                                passwordForm.current_password
                                            "
                                            :type="
                                                showCurrent
                                                    ? 'text'
                                                    : 'password'
                                            "
                                            placeholder="Enter your current password"
                                            class="input input-bordered w-full rounded-md pr-10"
                                            style="border-color: #ead9dc"
                                            :class="{
                                                'input-error':
                                                    passwordForm.errors
                                                        .current_password,
                                            }"
                                            autocomplete="current-password"
                                        />
                                        <button
                                            type="button"
                                            class="absolute inset-y-0 right-0 flex items-center pr-3"
                                            style="color: #a68888"
                                            @click="showCurrent = !showCurrent"
                                        >
                                            <i
                                                :class="
                                                    showCurrent
                                                        ? 'hgi hgi-stroke hgi-rounded hgi-view'
                                                        : 'hgi hgi-stroke hgi-rounded hgi-view-off'
                                                "
                                                class="text-lg"
                                            ></i>
                                        </button>
                                    </div>
                                    <p
                                        v-if="
                                            passwordForm.errors.current_password
                                        "
                                        class="text-error text-xs"
                                    >
                                        {{
                                            passwordForm.errors.current_password
                                        }}
                                    </p>
                                </div>

                                <!-- New -->
                                <div class="flex flex-col gap-1.5">
                                    <label
                                        for="new_password"
                                        class="text-sm font-medium"
                                        style="color: #4a2b2b"
                                    >
                                        New password
                                    </label>
                                    <div class="relative">
                                        <input
                                            id="new_password"
                                            v-model="passwordForm.password"
                                            :type="
                                                showNew ? 'text' : 'password'
                                            "
                                            placeholder="At least 8 characters"
                                            class="input input-bordered w-full rounded-md pr-10"
                                            style="border-color: #ead9dc"
                                            :class="{
                                                'input-error':
                                                    passwordForm.errors
                                                        .password,
                                            }"
                                            autocomplete="new-password"
                                        />
                                        <button
                                            type="button"
                                            class="absolute inset-y-0 right-0 flex items-center pr-3"
                                            style="color: #a68888"
                                            @click="showNew = !showNew"
                                        >
                                            <i
                                                :class="
                                                    showNew
                                                        ? 'hgi hgi-stroke hgi-rounded hgi-view'
                                                        : 'hgi hgi-stroke hgi-rounded hgi-view-off'
                                                "
                                                class="text-lg"
                                            ></i>
                                        </button>
                                    </div>
                                    <p
                                        v-if="passwordForm.errors.password"
                                        class="text-error text-xs"
                                    >
                                        {{ passwordForm.errors.password }}
                                    </p>
                                </div>

                                <!-- Confirm -->
                                <div class="flex flex-col gap-1.5">
                                    <label
                                        for="confirm_password"
                                        class="text-sm font-medium"
                                        style="color: #4a2b2b"
                                    >
                                        Confirm new password
                                    </label>
                                    <div class="relative">
                                        <input
                                            id="confirm_password"
                                            v-model="
                                                passwordForm.password_confirmation
                                            "
                                            :type="
                                                showConfirm
                                                    ? 'text'
                                                    : 'password'
                                            "
                                            placeholder="Re-enter your new password"
                                            class="input input-bordered w-full rounded-md pr-10"
                                            style="border-color: #ead9dc"
                                            autocomplete="new-password"
                                        />
                                        <button
                                            type="button"
                                            class="absolute inset-y-0 right-0 flex items-center pr-3"
                                            style="color: #a68888"
                                            @click="showConfirm = !showConfirm"
                                        >
                                            <i
                                                :class="
                                                    showConfirm
                                                        ? 'hgi hgi-stroke hgi-rounded hgi-view'
                                                        : 'hgi hgi-stroke hgi-rounded hgi-view-off'
                                                "
                                                class="text-lg"
                                            ></i>
                                        </button>
                                    </div>
                                    <p
                                        v-if="
                                            passwordForm.errors
                                                .password_confirmation
                                        "
                                        class="text-error text-xs"
                                    >
                                        {{
                                            passwordForm.errors
                                                .password_confirmation
                                        }}
                                    </p>
                                </div>

                                <div
                                    class="sm:col-span-2 flex justify-end pt-1"
                                >
                                    <button
                                        type="submit"
                                        class="btn rounded-md px-6 h-10 normal-case text-sm font-medium border-0"
                                        style="
                                            background-color: #ffffff;
                                            border: 1px solid #ead9dc;
                                            color: #4a2b2b;
                                        "
                                        :disabled="
                                            passwordForm.processing ||
                                            !passwordForm.password ||
                                            !passwordForm.current_password ||
                                            !passwordForm.password_confirmation
                                        "
                                    >
                                        <span
                                            v-if="passwordForm.processing"
                                            class="loading loading-spinner loading-sm"
                                        ></span>
                                        <template v-else>
                                            Update password
                                        </template>
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </div>
</template>
