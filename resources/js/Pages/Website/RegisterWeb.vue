<!-- resources\js\Pages\Website\RegisterWeb.vue -->
<script setup>
import { ref } from "vue";
import { Head, Link, useForm } from "@inertiajs/vue3";
import WebLayout from "@/Layouts/WebLayout.vue";

defineOptions({ layout: WebLayout });

const showPassword = ref(false);
const showConfirmPassword = ref(false);

const form = useForm({
    email: "",
    firstname: "",
    middlename: "",
    lastname: "",
    suffix: "",
    contact: "",
    birthdate: "",
    address: "",
    password: "",
    password_confirmation: "",
    terms: false,
});

const submit = () => {
    form.post(route("register.web.store"), {
        preserveScroll: true,
        onFinish: () => form.reset("password", "password_confirmation"),
    });
};
</script>

<template>
    <Head title="Create Account" />

    <div
        class="min-h-screen flex items-center justify-center py-8 sm:py-12 px-4 sm:px-6 lg:px-8"
        style="background-color: #ffffff; color: #4a2b2b"
    >
        <div
            class="w-full max-w-6xl rounded-lg border overflow-hidden grid grid-cols-1 lg:grid-cols-5"
            style="border-color: #f0e6e0"
        >
            <!-- LEFT: marketing panel -->
            <div
                class="relative hidden lg:flex lg:col-span-2 flex-col justify-between p-10"
                style="background-color: #fdf0f3"
            >
                <div>
                    <div class="flex items-center gap-2.5 mb-8">
                        <img
                            src="/public/assets/logos/SalonLogo.jpg"
                            alt="Salon Logo"
                            class="w-9 h-9 rounded-md flex items-center justify-center shrink-0"
                        />
                        <span class="text-base font-semibold tracking-tight">
                            MI Bella Vida
                        </span>
                    </div>

                    <h2
                        class="text-3xl xl:text-4xl font-bold leading-tight tracking-tight"
                    >
                        Begin your
                        <br />
                        beauty journey.
                    </h2>
                    <p
                        class="mt-4 max-w-sm leading-relaxed"
                        style="color: #7a5c5c"
                    >
                        Create an account to book appointments, track your
                        visits, and enjoy exclusive salon perks.
                    </p>
                </div>

                <img
                    src="/public/assets/images/Pic03.jpg"
                    alt="Salon Pic 03"
                    class="mt-10 aspect-square w-full max-w-xs mx-auto rounded-lg object-cover"
                />

                <p class="mt-8 text-xs" style="color: #a68888">
                    &copy; {{ new Date().getFullYear() }} MI Bella Vida. All
                    rights reserved.
                </p>
            </div>

            <!-- RIGHT: form -->
            <div class="p-5 sm:p-8 lg:p-10 lg:col-span-3">
                <div class="max-w-xl mx-auto">
                    <h1 class="text-2xl sm:text-3xl font-bold tracking-tight">
                        Create an account
                    </h1>
                    <p class="mt-2 text-sm" style="color: #7a5c5c">
                        Join us and start booking your beauty appointments.
                    </p>

                    <!-- Google (non-functional) -->
                    <button
                        type="button"
                        class="btn btn-block rounded-md mt-6 gap-3 normal-case font-medium bg-white"
                        style="border: 1px solid #ead9dc; color: #4a2b2b"
                        disabled
                    >
                        <svg
                            xmlns="http://www.w3.org/2000/svg"
                            viewBox="0 0 48 48"
                            class="w-5 h-5"
                        >
                            <path
                                fill="#FFC107"
                                d="M43.6 20.5H42V20H24v8h11.3C33.7 32.9 29.3 36 24 36c-6.6 0-12-5.4-12-12s5.4-12 12-12c3.1 0 5.9 1.2 8 3.1l5.7-5.7C34.3 6.1 29.4 4 24 4 12.9 4 4 12.9 4 24s8.9 20 20 20 20-8.9 20-20c0-1.3-.1-2.4-.4-3.5z"
                            />
                            <path
                                fill="#FF3D00"
                                d="M6.3 14.7l6.6 4.8C14.7 15.1 19 12 24 12c3.1 0 5.9 1.2 8 3.1l5.7-5.7C34.3 6.1 29.4 4 24 4 16.3 4 9.7 8.3 6.3 14.7z"
                            />
                            <path
                                fill="#4CAF50"
                                d="M24 44c5.3 0 10.1-2 13.7-5.3l-6.3-5.3C29.4 35.1 26.8 36 24 36c-5.2 0-9.6-3.1-11.3-7.6l-6.5 5C9.5 39.6 16.2 44 24 44z"
                            />
                            <path
                                fill="#1976D2"
                                d="M43.6 20.5H42V20H24v8h11.3c-.8 2.3-2.2 4.2-4.1 5.6l6.3 5.3C41.4 35.5 44 30.2 44 24c0-1.3-.1-2.4-.4-3.5z"
                            />
                        </svg>
                        Sign up with Google
                    </button>

                    <!-- Divider -->
                    <div class="flex items-center gap-3 my-6">
                        <div
                            class="flex-1 h-px"
                            style="background-color: #f0e6e0"
                        ></div>
                        <span class="text-xs" style="color: #a68888">OR</span>
                        <div
                            class="flex-1 h-px"
                            style="background-color: #f0e6e0"
                        ></div>
                    </div>

                    <form class="space-y-4" @submit.prevent="submit">
                        <!-- Email -->
                        <div class="flex flex-col gap-1.5">
                            <label
                                for="email"
                                class="text-sm font-medium"
                                style="color: #4a2b2b"
                            >
                                Email address
                            </label>
                            <div class="relative">
                                <span
                                    class="absolute inset-y-0 left-0 flex items-center pl-3 z-1"
                                    style="color: #a68888"
                                >
                                    <i
                                        class="hgi hgi-stroke hgi-rounded hgi-mail-01 text-lg"
                                    ></i>
                                </span>
                                <input
                                    id="email"
                                    v-model="form.email"
                                    type="email"
                                    placeholder="you@example.com"
                                    class="input input-bordered w-full rounded-md pl-10"
                                    style="border-color: #ead9dc"
                                    :class="{
                                        'input-error': form.errors.email,
                                    }"
                                    autocomplete="email"
                                />
                            </div>
                            <p
                                v-if="form.errors.email"
                                class="text-error text-xs"
                            >
                                {{ form.errors.email }}
                            </p>
                        </div>

                        <!-- Name grid -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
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
                                    v-model="form.firstname"
                                    type="text"
                                    placeholder="Juan"
                                    class="input input-bordered w-full rounded-md"
                                    style="border-color: #ead9dc"
                                    :class="{
                                        'input-error': form.errors.firstname,
                                    }"
                                    autocomplete="given-name"
                                />
                                <p
                                    v-if="form.errors.firstname"
                                    class="text-error text-xs"
                                >
                                    {{ form.errors.firstname }}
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
                                    <span
                                        class="text-xs font-normal"
                                        style="color: #a68888"
                                        >(optional)</span
                                    >
                                </label>
                                <input
                                    id="middlename"
                                    v-model="form.middlename"
                                    type="text"
                                    placeholder="Santos"
                                    class="input input-bordered w-full rounded-md"
                                    style="border-color: #ead9dc"
                                    :class="{
                                        'input-error': form.errors.middlename,
                                    }"
                                    autocomplete="additional-name"
                                />
                                <p
                                    v-if="form.errors.middlename"
                                    class="text-error text-xs"
                                >
                                    {{ form.errors.middlename }}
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
                                    v-model="form.lastname"
                                    type="text"
                                    placeholder="Dela Cruz"
                                    class="input input-bordered w-full rounded-md"
                                    style="border-color: #ead9dc"
                                    :class="{
                                        'input-error': form.errors.lastname,
                                    }"
                                    autocomplete="family-name"
                                />
                                <p
                                    v-if="form.errors.lastname"
                                    class="text-error text-xs"
                                >
                                    {{ form.errors.lastname }}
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
                                    <span
                                        class="text-xs font-normal"
                                        style="color: #a68888"
                                        >(optional)</span
                                    >
                                </label>
                                <input
                                    id="suffix"
                                    v-model="form.suffix"
                                    type="text"
                                    placeholder="Jr., Sr., III"
                                    class="input input-bordered w-full rounded-md"
                                    style="border-color: #ead9dc"
                                    :class="{
                                        'input-error': form.errors.suffix,
                                    }"
                                    autocomplete="honorific-suffix"
                                />
                                <p
                                    v-if="form.errors.suffix"
                                    class="text-error text-xs"
                                >
                                    {{ form.errors.suffix }}
                                </p>
                            </div>
                        </div>

                        <!-- Contact & Birthdate -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <!-- Contact -->
                            <div class="flex flex-col gap-1.5">
                                <label
                                    for="contact"
                                    class="text-sm font-medium"
                                    style="color: #4a2b2b"
                                >
                                    Contact number
                                </label>
                                <div class="relative">
                                    <span
                                        class="absolute inset-y-0 left-0 flex items-center pl-3 z-1"
                                        style="color: #a68888"
                                    >
                                        <i
                                            class="hgi hgi-stroke hgi-rounded hgi-call text-lg"
                                        ></i>
                                    </span>
                                    <input
                                        id="contact"
                                        v-model="form.contact"
                                        type="tel"
                                        placeholder="09xxxxxxxxx"
                                        class="input input-bordered w-full rounded-md pl-10"
                                        style="border-color: #ead9dc"
                                        :class="{
                                            'input-error': form.errors.contact,
                                        }"
                                        autocomplete="tel"
                                    />
                                </div>
                                <p
                                    v-if="form.errors.contact"
                                    class="text-error text-xs"
                                >
                                    {{ form.errors.contact }}
                                </p>
                            </div>

                            <!-- Birthdate -->
                            <div class="flex flex-col gap-1.5">
                                <label
                                    for="birthdate"
                                    class="text-sm font-medium"
                                    style="color: #4a2b2b"
                                >
                                    Birthdate
                                </label>
                                <input
                                    id="birthdate"
                                    v-model="form.birthdate"
                                    type="date"
                                    class="input input-bordered w-full rounded-md"
                                    style="border-color: #ead9dc"
                                    :class="{
                                        'input-error': form.errors.birthdate,
                                    }"
                                    autocomplete="bday"
                                />
                                <p
                                    v-if="form.errors.birthdate"
                                    class="text-error text-xs"
                                >
                                    {{ form.errors.birthdate }}
                                </p>
                            </div>
                        </div>

                        <!-- Address -->
                        <div class="flex flex-col gap-1.5">
                            <label
                                for="address"
                                class="text-sm font-medium"
                                style="color: #4a2b2b"
                            >
                                Address
                            </label>
                            <div class="relative">
                                <span
                                    class="absolute top-3 left-0 flex items-start pl-3 z-1"
                                    style="color: #a68888"
                                >
                                    <i
                                        class="hgi hgi-stroke hgi-rounded hgi-location-01 text-lg"
                                    ></i>
                                </span>
                                <textarea
                                    id="address"
                                    v-model="form.address"
                                    rows="2"
                                    placeholder="House no., street, barangay, city, province"
                                    class="textarea textarea-bordered w-full rounded-md pl-10 resize-none"
                                    style="border-color: #ead9dc"
                                    :class="{
                                        'textarea-error': form.errors.address,
                                    }"
                                    autocomplete="street-address"
                                ></textarea>
                            </div>
                            <p
                                v-if="form.errors.address"
                                class="text-error text-xs"
                            >
                                {{ form.errors.address }}
                            </p>
                        </div>

                        <!-- Password -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <!-- Password -->
                            <div class="flex flex-col gap-1.5">
                                <label
                                    for="password"
                                    class="text-sm font-medium"
                                    style="color: #4a2b2b"
                                >
                                    Password
                                </label>
                                <div class="relative">
                                    <span
                                        class="absolute inset-y-0 left-0 flex items-center pl-3 z-1"
                                        style="color: #a68888"
                                    >
                                        <i
                                            class="hgi hgi-stroke hgi-rounded hgi-lock-password text-lg"
                                        ></i>
                                    </span>
                                    <input
                                        id="password"
                                        v-model="form.password"
                                        :type="
                                            showPassword ? 'text' : 'password'
                                        "
                                        placeholder="Create a password"
                                        class="input input-bordered w-full rounded-md pl-10 pr-10"
                                        style="border-color: #ead9dc"
                                        :class="{
                                            'input-error': form.errors.password,
                                        }"
                                        autocomplete="new-password"
                                    />
                                    <button
                                        type="button"
                                        class="absolute inset-y-0 right-0 flex items-center pr-3"
                                        style="color: #a68888"
                                        @click="showPassword = !showPassword"
                                    >
                                        <i
                                            :class="
                                                showPassword
                                                    ? 'hgi hgi-stroke hgi-rounded hgi-view'
                                                    : 'hgi hgi-stroke hgi-rounded hgi-view-off'
                                            "
                                            class="text-lg"
                                        ></i>
                                    </button>
                                </div>
                                <p
                                    v-if="form.errors.password"
                                    class="text-error text-xs"
                                >
                                    {{ form.errors.password }}
                                </p>
                            </div>

                            <!-- Confirm password -->
                            <div class="flex flex-col gap-1.5">
                                <label
                                    for="password_confirmation"
                                    class="text-sm font-medium"
                                    style="color: #4a2b2b"
                                >
                                    Confirm password
                                </label>
                                <div class="relative">
                                    <span
                                        class="absolute inset-y-0 left-0 flex items-center pl-3 z-1"
                                        style="color: #a68888"
                                    >
                                        <i
                                            class="hgi hgi-stroke hgi-rounded hgi-lock-password text-lg"
                                        ></i>
                                    </span>
                                    <input
                                        id="password_confirmation"
                                        v-model="form.password_confirmation"
                                        :type="
                                            showConfirmPassword
                                                ? 'text'
                                                : 'password'
                                        "
                                        placeholder="Re-enter password"
                                        class="input input-bordered w-full rounded-md pl-10 pr-10"
                                        style="border-color: #ead9dc"
                                        :class="{
                                            'input-error':
                                                form.errors
                                                    .password_confirmation,
                                        }"
                                        autocomplete="new-password"
                                    />
                                    <button
                                        type="button"
                                        class="absolute inset-y-0 right-0 flex items-center pr-3"
                                        style="color: #a68888"
                                        @click="
                                            showConfirmPassword =
                                                !showConfirmPassword
                                        "
                                    >
                                        <i
                                            :class="
                                                showConfirmPassword
                                                    ? 'hgi hgi-stroke hgi-rounded hgi-view'
                                                    : 'hgi hgi-stroke hgi-rounded hgi-view-off'
                                            "
                                            class="text-lg"
                                        ></i>
                                    </button>
                                </div>
                                <p
                                    v-if="form.errors.password_confirmation"
                                    class="text-error text-xs"
                                >
                                    {{ form.errors.password_confirmation }}
                                </p>
                            </div>
                        </div>

                        <!-- Terms -->
                        <div class="flex flex-col gap-1.5">
                            <label
                                class="flex items-start gap-2 cursor-pointer"
                            >
                                <input
                                    v-model="form.terms"
                                    type="checkbox"
                                    class="checkbox checkbox-sm rounded mt-0.5"
                                    style="border-color: #ead9dc"
                                />
                                <span class="text-sm" style="color: #7a5c5c">
                                    I agree to the
                                    <a
                                        href="#"
                                        class="font-medium underline underline-offset-2"
                                        style="color: #7a2f3d"
                                    >
                                        Terms of Service
                                    </a>
                                    and
                                    <a
                                        href="#"
                                        class="font-medium underline underline-offset-2"
                                        style="color: #7a2f3d"
                                    >
                                        Privacy Policy
                                    </a>
                                </span>
                            </label>
                            <p
                                v-if="form.errors.terms"
                                class="text-error text-xs"
                            >
                                {{ form.errors.terms }}
                            </p>
                        </div>

                        <button
                            type="submit"
                            class="btn rounded-md w-full h-11 normal-case text-sm font-medium border-0 mt-2"
                            style="background-color: #c9a44c; color: #ffffff"
                            :disabled="form.processing"
                        >
                            <span
                                v-if="form.processing"
                                class="loading loading-spinner loading-sm"
                            ></span>
                            <span v-else>Create account</span>
                        </button>
                    </form>

                    <p class="mt-6 text-center text-sm" style="color: #7a5c5c">
                        Already have an account?
                        <Link
                            :href="route('auth.web.index')"
                            class="font-semibold underline underline-offset-2"
                            style="color: #7a2f3d"
                        >
                            Sign in
                        </Link>
                    </p>
                </div>
            </div>
        </div>
    </div>
</template>
