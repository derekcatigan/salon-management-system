<script setup>
import {
    ref,
    computed,
    watch,
    onMounted,
    onBeforeUnmount,
    nextTick,
} from "vue";

const props = defineProps({
    modelValue: { type: String, default: "" },
    placeholder: { type: String, default: "Select your birthdate" },
    minYear: { type: Number, default: 1900 },
    maxYear: {
        type: Number,
        default: () => new Date().getFullYear(),
    },
});

const emit = defineEmits(["update:modelValue"]);

const open = ref(false);
const triggerRef = ref(null);
const panelRef = ref(null);
const yearInputRef = ref(null);

const today = new Date();
today.setHours(0, 0, 0, 0);
const todayIso = toIso(today);

function toIso(d) {
    const y = d.getFullYear();
    const m = String(d.getMonth() + 1).padStart(2, "0");
    const day = String(d.getDate()).padStart(2, "0");
    return `${y}-${m}-${day}`;
}

function parseIso(iso) {
    if (!iso) return null;
    const [y, m, d] = iso.split("-").map(Number);
    if (!y || !m || !d) return null;
    return new Date(y, m - 1, d);
}

const selectedDate = computed(() => parseIso(props.modelValue));

/* Calendar state */
const viewMonth = ref(today.getMonth());
const viewYear = ref(today.getFullYear());

function syncViewToSelected() {
    if (selectedDate.value) {
        viewMonth.value = selectedDate.value.getMonth();
        viewYear.value = selectedDate.value.getFullYear();
    } else {
        // For birthdate, default to ~30 years ago for convenience
        const guess = new Date(today.getFullYear() - 30, today.getMonth(), 1);
        viewMonth.value = guess.getMonth();
        viewYear.value = guess.getFullYear();
    }
}

watch(
    () => props.modelValue,
    () => syncViewToSelected(),
    { immediate: true },
);

const monthLabel = computed(() =>
    new Date(viewYear.value, viewMonth.value, 1).toLocaleDateString("en-US", {
        month: "long",
        year: "numeric",
    }),
);

const canGoNext = computed(() => {
    const next = new Date(viewYear.value, viewMonth.value + 1, 1);
    return next <= new Date(today.getFullYear(), today.getMonth(), 1);
});

function prevMonth() {
    const d = new Date(viewYear.value, viewMonth.value - 1, 1);
    viewMonth.value = d.getMonth();
    viewYear.value = d.getFullYear();
}
function nextMonth() {
    if (!canGoNext.value) return;
    const d = new Date(viewYear.value, viewMonth.value + 1, 1);
    viewMonth.value = d.getMonth();
    viewYear.value = d.getFullYear();
}

function prevYear() {
    if (viewYear.value > props.minYear) viewYear.value -= 1;
}
function nextYear() {
    if (viewYear.value < today.getFullYear()) viewYear.value += 1;
}

/* Days grid */
const calendarCells = computed(() => {
    const first = new Date(viewYear.value, viewMonth.value, 1);
    const startWeekday = first.getDay();
    const daysInMonth = new Date(
        viewYear.value,
        viewMonth.value + 1,
        0,
    ).getDate();

    const cells = [];
    for (let i = 0; i < startWeekday; i++) {
        cells.push({ key: `empty-${i}`, empty: true });
    }
    for (let d = 1; d <= daysInMonth; d++) {
        const iso = `${viewYear.value}-${String(viewMonth.value + 1).padStart(2, "0")}-${String(d).padStart(2, "0")}`;
        cells.push({
            key: iso,
            empty: false,
            day: d,
            iso,
            isFuture: iso > todayIso,
            isSelected: iso === props.modelValue,
            isToday: iso === todayIso,
        });
    }
    return cells;
});

function selectDay(cell) {
    if (cell.empty || cell.isFuture) return;
    emit("update:modelValue", cell.iso);
    close();
}

function selectToday() {
    emit("update:modelValue", todayIso);
    close();
}

function clear() {
    emit("update:modelValue", "");
    close();
}

/* Year quick-jump */
function onYearInput(e) {
    const v = parseInt(e.target.value, 10);
    if (!v) return;
    if (v >= props.minYear && v <= today.getFullYear()) {
        viewYear.value = v;
    }
}

const decadeLabel = computed(() => {
    const start = Math.floor(viewYear.value / 10) * 10;
    return `${start}–${start + 9}`;
});

function jumpDecade(dir) {
    const currentDecadeStart = Math.floor(viewYear.value / 10) * 10;
    const target = currentDecadeStart + dir * 10;
    if (target + 9 < props.minYear || target > today.getFullYear()) return;
    viewYear.value = Math.max(
        props.minYear,
        Math.min(target, today.getFullYear()),
    );
}

/* Formatting */
const displayValue = computed(() => {
    if (!selectedDate.value) return "";
    return selectedDate.value.toLocaleDateString("en-US", {
        month: "long",
        day: "numeric",
        year: "numeric",
    });
});

const ageLabel = computed(() => {
    if (!selectedDate.value) return "";
    const d = selectedDate.value;
    let age = today.getFullYear() - d.getFullYear();
    const m = today.getMonth() - d.getMonth();
    if (m < 0 || (m === 0 && today.getDate() < d.getDate())) age--;
    if (age < 0 || age > 130) return "";
    return `${age} years old`;
});

/* Open / close */
function openPicker() {
    syncViewToSelected();
    open.value = true;
    nextTick(() => {
        panelRef.value?.focus();
    });
}
function close() {
    open.value = false;
}

/* Close on outside click */
function onDocClick(e) {
    if (!open.value) return;
    const panel = panelRef.value;
    const trigger = triggerRef.value;
    if (
        panel &&
        !panel.contains(e.target) &&
        trigger &&
        !trigger.contains(e.target)
    ) {
        close();
    }
}
function onKey(e) {
    if (e.key === "Escape" && open.value) close();
}

onMounted(() => {
    document.addEventListener("mousedown", onDocClick);
    document.addEventListener("keydown", onKey);
});
onBeforeUnmount(() => {
    document.removeEventListener("mousedown", onDocClick);
    document.removeEventListener("keydown", onKey);
});
</script>

<template>
    <div class="relative w-full">
        <!-- Trigger -->
        <button
            ref="triggerRef"
            type="button"
            class="input input-bordered w-full rounded-md flex items-center justify-between text-left"
            style="border-color: #ead9dc"
            :class="{ 'input-error': false }"
            :aria-expanded="open"
            aria-haspopup="dialog"
            aria-label="Choose your birthdate"
            @click="open ? close() : openPicker()"
        >
            <span
                class="flex items-center gap-2 truncate"
                :style="!displayValue ? 'color: #a68888;' : 'color: #4a2b2b;'"
            >
                <i
                    class="hgi hgi-stroke hgi-rounded hgi-calendar-03 text-lg shrink-0"
                    style="color: #a68888"
                ></i>
                <span class="truncate">
                    {{ displayValue || placeholder }}
                </span>
            </span>
            <i
                class="hgi hgi-stroke hgi-rounded hgi-arrow-down-01 text-sm shrink-0"
                style="color: #a68888"
                :class="{ 'rotate-180': open }"
            ></i>
        </button>

        <!-- Age feedback -->
        <p v-if="ageLabel" class="mt-1 text-xs" style="color: #7a5c5c">
            <i
                class="hgi hgi-stroke hgi-rounded hgi-information-circle mr-1"
            ></i>
            {{ ageLabel }}
        </p>

        <!-- Panel -->
        <Teleport to="body">
            <Transition
                enter-active-class="transition duration-150 ease-out"
                enter-from-class="opacity-0 scale-95"
                enter-to-class="opacity-100 scale-100"
                leave-active-class="transition duration-100 ease-in"
                leave-from-class="opacity-100 scale-100"
                leave-to-class="opacity-0 scale-95"
            >
                <div
                    v-if="open"
                    ref="panelRef"
                    tabindex="-1"
                    role="dialog"
                    aria-modal="true"
                    aria-label="Birthdate picker"
                    class="fixed inset-0 z-100 flex items-end sm:items-center justify-center sm:p-4 bg-black/30"
                    @click.self="close"
                >
                    <div
                        class="w-full sm:max-w-md max-h-[92vh] overflow-y-auto rounded-t-2xl sm:rounded-2xl shadow-2xl"
                        style="background-color: #ffffff; color: #4a2b2b"
                    >
                        <!-- Header -->
                        <div
                            class="sticky top-0 z-10 flex items-center justify-between gap-2 px-4 py-3 border-b"
                            style="
                                background-color: #fdf0f3;
                                border-color: #f0e6e0;
                            "
                        >
                            <div class="min-w-0">
                                <p
                                    class="text-[10px] uppercase tracking-wider font-medium"
                                    style="color: #a06b76"
                                >
                                    Birthdate
                                </p>
                                <p
                                    class="text-sm sm:text-base font-semibold truncate"
                                >
                                    {{ displayValue || "Pick a date" }}
                                </p>
                            </div>
                            <button
                                type="button"
                                class="btn btn-ghost btn-sm btn-circle"
                                aria-label="Close"
                                @click="close"
                            >
                                <i
                                    class="hgi hgi-stroke hgi-rounded hgi-cancel-01"
                                ></i>
                            </button>
                        </div>

                        <!-- Year / decade controls -->
                        <div class="px-4 pt-4">
                            <label
                                for="bp-year"
                                class="text-xs font-medium"
                                style="color: #7a5c5c"
                            >
                                Jump to year
                            </label>
                            <div class="mt-1 flex items-center gap-2">
                                <button
                                    type="button"
                                    class="btn btn-sm btn-outline shrink-0"
                                    aria-label="Previous decade"
                                    @click="jumpDecade(-1)"
                                >
                                    «
                                </button>
                                <input
                                    id="bp-year"
                                    ref="yearInputRef"
                                    :value="viewYear"
                                    type="number"
                                    :min="props.minYear"
                                    :max="today.getFullYear()"
                                    class="input input-bordered input-sm w-full rounded-md text-center font-semibold"
                                    style="border-color: #ead9dc"
                                    aria-label="Year"
                                    @change="onYearInput"
                                />
                                <button
                                    type="button"
                                    class="btn btn-sm btn-outline shrink-0"
                                    aria-label="Next decade"
                                    :disabled="viewYear >= today.getFullYear()"
                                    @click="jumpDecade(1)"
                                >
                                    »
                                </button>
                            </div>
                            <p class="mt-1 text-[10px]" style="color: #a68888">
                                Currently viewing {{ decadeLabel }}
                            </p>
                        </div>

                        <!-- Month / year navigation -->
                        <div
                            class="flex items-center justify-between gap-2 px-4 pt-4"
                        >
                            <button
                                type="button"
                                class="btn btn-ghost btn-sm btn-square"
                                aria-label="Previous year"
                                @click="prevYear"
                            >
                                <span class="text-xs font-bold">««</span>
                            </button>
                            <button
                                type="button"
                                class="btn btn-ghost btn-sm btn-square"
                                aria-label="Previous month"
                                @click="prevMonth"
                            >
                                <i
                                    class="hgi hgi-stroke hgi-rounded hgi-arrow-left-01"
                                ></i>
                            </button>
                            <p
                                class="text-sm sm:text-base font-semibold text-center flex-1"
                            >
                                {{ monthLabel }}
                            </p>
                            <button
                                type="button"
                                class="btn btn-ghost btn-sm btn-square"
                                aria-label="Next month"
                                :disabled="!canGoNext"
                                :class="!canGoNext ? 'opacity-30' : ''"
                                @click="nextMonth"
                            >
                                <i
                                    class="hgi hgi-stroke hgi-rounded hgi-arrow-right-01"
                                ></i>
                            </button>
                            <button
                                type="button"
                                class="btn btn-ghost btn-sm btn-square"
                                aria-label="Next year"
                                :disabled="viewYear >= today.getFullYear()"
                                :class="
                                    viewYear >= today.getFullYear()
                                        ? 'opacity-30'
                                        : ''
                                "
                                @click="nextYear"
                            >
                                <span class="text-xs font-bold">»»</span>
                            </button>
                        </div>

                        <!-- Weekdays -->
                        <div
                            class="grid grid-cols-7 gap-1 px-3 sm:px-4 pt-3 text-[11px] sm:text-xs font-medium text-center"
                            style="color: #a68888"
                        >
                            <div
                                v-for="w in [
                                    ['Sun', 'S'],
                                    ['Mon', 'M'],
                                    ['Tue', 'T'],
                                    ['Wed', 'W'],
                                    ['Thu', 'T'],
                                    ['Fri', 'F'],
                                    ['Sat', 'S'],
                                ]"
                                :key="w[0]"
                                class="py-1"
                            >
                                <span class="sm:hidden">{{ w[1] }}</span>
                                <span class="hidden sm:inline">{{ w[0] }}</span>
                            </div>
                        </div>

                        <!-- Days -->
                        <div class="grid grid-cols-7 gap-1 px-3 sm:px-4 pb-3">
                            <template
                                v-for="cell in calendarCells"
                                :key="cell.key"
                            >
                                <div v-if="cell.empty"></div>
                                <button
                                    v-else
                                    type="button"
                                    class="aspect-square rounded-md text-sm sm:text-base font-medium transition-all flex items-center justify-center"
                                    :style="
                                        cell.isSelected
                                            ? 'background-color: #c9a44c; color: #ffffff;'
                                            : cell.isFuture
                                              ? 'background-color: #f7f3f3; color: #c9b9b9; cursor: not-allowed;'
                                              : 'background-color: #ffffff; color: #4a2b2b; border: 1px solid #f0e6e0;'
                                    "
                                    :class="[
                                        !cell.isFuture && !cell.isSelected
                                            ? 'hover:border-[#c9a44c] hover:shadow-sm'
                                            : '',
                                        cell.isToday && !cell.isSelected
                                            ? 'ring-2 ring-offset-1'
                                            : '',
                                    ]"
                                    :disabled="cell.isFuture"
                                    :aria-label="`${cell.day}`"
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

                        <!-- Legend + shortcuts -->
                        <div
                            class="flex flex-wrap items-center justify-between gap-2 px-4 py-3 border-t"
                            style="
                                background-color: #fdf0f3;
                                border-color: #f0e6e0;
                            "
                        >
                            <button
                                type="button"
                                class="btn btn-sm rounded-md normal-case text-xs font-medium"
                                style="
                                    background-color: #ffffff;
                                    border: 1px solid #ead9dc;
                                    color: #4a2b2b;
                                "
                                @click="selectToday"
                            >
                                <i
                                    class="hgi hgi-stroke hgi-rounded hgi-calendar-03"
                                ></i>
                                Today
                            </button>
                            <button
                                v-if="props.modelValue"
                                type="button"
                                class="btn btn-ghost btn-sm rounded-md normal-case text-xs"
                                @click="clear"
                            >
                                Clear
                            </button>
                        </div>
                    </div>
                </div>
            </Transition>
        </Teleport>
    </div>
</template>
