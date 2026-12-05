<!-- resources\js\Pages\Website\ForgotPasswordWeb.vue -->
<script setup>
import { ref } from "vue";
import { Head, Link, useForm } from "@inertiajs/vue3";
import WebLayout from "@/Layouts/WebLayout.vue";

defineOptions({ layout: WebLayout });

const form = useForm({ email: "" });

const submit = () => {
    form.post(route("password.email"), {
        preserveScroll: true,
        onFinish: () => form.reset("email"),
    });
};
</script>

<template>
    <Head title="Forgot Password" />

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

            <h1 class="text-2xl font-bold tracking-tight">Forgot password?</h1>
            <p class="mt-2 text-sm" style="color: #7a5c5c">
                Enter your account email and we'll generate a 6-digit code to
                verify it's really you.
            </p>

            <form class="mt-6 space-y-4" @submit.prevent="submit">
                <div class="flex flex-col gap-1.5">
                    <label for="email" class="text-sm font-medium">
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
                            :class="{ 'input-error': form.errors.email }"
                            autocomplete="email"
                            :disabled="form.processing"
                        />
                    </div>
                    <p v-if="form.errors.email" class="text-error text-xs">
                        {{ form.errors.email }}
                    </p>
                </div>

                <button
                    type="submit"
                    class="btn rounded-md w-full h-11 normal-case text-sm font-medium border-0"
                    style="background-color: #c9a44c; color: #ffffff"
                    :disabled="form.processing"
                >
                    <span
                        v-if="form.processing"
                        class="loading loading-spinner loading-sm"
                    ></span>
                    <span v-else>Generate code</span>
                </button>
            </form>

            <p class="mt-6 text-center text-sm" style="color: #7a5c5c">
                Remembered it?
                <Link
                    :href="route('auth.web.index')"
                    class="font-semibold underline underline-offset-2"
                    style="color: #7a2f3d"
                >
                    Back to sign in
                </Link>
            </p>
        </div>
    </div>
</template>
