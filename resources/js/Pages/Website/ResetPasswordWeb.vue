<!-- resources\js\Pages\Website\ResetPasswordWeb.vue -->
<script setup>
import { ref } from "vue";
import { Head, useForm } from "@inertiajs/vue3";
import WebLayout from "@/Layouts/WebLayout.vue";

defineOptions({ layout: WebLayout });

const props = defineProps({
    email: { type: String, default: "" },
});

const showPassword = ref(false);
const showConfirm = ref(false);

const form = useForm({
    email: props.email,
    password: "",
    password_confirmation: "",
});

const submit = () => {
    form.post(window.location.href, {
        preserveScroll: true,
        onFinish: () => form.reset("password", "password_confirmation"),
    });
};
</script>

<template>
    <Head title="Reset Password" />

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

            <h1 class="text-2xl font-bold tracking-tight">
                Set a new password
            </h1>
            <p class="mt-2 text-sm" style="color: #7a5c5c">
                Choose a strong password for
                <span class="font-medium">{{ form.email }}</span
                >.
            </p>

            <form class="mt-6 space-y-4" @submit.prevent="submit">
                <div class="flex flex-col gap-1.5">
                    <label for="password" class="text-sm font-medium">
                        New password
                    </label>
                    <div class="relative">
                        <input
                            id="password"
                            v-model="form.password"
                            :type="showPassword ? 'text' : 'password'"
                            placeholder="At least 8 characters"
                            class="input input-bordered w-full rounded-md pr-10"
                            style="border-color: #ead9dc"
                            :class="{ 'input-error': form.errors.password }"
                            autocomplete="new-password"
                            :disabled="form.processing"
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
                    <p v-if="form.errors.password" class="text-error text-xs">
                        {{ form.errors.password }}
                    </p>
                </div>

                <div class="flex flex-col gap-1.5">
                    <label
                        for="password_confirmation"
                        class="text-sm font-medium"
                    >
                        Confirm new password
                    </label>
                    <div class="relative">
                        <input
                            id="password_confirmation"
                            v-model="form.password_confirmation"
                            :type="showConfirm ? 'text' : 'password'"
                            placeholder="Re-enter your new password"
                            class="input input-bordered w-full rounded-md pr-10"
                            style="border-color: #ead9dc"
                            autocomplete="new-password"
                            :disabled="form.processing"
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
                    <span v-else>Reset password</span>
                </button>
            </form>
        </div>
    </div>
</template>
