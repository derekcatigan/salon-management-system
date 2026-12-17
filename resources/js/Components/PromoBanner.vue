<!-- resources\js\Components\PromoBanner.vue -->
<script setup>
defineProps({
    promos: { type: Array, default: () => [] },
});

function formatValue(p) {
    return p.type === "percentage"
        ? `${p.value}% OFF`
        : `₱${Number(p.value).toLocaleString("en-PH")} OFF`;
}
</script>

<template>
    <div
        v-if="promos.length"
        class="border-y"
        style="background-color: #fdf0f3; border-color: #f4d9dd"
    >
        <div class="container mx-auto px-4 sm:px-6 lg:px-10 py-3">
            <div class="flex items-center gap-3 overflow-x-auto">
                <span
                    class="text-xs font-semibold uppercase tracking-wider shrink-0"
                    style="color: #7a2f3d"
                >
                    <i
                        class="hgi hgi-stroke hgi-rounded hgi-ticket-01 mr-1"
                    ></i>
                    Promos
                </span>
                <div class="flex gap-2 shrink-0">
                    <div
                        v-for="p in promos"
                        :key="p.id"
                        class="rounded-md border px-3 py-1.5 text-xs whitespace-nowrap"
                        style="background-color: #ffffff; border-color: #f4d9dd"
                    >
                        <span class="font-semibold" style="color: #7a2f3d">{{
                            formatValue(p)
                        }}</span>
                        <span class="mx-1.5 opacity-40">·</span>
                        <span style="color: #7a5c5c">{{ p.title }}</span>
                        <span
                            v-if="p.code"
                            class="ml-1.5 rounded px-1.5 py-0.5 text-[10px] font-mono"
                            style="background-color: #fdf0f3; color: #a06b76"
                        >
                            {{ p.code }}
                        </span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
