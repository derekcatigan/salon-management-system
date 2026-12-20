<!-- resources\js\Pages\Website\LoginWeb.vue -->
<script setup>
import { ref, computed, watch, onBeforeUnmount } from "vue";
import { Head, Link, useForm } from "@inertiajs/vue3";
import WebLayout from "@/Layouts/WebLayout.vue";

defineOptions({ layout: WebLayout });

const showPassword = ref(false);

const form = useForm({
    email: "",
    password: "",
    remember: false,
});

/* Rate-limit / countdown state */
const countdown = ref(0);
const throttled = ref(false);
let timerId = null;

const countdownLabel = computed(() => {
    const m = Math.floor(countdown.value / 60);
    const s = countdown.value % 60;
    return `${String(m).padStart(2, "0")}:${String(s).padStart(2, "0")}`;
});

const startCountdown = (seconds) => {
    clearInterval(timerId);
    countdown.value = Math.max(0, seconds);
    throttled.value = countdown.value > 0;
    if (countdown.value === 0) return;

    timerId = setInterval(() => {
        countdown.value -= 1;
        if (countdown.value <= 0) {
            clearInterval(timerId);
            countdown.value = 0;
            throttled.value = false;
        }
    }, 1000);
};

onBeforeUnmount(() => clearInterval(timerId));

watch(
    () => form.errors.email,
    (msg) => {
        if (!msg) return;
        const match = msg.match(/(\d+)\s*seconds?/i);
        if (match) startCountdown(parseInt(match[1], 10));
    },
);

watch(
    () => form.email,
    () => {
        if (throttled.value) return;
        clearInterval(timerId);
        countdown.value = 0;
    },
);

const submit = () => {
    if (throttled.value) return;

    form.post(route("auth.web.login"), {
        preserveScroll: true,
        onFinish: () => form.reset("password"),
    });
};
</script>

<template>
    <Head title="Sign In" />

    <div
        class="min-h-screen flex items-center justify-center py-6 sm:py-10 lg:py-12 px-4 sm:px-6 lg:px-8"
        style="background-color: #ffffff; color: #4a2b2b"
    >
        <div
            class="w-full max-w-5xl rounded-lg border overflow-hidden grid grid-cols-1 lg:grid-cols-2"
            style="border-color: #f0e6e0"
        >
            <!-- LEFT: marketing panel (top banner on mobile, side panel on desktop) -->
            <div
                class="relative flex flex-col justify-between p-6 sm:p-8 lg:p-10"
                style="background-color: #fdf0f3"
            >
                <div>
                    <div class="flex items-center gap-2.5 mb-6 lg:mb-8">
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
                        class="text-2xl sm:text-3xl xl:text-4xl font-bold leading-tight tracking-tight"
                    >
                        Welcome back.
                        <br />
                        We kept your chair warm.
                    </h2>
                    <p
                        class="mt-3 sm:mt-4 max-w-sm text-sm sm:text-base leading-relaxed"
                        style="color: #7a5c5c"
                    >
                        Sign in to manage your appointments and discover our
                        latest salon services.
                    </p>
                </div>

                <!-- Illustration — hidden on mobile to keep the form prominent -->
                <img
                    src="/public/assets/images/Pic02.jpg"
                    alt="Salon Pic 02"
                    class="hidden lg:block mt-10 aspect-square w-full max-w-xs mx-auto rounded-lg object-cover"
                />

                <p class="mt-6 lg:mt-8 text-xs" style="color: #a68888">
                    &copy; {{ new Date().getFullYear() }} MI Bella Vida. All
                    rights reserved.
                </p>
            </div>

            <!-- RIGHT: form -->
            <div class="p-6 sm:p-8 lg:p-12">
                <div class="max-w-sm mx-auto">
                    <h1 class="text-2xl sm:text-3xl font-bold tracking-tight">
                        Sign in
                    </h1>
                    <p class="mt-2 text-sm" style="color: #7a5c5c">
                        Enter your credentials to access your account.
                    </p>

                    <!-- Rate-limit / error banner -->
                    <div
                        v-if="throttled || form.errors.email"
                        class="mt-5 sm:mt-6 rounded-md border flex items-start gap-3 py-3 px-4 text-sm"
                        :style="
                            throttled
                                ? 'background-color: #fdf0f3; border-color: #f4d9dd; color: #7a2f3d;'
                                : 'background-color: #fdf0f3; border-color: #f4d9dd; color: #a06b76;'
                        "
                        role="alert"
                    >
                        <i
                            :class="
                                throttled
                                    ? 'hgi hgi-stroke hgi-rounded hgi-alert-02'
                                    : 'hgi hgi-stroke hgi-rounded hgi-information-circle'
                            "
                            class="text-xl shrink-0 mt-0.5"
                        ></i>

                        <div class="flex-1 min-w-0">
                            <p
                                v-if="throttled"
                                class="font-semibold leading-tight"
                            >
                                Too many login attempts
                            </p>
                            <p v-else class="font-semibold leading-tight">
                                Sign-in failed
                            </p>

                            <p
                                class="mt-1 wrap-break-word"
                                style="opacity: 0.8"
                            >
                                {{ form.errors.email }}
                            </p>

                            <div
                                v-if="throttled"
                                class="mt-3 flex items-center gap-2 flex-wrap"
                            >
                                <span
                                    class="inline-flex items-center gap-1.5 rounded-md px-3 py-1 text-xs font-bold tabular-nums"
                                    style="
                                        background-color: #f9d9e0;
                                        color: #7a2f3d;
                                    "
                                >
                                    <i
                                        class="hgi hgi-stroke hgi-rounded hgi-clock-01"
                                    ></i>
                                    Retry in {{ countdownLabel }}
                                </span>
                                <span class="text-xs" style="opacity: 0.7">
                                    Please wait before trying again.
                                </span>
                            </div>
                        </div>
                    </div>

                    <form class="space-y-4 mt-6" @submit.prevent="submit">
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
                                    :disabled="throttled"
                                />
                            </div>
                        </div>

                        <!-- Password -->
                        <div class="flex flex-col gap-1.5">
                            <div class="flex items-center justify-between">
                                <label
                                    for="password"
                                    class="text-sm font-medium"
                                    style="color: #4a2b2b"
                                >
                                    Password
                                </label>
                                <Link
                                    :href="route('password.request.form')"
                                    class="text-xs font-medium underline underline-offset-2"
                                    style="color: #7a2f3d"
                                >
                                    Forgot password?
                                </Link>
                            </div>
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
                                    :type="showPassword ? 'text' : 'password'"
                                    placeholder="Enter your password"
                                    class="input input-bordered w-full rounded-md pl-10 pr-10"
                                    style="border-color: #ead9dc"
                                    :class="{
                                        'input-error': form.errors.password,
                                    }"
                                    autocomplete="current-password"
                                    :disabled="throttled"
                                />
                                <button
                                    type="button"
                                    class="absolute inset-y-0 right-0 flex items-center pr-3 disabled:opacity-40"
                                    style="color: #a68888"
                                    :disabled="throttled"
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
                        </div>

                        <!-- Remember me -->
                        <div class="flex items-center gap-2 pt-1">
                            <input
                                v-model="form.remember"
                                type="checkbox"
                                class="checkbox checkbox-sm rounded"
                                style="border-color: #ead9dc"
                                :disabled="throttled"
                            />
                            <span class="text-sm" style="color: #7a5c5c">
                                Remember me
                            </span>
                        </div>

                        <!-- Submit -->
                        <button
                            type="submit"
                            class="btn rounded-md w-full h-11 normal-case text-sm font-medium border-0 mt-2"
                            style="background-color: #c9a44c; color: #ffffff"
                            :disabled="form.processing || throttled"
                        >
                            <span
                                v-if="form.processing"
                                class="loading loading-spinner loading-sm"
                            ></span>
                            <span v-else-if="throttled">
                                <i
                                    class="hgi hgi-stroke hgi-rounded hgi-clock-01 mr-1"
                                ></i>
                                Try again in {{ countdownLabel }}
                            </span>
                            <span v-else>Sign in</span>
                        </button>
                    </form>

                    <p class="mt-6 text-center text-sm" style="color: #7a5c5c">
                        Don't have an account?
                        <Link
                            :href="route('register.web.index')"
                            class="font-semibold underline underline-offset-2"
                            style="color: #7a2f3d"
                        >
                            Create one
                        </Link>
                    </p>
                </div>
            </div>
        </div>
    </div>
</template>
