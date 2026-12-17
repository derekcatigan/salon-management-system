<!-- resources\js\Pages\Website\HomeWeb.vue -->
<script setup>
import { onMounted, ref, watch } from "vue";
import { Link, usePage } from "@inertiajs/vue3";
import WebLayout from "@/Layouts/WebLayout.vue";
import PromoBanner from "@/Components/PromoBanner.vue";

defineOptions({ layout: WebLayout });

const page = usePage();
const showSuccess = ref(false);
const successMessage = ref("");

const services = [
    {
        number: "01",
        title: "Hair Styling",
        description:
            "Precision cuts, coloring, and styling tailored to the way you actually wear your hair.",
    },
    {
        number: "02",
        title: "Makeup Artistry",
        description:
            "Bridal, event, and everyday makeup using products we'd put on our own skin.",
    },
    {
        number: "03",
        title: "Nail Care",
        description:
            "Manicures, pedicures, and nail art done cleanly, calmly, and with time to do it right.",
    },
    {
        number: "04",
        title: "Spa & Massage",
        description:
            "Body treatments and massages designed to send you back out the door lighter.",
    },
];

const hours = [
    { day: "Monday – Friday", time: "9:00 AM – 7:00 PM" },
    { day: "Saturday", time: "9:00 AM – 5:00 PM" },
    { day: "Sunday", time: "Closed" },
];

const stats = [
    { value: "10", suffix: "+", label: "Years open" },
    { value: "5", suffix: "k+", label: "Customers served" },
    { value: "20", suffix: "+", label: "Expert stylists" },
];

const perks = [
    "Under a minute to book",
    "Pick any open date & time",
    "No account needed",
];

const props = defineProps({
    promos: { type: Array, default: () => [] },
});

onMounted(() => {
    const observer = new IntersectionObserver(
        (entries) => {
            entries.forEach((e) => {
                if (e.isIntersecting) {
                    e.target.classList.add("is-visible");
                    observer.unobserve(e.target);
                }
            });
        },
        { threshold: 0.12 },
    );
    document.querySelectorAll(".reveal").forEach((el) => observer.observe(el));
});

const flashSuccess = () => page.props.flash?.success ?? null;

onMounted(() => {
    if (flashSuccess()) {
        successMessage.value = flashSuccess();
        showSuccess.value = true;
        setTimeout(() => (showSuccess.value = false), 5000);
    }
});

watch(
    () => page.props.flash?.success,
    (val) => {
        if (val) {
            successMessage.value = val;
            showSuccess.value = true;
            setTimeout(() => (showSuccess.value = false), 5000);
        }
    },
);
</script>

<template>
    <div class="min-h-screen" style="background-color: #ffffff; color: #4a2b2b">
        <PromoBanner :promos="props.promos" />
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
                    class="alert rounded-lg shadow-lg border flex items-start gap-3"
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
                            Account created successfully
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

        <!-- ===================== HERO ===================== -->
        <section class="relative scroll-mt-20">
            <div class="container mx-auto px-6 lg:px-10">
                <div
                    class="grid grid-cols-1 lg:grid-cols-12 gap-10 lg:gap-16 items-center py-16 sm:py-24 lg:py-32"
                >
                    <!-- Copy -->
                    <div class="lg:col-span-7 reveal">
                        <p
                            class="text-xs uppercase tracking-[0.2em] font-medium mb-6"
                            style="color: #a68888"
                        >
                            MI Bella Vida · Beauty Salon &amp; Spa
                        </p>

                        <h1
                            class="text-4xl sm:text-5xl lg:text-6xl xl:text-7xl font-bold leading-[1.05] tracking-tight"
                        >
                            Good hair, real skin,
                            <br />
                            and an hour to yourself.
                        </h1>

                        <p
                            class="mt-6 text-base sm:text-lg max-w-xl leading-relaxed"
                            style="color: #7a5c5c"
                        >
                            A small neighborhood salon for people who want to
                            leave looking like themselves — just a better-rested
                            version. No upsells, no pretense.
                        </p>

                        <div class="mt-8 flex flex-col sm:flex-row gap-3">
                            <Link
                                :href="route('appointment.web.index')"
                                class="btn rounded-md px-6 h-12 normal-case text-sm font-medium border-0"
                                style="
                                    background-color: #c9a44c;
                                    color: #ffffff;
                                "
                            >
                                Book an appointment
                                <i
                                    class="hgi hgi-stroke hgi-rounded hgi-arrow-right-01 ml-1"
                                ></i>
                            </Link>
                            <a
                                href="#services"
                                class="btn rounded-md px-6 h-12 normal-case text-sm font-medium bg-transparent"
                                style="
                                    border: 1px solid #ead9dc;
                                    color: #4a2b2b;
                                "
                            >
                                What we do
                            </a>
                        </div>

                        <ul
                            class="mt-8 flex flex-wrap items-center gap-x-6 gap-y-2 text-sm"
                            style="color: #a68888"
                        >
                            <li class="flex items-center gap-2">
                                <i
                                    class="hgi hgi-stroke hgi-rounded hgi-checkmark-circle-02"
                                    style="color: #c9a44c"
                                ></i>
                                Certified stylists
                            </li>
                            <li class="flex items-center gap-2">
                                <i
                                    class="hgi hgi-stroke hgi-rounded hgi-checkmark-circle-02"
                                    style="color: #c9a44c"
                                ></i>
                                Premium products only
                            </li>
                            <li class="flex items-center gap-2">
                                <i
                                    class="hgi hgi-stroke hgi-rounded hgi-checkmark-circle-02"
                                    style="color: #c9a44c"
                                ></i>
                                Quiet, unhurried rooms
                            </li>
                        </ul>
                    </div>

                    <!-- Image placeholder -->
                    <div class="lg:col-span-5 reveal">
                        <img
                            src="/public/assets/images/Pic05.jpg"
                            alt="Salon Pic 05"
                            class="aspect-4/5 w-full max-w-md mx-auto rounded-lg flex items-center justify-center"
                        />
                    </div>
                </div>
            </div>
        </section>

        <!-- ===================== BOOKING BAR ===================== -->
        <section
            id="book"
            class="scroll-mt-24"
            style="background-color: #fdf0f3"
        >
            <div class="container mx-auto px-6 lg:px-10">
                <div
                    class="grid grid-cols-1 lg:grid-cols-12 gap-8 lg:gap-12 py-14 sm:py-16 items-center"
                >
                    <div class="lg:col-span-7 reveal">
                        <p
                            class="text-xs uppercase tracking-[0.2em] font-medium mb-3"
                            style="color: #a06b76"
                        >
                            Reservations
                        </p>
                        <h2
                            class="text-2xl sm:text-3xl lg:text-4xl font-bold tracking-tight leading-tight"
                        >
                            Ready when you are.
                        </h2>
                        <p
                            class="mt-3 max-w-lg leading-relaxed"
                            style="color: #7a5c5c"
                        >
                            Pick a service and a time that works. We'll confirm
                            within a few hours — usually sooner.
                        </p>

                        <ul
                            class="mt-6 flex flex-wrap gap-x-6 gap-y-2 text-sm"
                            style="color: #a68888"
                        >
                            <li
                                v-for="perk in perks"
                                :key="perk"
                                class="flex items-center gap-2"
                            >
                                <i
                                    class="hgi hgi-stroke hgi-rounded hgi-checkmark-circle-02"
                                    style="color: #c9a44c"
                                ></i>
                                {{ perk }}
                            </li>
                        </ul>
                    </div>

                    <div class="lg:col-span-5 lg:text-right reveal">
                        <Link
                            :href="route('appointment.web.index')"
                            class="btn rounded-md px-8 h-12 normal-case text-sm font-medium border-0"
                            style="background-color: #c9a44c; color: #ffffff"
                        >
                            Start booking
                            <i
                                class="hgi hgi-stroke hgi-rounded hgi-arrow-right-01 ml-1"
                            ></i>
                        </Link>
                    </div>
                </div>
            </div>
        </section>

        <!-- ===================== SERVICES ===================== -->
        <section id="services" class="scroll-mt-24">
            <div class="container mx-auto px-6 lg:px-10 py-16 sm:py-24">
                <div class="grid grid-cols-1 lg:grid-cols-12 gap-10 mb-12">
                    <div class="lg:col-span-5 reveal">
                        <p
                            class="text-xs uppercase tracking-[0.2em] font-medium mb-3"
                            style="color: #a68888"
                        >
                            What we do
                        </p>
                        <h2
                            class="text-3xl sm:text-4xl lg:text-5xl font-bold tracking-tight leading-tight"
                        >
                            Four things done well.
                        </h2>
                    </div>
                    <div class="lg:col-span-7 reveal">
                        <p
                            class="text-base sm:text-lg leading-relaxed lg:pt-3 max-w-2xl"
                            style="color: #7a5c5c"
                        >
                            We keep the menu short on purpose — so the people
                            behind the chair actually get good at what they do.
                            Every service below is something we'd book for
                            ourselves.
                        </p>
                    </div>
                </div>

                <div
                    class="grid grid-cols-1 md:grid-cols-2 border-t"
                    style="border-color: #f0e6e0"
                >
                    <div
                        v-for="(service, idx) in services"
                        :key="service.title"
                        class="group py-8 sm:py-10 border-b"
                        style="border-color: #f0e6e0"
                        :class="
                            idx % 2 === 0
                                ? 'md:pr-10 lg:pr-16 md:border-r'
                                : 'md:pl-10 lg:pl-16'
                        "
                    >
                        <div class="flex items-start gap-5 reveal">
                            <span
                                class="text-xs font-mono pt-1 shrink-0"
                                style="color: #c9a44c"
                            >
                                {{ service.number }}
                            </span>
                            <div class="min-w-0">
                                <h3
                                    class="text-xl sm:text-2xl font-semibold tracking-tight"
                                >
                                    {{ service.title }}
                                </h3>
                                <p
                                    class="mt-2 leading-relaxed"
                                    style="color: #7a5c5c"
                                >
                                    {{ service.description }}
                                </p>
                                <Link
                                    :href="route('appointment.web.index')"
                                    class="mt-4 inline-flex items-center gap-1 text-sm font-medium underline underline-offset-4 transition-colors"
                                    style="
                                        color: #7a2f3d;
                                        text-decoration-color: #ead9dc;
                                    "
                                >
                                    Book this
                                    <i
                                        class="hgi hgi-stroke hgi-rounded hgi-arrow-right-01"
                                    ></i>
                                </Link>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Wide image -->
                <img
                    src="/public/assets/images/Pic04.jpg"
                    alt="Salon Pic"
                    class="mt-14 aspect-16/6 w-full rounded-lg flex items-center justify-center reveal"
                />
            </div>
        </section>

        <!-- ===================== ABOUT ===================== -->
        <section
            id="about"
            class="scroll-mt-24"
            style="background-color: #fdf0f3"
        >
            <div class="container mx-auto px-6 lg:px-10 py-16 sm:py-24">
                <div
                    class="grid grid-cols-1 lg:grid-cols-12 gap-10 lg:gap-16 items-start"
                >
                    <!-- Left: image + stats -->
                    <div class="lg:col-span-5 order-2 lg:order-1 reveal">
                        <img
                            src="/public/assets/images/Pic02.jpg"
                            alt="Salon Pic"
                            class="aspect-square w-full rounded-lg flex items-center justify-center"
                        />

                        <div
                            class="mt-6 grid grid-cols-3 border-t"
                            style="border-color: #f4d9dd"
                        >
                            <div
                                v-for="(stat, i) in stats"
                                :key="stat.label"
                                class="py-4 pr-4"
                                :class="i !== 0 ? 'pl-4' : ''"
                                :style="
                                    i !== 0
                                        ? 'border-left: 1px solid #f4d9dd;'
                                        : ''
                                "
                            >
                                <p
                                    class="text-2xl sm:text-3xl font-bold tracking-tight"
                                >
                                    {{ stat.value
                                    }}<span style="color: #c9a44c">{{
                                        stat.suffix
                                    }}</span>
                                </p>
                                <p
                                    class="text-xs mt-1 leading-tight"
                                    style="color: #a68888"
                                >
                                    {{ stat.label }}
                                </p>
                            </div>
                        </div>
                    </div>

                    <!-- Right: copy -->
                    <div class="lg:col-span-7 order-1 lg:order-2 reveal">
                        <p
                            class="text-xs uppercase tracking-[0.2em] font-medium mb-3"
                            style="color: #a06b76"
                        >
                            About the salon
                        </p>
                        <h2
                            class="text-3xl sm:text-4xl lg:text-5xl font-bold tracking-tight leading-tight"
                        >
                            A small team that
                            <br />
                            takes its time.
                        </h2>

                        <div
                            class="mt-6 space-y-4 leading-relaxed"
                            style="color: #7a5c5c"
                        >
                            <p>
                                MI Bella Vida opened with one idea: beauty work
                                should feel like care, not a transaction. Every
                                appointment starts with a conversation — not a
                                script — and ends when we're both happy with the
                                result.
                            </p>
                            <p>
                                We keep the chairs limited, the products
                                professional-grade, and the day unhurried. The
                                result is a room that feels like a good friend's
                                apartment — but with better lighting.
                            </p>
                        </div>

                        <!-- Opening hours -->
                        <div class="mt-10">
                            <h3
                                class="text-xs uppercase tracking-[0.2em] font-medium mb-4"
                                style="color: #a68888"
                            >
                                Opening hours
                            </h3>
                            <div class="border-t" style="border-color: #f4d9dd">
                                <div
                                    v-for="h in hours"
                                    :key="h.day"
                                    class="flex items-center justify-between border-b py-3 text-sm"
                                    style="border-color: #f4d9dd"
                                >
                                    <span style="color: #a68888">{{
                                        h.day
                                    }}</span>
                                    <span class="font-medium">{{
                                        h.time
                                    }}</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </div>
</template>

<style scoped>
.reveal {
    opacity: 0;
    transform: translateY(16px);
    transition:
        opacity 0.6s ease,
        transform 0.6s ease;
}
.reveal.is-visible {
    opacity: 1;
    transform: translateY(0);
}

html {
    scroll-behavior: smooth;
    scroll-padding-top: 5rem;
}

@media (prefers-reduced-motion: reduce) {
    .reveal {
        opacity: 1;
        transform: none;
        transition: none;
    }
    html {
        scroll-behavior: auto;
    }
}
</style>
