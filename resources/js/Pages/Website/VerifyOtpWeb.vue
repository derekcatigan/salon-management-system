<!-- resources/js/Pages/Website/VerifyOtpWeb.vue -->
<script setup>
import { ref, computed, watch, onBeforeUnmount } from "vue";
import { Head, Link, router, useForm, usePage } from "@inertiajs/vue3";
import WebLayout from "@/Layouts/WebLayout.vue";

defineOptions({ layout: WebLayout });

const props = defineProps({
    email: { type: String, default: "" },
    demo_otp: { type: String, default: null },
    demo_otp_expires_in: { type: Number, default: 0 },
    otp_id: { type: String, default: null },
});

const page = usePage();

const form = useForm({
    email: props.email,
    otp: "",
});

/* ---------------- Demo OTP display ---------------- */
/* Prefer the prop (survives refresh); fall back to flash (immediate redirect). */
const demoOtp = computed(
    () => props.demo_otp ?? page.props.flash?.demo_otp ?? null,
);

const initialExpiresIn = computed(() =>
    Number(
        props.demo_otp_expires_in || page.props.flash?.demo_otp_expires_in || 0,
    ),
);

const expiresIn = ref(initialExpiresIn.value);
let timer = null;

function startTimer(seconds) {
    clearInterval(timer);
    expiresIn.value = Math.max(0, seconds);
    if (expiresIn.value <= 0) return;

    timer = setInterval(() => {
        expiresIn.value = Math.max(0, expiresIn.value - 1);
        if (expiresIn.value === 0) clearInterval(timer);
    }, 1000);
}

watch(
    () => initialExpiresIn.value,
    (val) => {
        if (typeof val === "number" && val > 0) startTimer(val);
    },
    { immediate: true },
);

onBeforeUnmount(() => clearInterval(timer));

const minutesLeft = computed(() => Math.floor(expiresIn.value / 60));
const secondsLeft = computed(() =>
    String(expiresIn.value % 60).padStart(2, "0"),
);

/* ---------------- Submit OTP ---------------- */
const submit = () => {
    form.post(route("password.otp.verify"), {
        preserveScroll: true,
        onFinish: () => {
            form.otp = "";
        },
    });
};

/* ---------------- Resend ---------------- */
const resending = ref(false);

const resend = () => {
    if (resending.value) return;
    resending.value = true;

    router.post(
        route("password.email"),
        { email: form.email },
        {
            preserveScroll: true,
            onFinish: () => {
                resending.value = false;
            },
            onError: () => {
                resending.value = false;
            },
        },
    );
};
</script>

<template>
    <Head title="Verify Code" />

    <div
        class="min-h-screen flex items-center justify-center py-12 px-4 sm:px-6 lg:px-8"
        style="background-color: #ffffff; color: #4a2b2b"
    >
        <div
            class="w-full max-w-md rounded-lg border p-6 sm:p-8"
            style="border-color: #f0e6e0"
        >
            <div class="flex items-center gap-2.5 mb-6">
                <img
                    src="/public/assets/logos/SalonLogo.jpg"
                    alt="Salon Logo"
                    class="w-9 h-9 rounded-md shrink-0"
                />
                <span class="text-base font-semibold tracking-tight">
                    MI Bella Vida
                </span>
            </div>

            <h1 class="text-2xl font-bold tracking-tight">Enter the code</h1>
            <p class="mt-2 text-sm" style="color: #7a5c5c">
                We generated a 6-digit code for
                <span class="font-medium">{{ form.email }}</span
                >.
            </p>

            <!-- Demo OTP display -->
            <div
                v-if="demoOtp"
                class="mt-4 rounded-md border p-3 text-sm flex items-start gap-2"
                style="
                    background-color: #fdf0f3;
                    border-color: #f4d9dd;
                    color: #7a2f3d;
                "
            >
                <i
                    class="hgi hgi-stroke hgi-rounded hgi-information-circle text-lg shrink-0 mt-0.5"
                ></i>
                <div class="flex-1 min-w-0">
                    <p class="font-semibold leading-tight">Demo mode</p>
                    <p class="text-xs mt-1 opacity-80">
                        In production the code would be emailed. For this demo,
                        the generated code is:
                    </p>
                    <p
                        class="mt-2 font-mono font-bold text-xl tracking-[0.4em] tabular-nums"
                    >
                        {{ demoOtp }}
                    </p>
                    <p v-if="expiresIn > 0" class="mt-1 text-[11px] opacity-70">
                        Expires in {{ minutesLeft }}:{{ secondsLeft }}
                    </p>
                </div>
            </div>

            <!-- Info banner (e.g. "if registered, code generated") -->
            <div
                v-else-if="page.props.flash?.info"
                class="mt-4 rounded-md border p-3 text-xs flex items-start gap-2"
                style="
                    background-color: #f7f7f8;
                    border-color: #ead9dc;
                    color: #4a2b2b;
                "
            >
                <i
                    class="hgi hgi-stroke hgi-rounded hgi-information-circle text-lg shrink-0 mt-0.5"
                ></i>
                <span>{{ page.props.flash.info }}</span>
            </div>

            <form class="mt-6 space-y-4" @submit.prevent="submit">
                <div class="flex flex-col gap-1.5">
                    <label for="otp" class="text-sm font-medium">
                        Verification code
                    </label>
                    <input
                        id="otp"
                        v-model="form.otp"
                        type="text"
                        inputmode="numeric"
                        maxlength="6"
                        autocomplete="one-time-code"
                        placeholder="000000"
                        class="input input-bordered w-full rounded-md text-center font-mono text-xl tracking-[0.4em]"
                        style="border-color: #ead9dc"
                        :class="{ 'input-error': form.errors.otp }"
                        :disabled="form.processing"
                    />
                    <p v-if="form.errors.otp" class="text-error text-xs">
                        {{ form.errors.otp }}
                    </p>
                    <p v-if="form.errors.email" class="text-error text-xs">
                        {{ form.errors.email }}
                    </p>
                </div>

                <button
                    type="submit"
                    class="btn rounded-md w-full h-11 normal-case text-sm font-medium border-0"
                    style="background-color: #c9a44c; color: #ffffff"
                    :disabled="form.processing || form.otp.length !== 6"
                >
                    <span
                        v-if="form.processing"
                        class="loading loading-spinner loading-sm"
                    ></span>
                    <span v-else>Verify code</span>
                </button>

                <div class="flex items-center justify-between text-xs">
                    <button
                        type="button"
                        class="underline underline-offset-2 disabled:opacity-50"
                        style="color: #7a2f3d"
                        :disabled="resending"
                        @click="resend"
                    >
                        Resend code
                    </button>
                    <Link
                        :href="route('password.request.form')"
                        class="underline underline-offset-2"
                        style="color: #7a2f3d"
                    >
                        Change email
                    </Link>
                </div>
            </form>
        </div>
    </div>
</template>
