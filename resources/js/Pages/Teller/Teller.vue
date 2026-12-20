<!-- resources/js/Pages/Teller/Teller.vue -->
<script setup>
import { ref, computed } from "vue";
import { router, usePage } from "@inertiajs/vue3";
import { toast } from "vue-sonner";
import Layout from "@/Layouts/Layout.vue";

defineOptions({ layout: Layout });

const props = defineProps({
    services: { type: Array, required: true },
    products: { type: Array, required: true },
    confirmedAppointments: { type: Array, default: () => [] },
    recentSales: { type: Array, required: true },
    promos: { type: Array, default: () => [] },
    stats: { type: Object, required: true },
});

const page = usePage();

/* Drawer state */
const hasDrawerCount = computed(() => props.stats.has_drawer_count);
const expectedDrawer = computed(() => props.stats.expected_drawer ?? 0);
const countedAmount = computed(() => props.stats.counted_amount ?? 0);
const variance = computed(() => props.stats.variance ?? 0);
const varianceState = computed(() => props.stats.variance_state ?? "uncounted");

const cashSalesNet = computed(() => props.stats.cash_sales_net ?? 0);
const cashInTotal = computed(() => props.stats.cash_in_total ?? 0);
const cashOutTotal = computed(() => props.stats.cash_out_total ?? 0);

const varianceLabel = computed(() => {
    switch (varianceState.value) {
        case "balanced":
            return "Balanced";
        case "over":
            return "Over";
        case "short":
            return "Short";
        default:
            return "Not yet counted";
    }
});

const varianceClass = computed(() => {
    switch (varianceState.value) {
        case "balanced":
            return "text-success";
        case "over":
            return "text-info";
        case "short":
            return "text-error";
        default:
            return "text-warning";
    }
});

const varianceBadgeClass = computed(() => {
    switch (varianceState.value) {
        case "balanced":
            return "badge-success";
        case "over":
            return "badge-info";
        case "short":
            return "badge-error";
        default:
            return "badge-warning";
    }
});

/* Catalog tabs + search */
const tab = ref("services");
const search = ref("");

const filteredServices = computed(() => {
    const q = search.value.trim().toLowerCase();
    if (!q) return props.services;
    return props.services.filter(
        (s) =>
            s.name.toLowerCase().includes(q) ||
            s.category.toLowerCase().includes(q),
    );
});

const filteredProducts = computed(() => {
    const q = search.value.trim().toLowerCase();
    if (!q) return props.products;
    return props.products.filter(
        (p) =>
            p.name.toLowerCase().includes(q) ||
            p.sku.toLowerCase().includes(q) ||
            (p.brand ?? "").toLowerCase().includes(q),
    );
});

const filteredAppointments = computed(() => {
    const q = search.value.trim().toLowerCase();
    if (!q) return props.confirmedAppointments;
    return props.confirmedAppointments.filter(
        (b) =>
            b.reference_no.toLowerCase().includes(q) ||
            b.full_name.toLowerCase().includes(q) ||
            b.service_name.toLowerCase().includes(q),
    );
});

/* Cart */
const cart = ref([]);
const bookingIds = ref([]);

function addToCart(item, type) {
    const key = `${type}:${item.id}`;
    const existing = cart.value.find((c) => c.key === key);

    if (existing) {
        if (type === "product" && existing.quantity >= item.stock) {
            toast.error(`Only ${item.stock} ${item.unit} in stock.`);
            return;
        }
        existing.quantity++;
    } else {
        cart.value.push({
            key,
            item_type: type,
            item_id: item.id,
            name: item.name,
            sku: item.sku ?? null,
            price: item.price,
            quantity: 1,
            max: type === "product" ? item.stock : null,
            unit: item.unit ?? null,
        });
    }
}

function addAppointmentToCart(booking) {
    if (cart.value.some((c) => c.key === `booking:${booking.id}`)) {
        toast.info("This appointment is already in the cart.");
        return;
    }

    cart.value.push({
        key: `booking:${booking.id}`,
        item_type: "service",
        item_id: booking.service_id ?? booking.id,
        booking_id: booking.id,
        name: `${booking.service_name} · ${booking.full_name}`,
        sku: booking.reference_no,
        price: booking.service_price,
        quantity: 1,
        max: 1,
        unit: null,
    });

    bookingIds.value.push(booking.id);
    showConfirmedModal.value = false;
    toast.success("Appointment added to cart.");
}

function increment(item) {
    if (item.booking_id) return;
    if (item.max && item.quantity >= item.max) {
        toast.error(`Only ${item.max} left.`);
        return;
    }
    item.quantity++;
}

function decrement(item) {
    if (item.booking_id) {
        removeItem(item);
        return;
    }
    if (item.quantity > 1) item.quantity--;
    else removeItem(item);
}

function removeItem(item) {
    if (item.booking_id) {
        bookingIds.value = bookingIds.value.filter(
            (id) => id !== item.booking_id,
        );
    }
    cart.value = cart.value.filter((c) => c.key !== item.key);
}

/* Promo logic — mirrors the server for live cart preview */
function promoApplies(promo, itemType, itemId) {
    if (promo.applies_to === "all") return true;
    if (promo.applies_to !== itemType) return false;
    if (!promo.targets?.length) return true;
    return promo.targets.some(
        (t) => t.target_type === itemType && t.target_id === itemId,
    );
}

function bestPromoFor(item) {
    const itemType = item.item_type === "service" ? "service" : "product";
    const itemId = item.item_id;

    let best = null;
    let bestDiscount = 0;

    for (const promo of props.promos) {
        if (!promoApplies(promo, itemType, itemId)) continue;

        const base = item.price * item.quantity;
        let d = 0;
        if (promo.type === "percentage") {
            d = (base * Number(promo.value)) / 100;
        } else {
            d = Number(promo.value);
        }
        if (promo.max_discount) {
            d = Math.min(d, Number(promo.max_discount));
        }
        if (promo.min_amount && base < Number(promo.min_amount)) {
            d = 0;
        }
        if (d > bestDiscount) {
            bestDiscount = d;
            best = promo;
        }
    }

    return { promo: best, discount: Math.round(bestDiscount * 100) / 100 };
}

function lineDiscount(item) {
    return bestPromoFor(item).discount;
}

function lineTotal(item) {
    return (
        Math.round((item.price * item.quantity - lineDiscount(item)) * 100) /
        100
    );
}

const subtotal = computed(() =>
    cart.value.reduce((sum, c) => sum + lineTotal(c), 0),
);

const promoDiscountTotal = computed(
    () =>
        Math.round(
            cart.value.reduce((sum, c) => sum + lineDiscount(c), 0) * 100,
        ) / 100,
);

const subtotalBeforePromo = computed(
    () =>
        Math.round(
            cart.value.reduce((sum, c) => sum + c.price * c.quantity, 0) * 100,
        ) / 100,
);

/* Clear cart modal */
const showClearCartModal = ref(false);

function openClearCartModal() {
    if (!cart.value.length) return;
    showClearCartModal.value = true;
}
function closeClearCartModal() {
    showClearCartModal.value = false;
}
function confirmClearCart() {
    cart.value = [];
    bookingIds.value = [];
    showClearCartModal.value = false;
}

/* Confirmed appointments modal */
const showConfirmedModal = ref(false);

function openConfirmedModal() {
    if (!props.confirmedAppointments.length) {
        toast.info("No confirmed appointments right now.");
        return;
    }
    showConfirmedModal.value = true;
}
function closeConfirmedModal() {
    showConfirmedModal.value = false;
}

/* Recent sales modal */
const showRecentSalesModal = ref(false);

function openRecentSalesModal() {
    if (!props.recentSales.length) {
        toast.info("No sales yet today.");
        return;
    }
    showRecentSalesModal.value = true;
}
function closeRecentSalesModal() {
    showRecentSalesModal.value = false;
}

/* Checkout modal */
const showCheckout = ref(false);
const discount = ref(0);
const percentageDiscount = ref(0);
const referralName = ref("");
const referralDiscount = ref(0);
const commission = ref(0);
const commissionType = ref("fixed");
const commissionNote = ref("");
const amountPaid = ref(0);
const paymentMethod = ref("cash");
const notes = ref("");
const showDenominationStep = ref(false);

const denominations = [1000, 500, 200, 100, 50, 20, 10, 5, 1];
const denominationInputs = ref(
    Object.fromEntries(denominations.map((d) => [d, 0])),
);

/* Discount chain (mirrors server) */
const percentageDiscountAmount = computed(() => {
    const pct = Number(percentageDiscount.value || 0);
    if (pct <= 0) return 0;
    const amount = (subtotal.value * pct) / 100;
    return Math.round(Math.min(amount, subtotal.value) * 100) / 100;
});

const afterPercentage = computed(
    () =>
        Math.round((subtotal.value - percentageDiscountAmount.value) * 100) /
        100,
);

const referralDiscountAmount = computed(() => {
    const r = Number(referralDiscount.value || 0);
    if (r <= 0) return 0;
    return Math.round(Math.min(r, afterPercentage.value) * 100) / 100;
});

const afterReferral = computed(
    () =>
        Math.round(
            (afterPercentage.value - referralDiscountAmount.value) * 100,
        ) / 100,
);

const manualDiscountAmount = computed(() => {
    const d = Number(discount.value || 0);
    if (d <= 0) return 0;
    return Math.round(Math.min(d, afterReferral.value) * 100) / 100;
});

const total = computed(() =>
    Math.max(
        0,
        Math.round((afterReferral.value - manualDiscountAmount.value) * 100) /
            100,
    ),
);

const totalDiscountAmount = computed(
    () =>
        Math.round(
            (promoDiscountTotal.value +
                percentageDiscountAmount.value +
                referralDiscountAmount.value +
                manualDiscountAmount.value) *
                100,
        ) / 100,
);

const commissionAmount = computed(() => {
    const c = Number(commission.value || 0);
    if (c <= 0) return 0;
    if (commissionType.value === "percentage") {
        return Math.round(((total.value * c) / 100) * 100) / 100;
    }
    return Math.round(c * 100) / 100;
});

const change = computed(() =>
    Math.max(
        0,
        Math.round((Number(amountPaid.value || 0) - total.value) * 100) / 100,
    ),
);

const denominationTotal = computed(() =>
    denominations.reduce(
        (sum, d) => sum + d * Number(denominationInputs.value[d] || 0),
        0,
    ),
);

function openCheckout() {
    if (!cart.value.length) {
        toast.error("Cart is empty.");
        return;
    }
    if (!props.stats.has_beginning) {
        toast.error("Record your cash beginning before proceeding.");
        return;
    }
    discount.value = 0;
    percentageDiscount.value = 0;
    referralName.value = "";
    referralDiscount.value = 0;
    commission.value = 0;
    commissionType.value = "fixed";
    commissionNote.value = "";
    amountPaid.value = 0;
    paymentMethod.value = "cash";
    notes.value = "";
    showDenominationStep.value = false;
    denominationInputs.value = Object.fromEntries(
        denominations.map((d) => [d, 0]),
    );
    showCheckout.value = true;
}

function closeCheckout() {
    showCheckout.value = false;
}

function submitCheckout() {
    if (
        paymentMethod.value === "cash" &&
        Number(amountPaid.value) < total.value
    ) {
        toast.error("Amount paid is less than the total.");
        return;
    }

    const payload = {
        items: cart.value
            .filter((c) => !c.booking_id)
            .map((c) => ({
                item_type: c.item_type,
                item_id: c.item_id,
                quantity: c.quantity,
            })),
        booking_ids: bookingIds.value,
        discount: Number(discount.value || 0),
        percentage_discount: Number(percentageDiscount.value || 0),
        referral_discount: Number(referralDiscount.value || 0),
        referral_name: referralName.value || null,
        commission: Number(commission.value || 0),
        commission_type: commissionType.value,
        commission_note: commissionNote.value || null,
        amount_paid:
            paymentMethod.value === "cash"
                ? Number(amountPaid.value || 0)
                : total.value,
        payment_method: paymentMethod.value,
        notes: notes.value || null,
        denomination:
            paymentMethod.value === "cash" && showDenominationStep.value
                ? denominationInputs.value
                : null,
        applied_promos: cart.value
            .filter((c) => lineDiscount(c) > 0)
            .map((c) => ({
                code: bestPromoFor(c).promo.code,
                title: bestPromoFor(c).promo.title,
                amount: lineDiscount(c),
            })),
    };

    if (!payload.items.length && !payload.booking_ids.length) {
        toast.error("Cart is empty.");
        return;
    }

    router.post(route("teller.checkout"), payload, {
        preserveScroll: true,
        onSuccess: () => {
            cart.value = [];
            bookingIds.value = [];
            showCheckout.value = false;
            const saleId = page.props.flash?.receipt_sale_id;
            if (saleId) openReceipt(saleId);
        },
        onError: (errors) => {
            Object.values(errors).forEach((e) => toast.error(e));
        },
    });
}

/* Receipt modal */
const showReceipt = ref(false);
const receiptData = ref(null);
const loadingReceipt = ref(false);
const receiptSaleId = ref(null);

async function openReceipt(saleId) {
    receiptSaleId.value = saleId;
    showReceipt.value = true;
    loadingReceipt.value = true;

    try {
        const res = await window.axios.get(route("teller.receipt", saleId), {
            headers: { Accept: "application/json" },
        });
        receiptData.value = res.data;
    } catch (e) {
        toast.error("Failed to load receipt.");
        showReceipt.value = false;
    } finally {
        loadingReceipt.value = false;
    }
}

function closeReceipt() {
    showReceipt.value = false;
    receiptData.value = null;
    receiptSaleId.value = null;
    router.reload({
        preserveScroll: true,
        only: ["recentSales", "stats", "confirmedAppointments"],
    });
}

function printReceipt() {
    if (!receiptData.value?.reference_no) return;
    const saleId = receiptSaleId.value;
    if (!saleId) return;
    window.open(
        route("teller.receipt.print", saleId),
        "_blank",
        "width=400,height=700,noopener,noreferrer",
    );
}

/* Denomination modal */
const showDenominationModal = ref(false);
const denominationType = ref("cash_in");
const manualDenomination = ref(
    Object.fromEntries(denominations.map((d) => [d, 0])),
);

function openDenomination(type) {
    denominationType.value = type;
    manualDenomination.value = Object.fromEntries(
        denominations.map((d) => [d, 0]),
    );
    showDenominationModal.value = true;
}

const manualDenominationTotal = computed(() =>
    denominations.reduce(
        (sum, d) => sum + d * Number(manualDenomination.value[d] || 0),
        0,
    ),
);

function submitDenomination() {
    router.post(
        route("teller.denomination"),
        {
            type: denominationType.value,
            breakdown: manualDenomination.value,
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                showDenominationModal.value = false;
                router.reload({ preserveScroll: true, only: ["stats"] });
            },
            onError: (errors) =>
                Object.values(errors).forEach((e) => toast.error(e)),
        },
    );
}

/* Helpers */
function money(n) {
    return (
        "₱" +
        Number(n || 0).toLocaleString("en-PH", {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2,
        })
    );
}

function quickCash(amount) {
    amountPaid.value = amount;
}

function formatDate(dateStr) {
    if (!dateStr) return "—";
    const d = new Date(dateStr + "T00:00:00");
    return d.toLocaleDateString("en-PH", {
        weekday: "short",
        year: "numeric",
        month: "short",
        day: "numeric",
    });
}
</script>

<template>
    <div class="mx-auto max-w-[1600px] p-3 sm:p-4 lg:p-5">
        <!-- HEADER -->
        <div
            class="mb-3 flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between"
        >
            <div class="min-w-0">
                <h1 class="text-lg font-bold sm:text-xl">Point of Sale</h1>
                <p class="text-xs opacity-60">
                    {{ formatDate(stats.business_date) }}
                </p>
            </div>

            <div class="flex flex-wrap gap-2">
                <button
                    v-if="!stats.has_beginning"
                    type="button"
                    class="btn btn-xs sm:btn-sm btn-success"
                    @click="openDenomination('cash_beginning')"
                >
                    Open Shift (Cash Beginning)
                </button>

                <button
                    type="button"
                    class="btn btn-xs sm:btn-sm btn-outline"
                    :disabled="!stats.has_beginning"
                    @click="openDenomination('cash_in')"
                >
                    Cash In
                </button>
                <button
                    type="button"
                    class="btn btn-xs sm:btn-sm btn-outline"
                    :disabled="!stats.has_beginning"
                    @click="openDenomination('cash_out')"
                >
                    Cash Out
                </button>

                <button
                    type="button"
                    class="btn btn-xs sm:btn-sm btn-outline"
                    @click="openConfirmedModal"
                >
                    <i class="hgi hgi-stroke hgi-rounded hgi-calendar-03"></i>
                    Confirmed ({{ stats.confirmed_appointments }})
                </button>

                <Link
                    :href="route('teller.report.index')"
                    class="btn btn-xs sm:btn-sm btn-outline"
                >
                    Reports
                </Link>

                <button
                    v-if="stats.has_beginning && !stats.has_drawer_count"
                    type="button"
                    class="btn btn-xs sm:btn-sm btn-primary"
                    @click="openDenomination('drawer_count')"
                >
                    Count Drawer
                </button>
            </div>
        </div>

        <!-- PROMO STRIP -->
        <div
            v-if="promos.length"
            class="mb-3 rounded-xl border border-warning/30 bg-warning/5 px-3 py-2"
        >
            <div class="flex items-center gap-2 overflow-x-auto">
                <span
                    class="shrink-0 text-[10px] font-semibold uppercase tracking-wider text-warning"
                >
                    <i
                        class="hgi hgi-stroke hgi-rounded hgi-ticket-01 mr-1"
                    ></i>
                    Active Promos
                </span>
                <div class="flex gap-1.5 shrink-0">
                    <div
                        v-for="p in promos"
                        :key="p.id"
                        class="whitespace-nowrap rounded-md bg-base-100 px-2 py-1 text-[10px]"
                    >
                        <span class="font-semibold text-warning">{{
                            p.code
                        }}</span>
                        <span class="mx-1 opacity-40">·</span>
                        <span class="opacity-80">
                            {{
                                p.type === "percentage"
                                    ? `${p.value}% off`
                                    : `₱${Number(p.value).toLocaleString("en-PH")} off`
                            }}
                        </span>
                        <span v-if="p.applies_to !== 'all'" class="opacity-60">
                            ({{ p.applies_to }})
                        </span>
                    </div>
                </div>
            </div>
        </div>

        <!-- DRAWER SUMMARY -->
        <div class="mb-3 grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-7">
            <div class="rounded-xl bg-base-100/60 p-3">
                <span class="text-[10px] uppercase opacity-60">Sales</span>
                <p class="text-lg font-bold">{{ stats.today_count }}</p>
            </div>
            <div class="rounded-xl bg-base-100/60 p-3">
                <span class="text-[10px] uppercase opacity-60">Revenue</span>
                <p class="text-lg font-bold">
                    {{ money(stats.today_revenue) }}
                </p>
            </div>
            <div class="rounded-xl bg-base-100/60 p-3">
                <span class="text-[10px] uppercase opacity-60">Beginning</span>
                <p class="text-lg font-bold text-info">
                    {{ money(stats.cash_beginning) }}
                </p>
            </div>
            <div class="rounded-xl bg-base-100/60 p-3">
                <span class="text-[10px] uppercase opacity-60">Cash Sales</span>
                <p class="text-lg font-bold text-success">
                    {{ money(cashSalesNet) }}
                </p>
            </div>
            <div class="rounded-xl bg-base-100/60 p-3">
                <span class="text-[10px] uppercase opacity-60">In / Out</span>
                <p class="text-sm font-bold">
                    <span class="text-success">+{{ money(cashInTotal) }}</span>
                    <span class="text-error ml-1"
                        >−{{ money(cashOutTotal) }}</span
                    >
                </p>
            </div>
            <div class="rounded-xl bg-base-100/60 p-3">
                <span class="text-[10px] uppercase opacity-60"
                    >Expected Drawer</span
                >
                <p class="text-lg font-bold text-primary">
                    {{ money(expectedDrawer) }}
                </p>
            </div>
            <div class="rounded-xl bg-base-100/60 p-3">
                <div class="flex items-center justify-between">
                    <span class="text-[10px] uppercase opacity-60"
                        >Cash on Hand</span
                    >
                    <span
                        v-if="hasDrawerCount"
                        class="badge badge-xs"
                        :class="varianceBadgeClass"
                    >
                        {{ varianceLabel }}
                    </span>
                </div>
                <p class="text-lg font-bold" :class="varianceClass">
                    <template v-if="hasDrawerCount">
                        {{ money(countedAmount) }}
                        <span class="block text-[10px] font-normal opacity-70">
                            Variance: {{ variance > 0 ? "+" : ""
                            }}{{ money(variance) }}
                        </span>
                    </template>
                    <span v-else class="text-xs font-normal opacity-60"
                        >Not counted</span
                    >
                </p>
            </div>
        </div>

        <!-- MAIN SPLIT -->
        <div class="grid grid-cols-1 gap-3 lg:grid-cols-5">
            <!-- LEFT: catalog -->
            <div class="rounded-xl bg-base-100/60 p-3 lg:col-span-3">
                <div class="mb-2 flex flex-wrap items-center gap-2">
                    <div role="tablist" class="tabs tabs-boxed w-fit">
                        <a
                            role="tab"
                            class="tab tab-sm"
                            :class="{ 'tab-active': tab === 'services' }"
                            @click="tab = 'services'"
                        >
                            Services ({{ services.length }})
                        </a>
                        <a
                            role="tab"
                            class="tab tab-sm"
                            :class="{ 'tab-active': tab === 'products' }"
                            @click="tab = 'products'"
                        >
                            Products ({{ products.length }})
                        </a>
                        <a
                            role="tab"
                            class="tab tab-sm"
                            :class="{ 'tab-active': tab === 'appointments' }"
                            @click="tab = 'appointments'"
                        >
                            Appointments ({{ confirmedAppointments.length }})
                        </a>
                    </div>
                </div>

                <input
                    v-model="search"
                    type="text"
                    class="input input-sm input-bordered w-full text-xs mb-3"
                    :placeholder="
                        tab === 'services'
                            ? 'Search services…'
                            : tab === 'products'
                              ? 'Search products by name or SKU…'
                              : 'Search appointments by reference or customer…'
                    "
                />

                <!-- Services -->
                <div
                    v-if="tab === 'services'"
                    class="grid max-h-125 grid-cols-2 gap-2 overflow-y-auto pr-1 sm:grid-cols-3 xl:grid-cols-4"
                >
                    <button
                        v-for="s in filteredServices"
                        :key="s.id"
                        type="button"
                        class="flex flex-col items-start rounded-lg bg-base-200/50 p-2 text-left hover:bg-base-300/60"
                        @click="addToCart(s, 'service')"
                    >
                        <span class="text-[10px] opacity-60">{{
                            s.category
                        }}</span>
                        <span class="mt-0.5 line-clamp-2 text-xs font-medium">{{
                            s.name
                        }}</span>
                        <span
                            v-if="s.discount_amount > 0"
                            class="mt-auto pt-2 flex flex-col items-start"
                        >
                            <span class="text-[10px] line-through opacity-50">{{
                                money(s.price)
                            }}</span>
                            <span class="text-xs font-bold text-primary">{{
                                money(s.discounted_price)
                            }}</span>
                            <span
                                class="text-[9px] font-semibold text-warning"
                                >{{ s.promo_code }}</span
                            >
                        </span>
                        <span
                            v-else
                            class="mt-auto pt-2 text-xs font-bold text-primary"
                        >
                            {{ money(s.price) }}
                        </span>
                    </button>
                </div>

                <!-- Products -->
                <div
                    v-else-if="tab === 'products'"
                    class="grid max-h-125 grid-cols-2 gap-2 overflow-y-auto pr-1 sm:grid-cols-3 xl:grid-cols-4"
                >
                    <button
                        v-for="p in filteredProducts"
                        :key="p.id"
                        type="button"
                        class="flex flex-col items-start rounded-lg bg-base-200/50 p-2 text-left hover:bg-base-300/60"
                        @click="addToCart(p, 'product')"
                    >
                        <span class="text-[10px] opacity-60">{{
                            p.category
                        }}</span>
                        <span class="mt-0.5 line-clamp-2 text-xs font-medium">{{
                            p.name
                        }}</span>
                        <span class="mt-0.5 text-[10px] opacity-60">
                            {{ p.sku }} · stock: {{ p.stock }} {{ p.unit }}
                        </span>
                        <span
                            v-if="p.discount_amount > 0"
                            class="mt-auto pt-2 flex flex-col items-start"
                        >
                            <span class="text-[10px] line-through opacity-50">{{
                                money(p.price)
                            }}</span>
                            <span class="text-xs font-bold text-primary">{{
                                money(p.discounted_price)
                            }}</span>
                            <span
                                class="text-[9px] font-semibold text-warning"
                                >{{ p.promo_code }}</span
                            >
                        </span>
                        <span
                            v-else
                            class="mt-auto pt-2 text-xs font-bold text-primary"
                        >
                            {{ money(p.price) }}
                        </span>
                    </button>
                </div>

                <!-- Appointments -->
                <div
                    v-else
                    class="grid max-h-125 grid-cols-1 gap-2 overflow-y-auto pr-1 sm:grid-cols-2"
                >
                    <div
                        v-for="b in filteredAppointments"
                        :key="b.id"
                        class="flex flex-col rounded-lg bg-base-200/50 p-3"
                    >
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <p
                                    class="text-[10px] uppercase tracking-wider opacity-60"
                                >
                                    {{ b.reference_no }}
                                </p>
                                <p class="text-xs font-medium truncate">
                                    {{ b.service_name }}
                                </p>
                                <p class="text-[11px] opacity-70 truncate">
                                    {{ b.full_name }} · {{ b.phone }}
                                </p>
                                <p class="text-[11px] opacity-60 mt-1">
                                    {{ b.booking_date }} · {{ b.time_slot }}
                                </p>
                            </div>
                            <div class="text-right shrink-0">
                                <p
                                    v-if="b.discount_amount > 0"
                                    class="text-[10px] line-through opacity-50"
                                >
                                    {{ money(b.service_price) }}
                                </p>
                                <p class="text-xs font-bold text-primary">
                                    {{
                                        b.discount_amount > 0
                                            ? money(b.discounted_price)
                                            : money(b.service_price)
                                    }}
                                </p>
                                <p
                                    v-if="b.promo_code"
                                    class="text-[9px] font-semibold text-warning"
                                >
                                    {{ b.promo_code }}
                                </p>
                            </div>
                        </div>
                        <button
                            type="button"
                            class="btn btn-xs btn-primary rounded-full mt-2"
                            @click="addAppointmentToCart(b)"
                        >
                            Add to cart
                        </button>
                    </div>

                    <div
                        v-if="!filteredAppointments.length"
                        class="col-span-full flex h-32 items-center justify-center text-xs opacity-60"
                    >
                        No confirmed appointments.
                    </div>
                </div>
            </div>

            <!-- RIGHT: cart -->
            <div class="rounded-xl bg-base-100/60 p-3 lg:col-span-2">
                <div class="mb-2 flex items-center justify-between gap-2">
                    <h2 class="text-sm font-bold">Cart</h2>
                    <div class="flex items-center gap-1">
                        <button
                            type="button"
                            class="btn btn-xs btn-ghost"
                            @click="openRecentSalesModal"
                        >
                            <i
                                class="hgi hgi-stroke hgi-rounded hgi-receipt-text"
                            ></i>
                            Recent ({{ recentSales.length }})
                        </button>
                        <button
                            v-if="cart.length"
                            type="button"
                            class="btn btn-xs btn-ghost text-error"
                            @click="openClearCartModal"
                        >
                            Clear
                        </button>
                    </div>
                </div>

                <div
                    v-if="!cart.length"
                    class="flex h-40 items-center justify-center text-xs opacity-60"
                >
                    Cart is empty. Click a service, product, or appointment.
                </div>

                <div v-else class="max-h-100 space-y-2 overflow-y-auto pr-1">
                    <div
                        v-for="c in cart"
                        :key="c.key"
                        class="flex items-start gap-2 rounded-lg bg-base-200/50 p-2"
                    >
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-xs font-medium">
                                {{ c.name }}
                            </p>
                            <p class="text-[10px] opacity-60">
                                <span
                                    v-if="c.booking_id"
                                    class="badge badge-xs badge-info mr-1"
                                    >Appointment</span
                                >
                                {{
                                    c.booking_id
                                        ? c.sku
                                        : c.item_type === "service"
                                          ? "Service"
                                          : "Product"
                                }}
                                · {{ money(c.price) }} each
                            </p>
                        </div>
                        <div
                            v-if="!c.booking_id"
                            class="flex items-center gap-1"
                        >
                            <button
                                class="btn btn-xs btn-ghost"
                                @click="decrement(c)"
                            >
                                −
                            </button>
                            <span
                                class="w-6 text-center text-xs font-semibold"
                                >{{ c.quantity }}</span
                            >
                            <button
                                class="btn btn-xs btn-ghost"
                                @click="increment(c)"
                            >
                                +
                            </button>
                        </div>
                        <div class="w-20 text-right">
                            <div
                                v-if="lineDiscount(c) > 0"
                                class="text-[10px] line-through opacity-50"
                            >
                                {{ money(c.price * c.quantity) }}
                            </div>
                            <div class="text-xs font-semibold">
                                {{ money(lineTotal(c)) }}
                            </div>
                            <div
                                v-if="lineDiscount(c) > 0"
                                class="text-[9px] font-semibold text-warning"
                            >
                                {{ bestPromoFor(c).promo.code }}
                            </div>
                        </div>
                        <button
                            type="button"
                            class="btn btn-xs btn-ghost text-error"
                            @click="removeItem(c)"
                        >
                            ✕
                        </button>
                    </div>
                </div>

                <div
                    class="mt-3 space-y-1 border-t border-base-200 pt-3 text-xs"
                >
                    <div class="flex justify-between">
                        <span class="opacity-60">Subtotal</span>
                        <span class="font-semibold">{{
                            money(subtotalBeforePromo)
                        }}</span>
                    </div>
                    <div
                        v-if="promoDiscountTotal > 0"
                        class="flex justify-between text-warning"
                    >
                        <span>Promo savings</span>
                        <span class="font-semibold"
                            >−{{ money(promoDiscountTotal) }}</span
                        >
                    </div>
                    <div class="flex justify-between">
                        <span class="opacity-60">After promos</span>
                        <span class="font-semibold">{{ money(subtotal) }}</span>
                    </div>
                </div>

                <button
                    type="button"
                    class="btn btn-primary btn-block mt-3 btn-sm sm:btn-md"
                    :disabled="!cart.length || !stats.has_beginning"
                    @click="openCheckout"
                >
                    Checkout ({{ money(subtotal) }})
                </button>
                <p
                    v-if="!stats.has_beginning"
                    class="text-[10px] text-warning text-center mt-1"
                >
                    Open your shift first.
                </p>
            </div>
        </div>
    </div>

    <!-- CONFIRMED APPOINTMENTS MODAL -->
    <dialog class="modal" :class="{ 'modal-open': showConfirmedModal }">
        <div
            class="modal-box w-11/12 max-w-2xl p-4 sm:p-6 max-h-[90vh] overflow-y-auto"
        >
            <div class="flex items-center justify-between mb-1">
                <h3 class="text-sm font-bold">Confirmed Appointments</h3>
                <button
                    type="button"
                    class="btn btn-xs btn-circle btn-ghost"
                    @click="closeConfirmedModal"
                >
                    ✕
                </button>
            </div>
            <div class="divider my-1"></div>

            <div
                v-if="!confirmedAppointments.length"
                class="flex flex-col items-center justify-center py-10 text-center"
            >
                <i
                    class="hgi hgi-stroke hgi-rounded hgi-calendar-x text-3xl opacity-40"
                ></i>
                <p class="mt-2 text-sm font-medium">
                    No confirmed appointments
                </p>
                <p class="text-xs opacity-60">
                    Check back once a customer books.
                </p>
            </div>

            <div v-else class="space-y-2">
                <div
                    v-for="b in confirmedAppointments"
                    :key="b.id"
                    class="flex flex-col gap-2 rounded-lg bg-base-200/40 p-3 sm:flex-row sm:items-center sm:justify-between"
                >
                    <div class="min-w-0">
                        <p
                            class="text-[10px] uppercase tracking-wider opacity-60"
                        >
                            {{ b.reference_no }}
                        </p>
                        <p class="text-sm font-medium truncate">
                            {{ b.service_name }}
                        </p>
                        <p class="text-xs opacity-70 truncate">
                            {{ b.full_name }} · {{ b.phone }}
                        </p>
                        <p class="text-xs opacity-60 mt-0.5">
                            {{ b.booking_date }} · {{ b.time_slot }}
                        </p>
                    </div>
                    <div class="flex items-center gap-2 shrink-0">
                        <div class="text-right">
                            <span
                                v-if="b.discount_amount > 0"
                                class="block text-[10px] line-through opacity-50"
                            >
                                {{ money(b.service_price) }}
                            </span>
                            <span class="text-sm font-bold text-primary">
                                {{
                                    b.discount_amount > 0
                                        ? money(b.discounted_price)
                                        : money(b.service_price)
                                }}
                            </span>
                            <span
                                v-if="b.promo_code"
                                class="block text-[9px] font-semibold text-warning"
                            >
                                {{ b.promo_code }}
                            </span>
                        </div>
                        <button
                            type="button"
                            class="btn btn-xs btn-primary rounded-full"
                            @click="addAppointmentToCart(b)"
                        >
                            Add to cart
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <form method="dialog" class="modal-backdrop">
            <button @click="closeConfirmedModal">close</button>
        </form>
    </dialog>

    <!-- RECENT SALES MODAL -->
    <dialog class="modal" :class="{ 'modal-open': showRecentSalesModal }">
        <div
            class="modal-box w-11/12 max-w-lg p-4 sm:p-6 max-h-[90vh] overflow-y-auto"
        >
            <div class="flex items-center justify-between mb-1">
                <h3 class="text-sm font-bold">Recent Sales</h3>
                <button
                    type="button"
                    class="btn btn-xs btn-circle btn-ghost"
                    @click="closeRecentSalesModal"
                >
                    ✕
                </button>
            </div>
            <div class="divider my-1"></div>

            <div
                v-if="!recentSales.length"
                class="flex flex-col items-center justify-center py-10 text-center"
            >
                <i
                    class="hgi hgi-stroke hgi-rounded hgi-receipt-text text-3xl opacity-40"
                ></i>
                <p class="mt-2 text-sm font-medium">No sales yet today</p>
                <p class="text-xs opacity-60">
                    Completed sales will appear here.
                </p>
            </div>

            <div v-else class="space-y-2">
                <button
                    v-for="s in recentSales"
                    :key="s.id"
                    type="button"
                    class="flex w-full items-center justify-between gap-3 rounded-lg bg-base-200/40 px-3 py-2 text-left hover:bg-base-300/60 transition-colors"
                    @click="
                        openReceipt(s.id);
                        closeRecentSalesModal();
                    "
                >
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-sm font-medium">
                            {{ s.reference_no }}
                        </p>
                        <p class="text-[11px] opacity-60">
                            {{ s.created_at }} ·
                            <span class="capitalize">{{
                                s.payment_method
                            }}</span>
                        </p>
                    </div>
                    <span class="shrink-0 text-sm font-bold text-primary">{{
                        money(s.total)
                    }}</span>
                </button>
            </div>
        </div>

        <form method="dialog" class="modal-backdrop">
            <button @click="closeRecentSalesModal">close</button>
        </form>
    </dialog>

    <!-- CHECKOUT MODAL -->
    <dialog class="modal" :class="{ 'modal-open': showCheckout }">
        <div
            class="modal-box w-11/12 max-w-2xl p-4 sm:p-6 max-h-[92vh] overflow-y-auto"
        >
            <div class="flex items-center justify-between mb-1">
                <h3 class="text-sm font-bold">Checkout</h3>
                <button
                    type="button"
                    class="btn btn-xs btn-circle btn-ghost"
                    @click="closeCheckout"
                >
                    ✕
                </button>
            </div>
            <div class="divider my-1"></div>

            <div class="space-y-3">
                <!-- Items summary -->
                <div class="rounded-lg bg-base-200/40 p-2">
                    <div class="max-h-32 space-y-1 overflow-y-auto">
                        <div
                            v-for="c in cart"
                            :key="c.key"
                            class="flex justify-between text-[11px]"
                        >
                            <span class="truncate"
                                >{{ c.quantity }}× {{ c.name }}</span
                            >
                            <span class="ml-2 font-semibold">{{
                                money(lineTotal(c))
                            }}</span>
                        </div>
                    </div>
                </div>

                <!-- DISCOUNTS -->
                <div class="rounded-lg bg-base-200/40 p-3 space-y-3">
                    <p
                        class="text-[11px] font-semibold uppercase tracking-wider opacity-60"
                    >
                        Discounts
                    </p>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div class="form-control">
                            <label class="label py-0.5">
                                <span class="label-text text-xs"
                                    >Percentage discount (%)</span
                                >
                            </label>
                            <input
                                v-model.number="percentageDiscount"
                                type="number"
                                min="0"
                                max="100"
                                step="0.01"
                                class="input input-sm input-bordered w-full text-xs"
                                placeholder="0"
                            />
                            <span
                                v-if="percentageDiscount > 0"
                                class="text-[10px] opacity-60 mt-0.5"
                            >
                                = −{{ money(percentageDiscountAmount) }}
                            </span>
                        </div>

                        <div class="form-control">
                            <label class="label py-0.5">
                                <span class="label-text text-xs"
                                    >Extra fixed discount (₱)</span
                                >
                            </label>
                            <input
                                v-model.number="discount"
                                type="number"
                                min="0"
                                step="0.01"
                                class="input input-sm input-bordered w-full text-xs"
                                placeholder="0"
                            />
                            <span
                                v-if="discount > 0"
                                class="text-[10px] opacity-60 mt-0.5"
                            >
                                = −{{ money(manualDiscountAmount) }}
                            </span>
                        </div>
                    </div>

                    <!-- Referral -->
                    <div
                        class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-2 border-t border-base-300"
                    >
                        <div class="form-control">
                            <label class="label py-0.5">
                                <span class="label-text text-xs"
                                    >Referred by</span
                                >
                            </label>
                            <input
                                v-model="referralName"
                                type="text"
                                class="input input-sm input-bordered w-full text-xs"
                                placeholder="Name or code (optional)"
                            />
                        </div>
                        <div class="form-control">
                            <label class="label py-0.5">
                                <span class="label-text text-xs"
                                    >Referral discount (₱)</span
                                >
                            </label>
                            <input
                                v-model.number="referralDiscount"
                                type="number"
                                min="0"
                                step="0.01"
                                class="input input-sm input-bordered w-full text-xs"
                                placeholder="0"
                            />
                        </div>
                    </div>
                </div>

                <!-- COMMISSION -->
                <div class="rounded-lg bg-base-200/40 p-3 space-y-3">
                    <p
                        class="text-[11px] font-semibold uppercase tracking-wider opacity-60"
                    >
                        Commission (internal)
                    </p>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div class="form-control">
                            <label class="label py-0.5">
                                <span class="label-text text-xs">Type</span>
                            </label>
                            <select
                                v-model="commissionType"
                                class="select select-sm select-bordered w-full text-xs"
                            >
                                <option value="fixed">Fixed (₱)</option>
                                <option value="percentage">
                                    Percentage (%)
                                </option>
                            </select>
                        </div>
                        <div class="form-control">
                            <label class="label py-0.5">
                                <span class="label-text text-xs">
                                    {{
                                        commissionType === "percentage"
                                            ? "Commission (%)"
                                            : "Commission (₱)"
                                    }}
                                </span>
                            </label>
                            <input
                                v-model.number="commission"
                                type="number"
                                min="0"
                                step="0.01"
                                class="input input-sm input-bordered w-full text-xs"
                                placeholder="0"
                            />
                            <span
                                v-if="commission > 0"
                                class="text-[10px] opacity-60 mt-0.5"
                            >
                                = {{ money(commissionAmount) }}
                            </span>
                        </div>
                        <div class="form-control">
                            <label class="label py-0.5">
                                <span class="label-text text-xs"
                                    >Note (optional)</span
                                >
                            </label>
                            <input
                                v-model="commissionNote"
                                type="text"
                                class="input input-sm input-bordered w-full text-xs"
                                placeholder="e.g. Staff referral"
                            />
                        </div>
                    </div>

                    <p class="text-[10px] opacity-60">
                        Commission does not affect the customer's total — it's
                        for internal tracking.
                    </p>
                </div>

                <!-- TOTALS -->
                <div class="rounded-lg bg-base-200/40 p-3 space-y-1">
                    <div class="flex justify-between text-xs">
                        <span>Subtotal (before promos)</span>
                        <span class="font-semibold">{{
                            money(subtotalBeforePromo)
                        }}</span>
                    </div>
                    <div
                        v-if="promoDiscountTotal > 0"
                        class="flex justify-between text-[11px] text-warning"
                    >
                        <span>Promo savings</span>
                        <span class="font-semibold"
                            >−{{ money(promoDiscountTotal) }}</span
                        >
                    </div>
                    <div
                        v-if="percentageDiscountAmount > 0"
                        class="flex justify-between text-[11px] text-info"
                    >
                        <span
                            >Percentage discount ({{
                                percentageDiscount
                            }}%)</span
                        >
                        <span class="font-semibold"
                            >−{{ money(percentageDiscountAmount) }}</span
                        >
                    </div>
                    <div
                        v-if="referralDiscountAmount > 0"
                        class="flex justify-between text-[11px] text-info"
                    >
                        <span>
                            Referral discount
                            <span v-if="referralName" class="opacity-60"
                                >· {{ referralName }}</span
                            >
                        </span>
                        <span class="font-semibold"
                            >−{{ money(referralDiscountAmount) }}</span
                        >
                    </div>
                    <div
                        v-if="manualDiscountAmount > 0"
                        class="flex justify-between text-[11px] text-info"
                    >
                        <span>Extra discount</span>
                        <span class="font-semibold"
                            >−{{ money(manualDiscountAmount) }}</span
                        >
                    </div>
                    <div
                        v-if="totalDiscountAmount > 0"
                        class="flex justify-between border-t border-base-300 pt-1 text-[11px]"
                    >
                        <span class="opacity-60">Total discounts</span>
                        <span class="font-semibold"
                            >−{{ money(totalDiscountAmount) }}</span
                        >
                    </div>
                    <div
                        class="flex justify-between border-t border-base-300 pt-1 text-sm font-bold"
                    >
                        <span>Total</span>
                        <span class="text-primary">{{ money(total) }}</span>
                    </div>
                </div>

                <!-- PAYMENT METHOD -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div class="form-control">
                        <label class="label py-0.5">
                            <span class="label-text text-xs"
                                >Payment Method</span
                            >
                        </label>
                        <select
                            v-model="paymentMethod"
                            class="select select-sm select-bordered w-full text-xs"
                        >
                            <option value="cash">Cash</option>
                            <option value="card">Card</option>
                            <option value="gcash">GCash</option>
                            <option value="other">Other</option>
                        </select>
                    </div>
                </div>

                <!-- Cash payment -->
                <div v-if="paymentMethod === 'cash'">
                    <div class="form-control">
                        <label class="label py-0.5">
                            <span class="label-text text-xs"
                                >Amount Paid (₱)</span
                            >
                        </label>
                        <input
                            v-model.number="amountPaid"
                            type="number"
                            min="0"
                            step="0.01"
                            class="input input-sm input-bordered w-full text-sm font-bold"
                        />
                    </div>

                    <div class="mt-2 flex flex-wrap gap-1">
                        <button
                            type="button"
                            class="btn btn-xs btn-outline"
                            @click="quickCash(total)"
                        >
                            Exact
                        </button>
                        <button
                            type="button"
                            class="btn btn-xs btn-outline"
                            @click="quickCash(Math.ceil(total / 100) * 100)"
                        >
                            {{ money(Math.ceil(total / 100) * 100) }}
                        </button>
                        <button
                            type="button"
                            class="btn btn-xs btn-outline"
                            @click="quickCash(Math.ceil(total / 500) * 500)"
                        >
                            {{ money(Math.ceil(total / 500) * 500) }}
                        </button>
                        <button
                            type="button"
                            class="btn btn-xs btn-outline"
                            @click="quickCash(Math.ceil(total / 1000) * 1000)"
                        >
                            {{ money(Math.ceil(total / 1000) * 1000) }}
                        </button>
                    </div>

                    <div
                        class="mt-3 flex justify-between rounded-lg bg-success/10 px-3 py-2 text-sm"
                    >
                        <span class="font-semibold">Change</span>
                        <span class="font-bold text-success">{{
                            money(change)
                        }}</span>
                    </div>

                    <div class="mt-3">
                        <label class="flex cursor-pointer items-center gap-2">
                            <input
                                v-model="showDenominationStep"
                                type="checkbox"
                                class="checkbox checkbox-sm"
                            />
                            <span class="text-xs"
                                >Record bills received (breakdown)</span
                            >
                        </label>

                        <div
                            v-if="showDenominationStep"
                            class="mt-2 rounded-lg bg-base-200/40 p-2"
                        >
                            <div class="grid grid-cols-3 gap-2 sm:grid-cols-3">
                                <div
                                    v-for="d in denominations"
                                    :key="d"
                                    class="form-control"
                                >
                                    <label class="label py-0">
                                        <span class="label-text-alt text-[10px]"
                                            >₱{{ d }}</span
                                        >
                                    </label>
                                    <input
                                        v-model.number="denominationInputs[d]"
                                        type="number"
                                        min="0"
                                        class="input input-xs input-bordered w-full text-xs"
                                    />
                                </div>
                            </div>
                            <div class="mt-2 flex justify-between text-xs">
                                <span class="opacity-60">Counted total</span>
                                <span
                                    class="font-semibold"
                                    :class="
                                        denominationTotal === Number(amountPaid)
                                            ? 'text-success'
                                            : 'text-warning'
                                    "
                                >
                                    {{ money(denominationTotal) }}
                                </span>
                            </div>
                        </div>
                    </div>
                </div>

                <div v-else>
                    <div class="rounded-lg bg-base-200/40 px-3 py-2 text-xs">
                        Non-cash payment — amount paid is assumed equal to the
                        total.
                    </div>
                </div>

                <div class="form-control">
                    <label class="label py-0.5">
                        <span class="label-text text-xs">Notes (optional)</span>
                    </label>
                    <input
                        v-model="notes"
                        type="text"
                        class="input input-sm input-bordered w-full text-xs"
                        placeholder="e.g. Senior citizen discount"
                    />
                </div>
            </div>

            <div class="modal-action mt-4">
                <button
                    type="button"
                    class="btn btn-xs sm:btn-sm btn-ghost"
                    @click="closeCheckout"
                >
                    Cancel
                </button>
                <button
                    type="button"
                    class="btn btn-xs sm:btn-sm btn-primary"
                    :disabled="
                        paymentMethod === 'cash' && Number(amountPaid) < total
                    "
                    @click="submitCheckout"
                >
                    Complete Sale
                </button>
            </div>
        </div>

        <form method="dialog" class="modal-backdrop">
            <button @click="closeCheckout">close</button>
        </form>
    </dialog>

    <!-- RECEIPT MODAL -->
    <dialog class="modal" :class="{ 'modal-open': showReceipt }">
        <div
            id="receipt-box"
            class="modal-box w-11/12 max-w-sm p-4 sm:p-6 max-h-[90vh] overflow-y-auto"
        >
            <div v-if="loadingReceipt" class="flex justify-center py-8">
                <span class="loading loading-spinner loading-md"></span>
            </div>

            <div v-else-if="receiptData" id="receipt-content">
                <div class="text-center">
                    <h3 class="text-base font-bold">MI BELLA - VIDA</h3>
                    <p class="text-[10px] opacity-60">Beauty Salon and Spa</p>
                </div>
                <div class="divider my-2"></div>

                <div class="space-y-0.5 text-[10px]">
                    <div class="flex justify-between">
                        <span>Ref:</span>
                        <span class="font-semibold">{{
                            receiptData.reference_no
                        }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span>Date:</span>
                        <span>{{ receiptData.business_date }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span>Cashier:</span>
                        <span>{{ receiptData.cashier.name }}</span>
                    </div>
                </div>

                <div class="divider my-2"></div>

                <div class="space-y-1 text-[11px]">
                    <div
                        v-for="(item, i) in receiptData.items"
                        :key="i"
                        class="flex justify-between gap-2"
                    >
                        <div class="min-w-0 flex-1">
                            <p class="truncate">{{ item.item_name }}</p>
                            <p class="text-[9px] opacity-60">
                                {{ item.quantity }} ×
                                {{ money(item.unit_price) }}
                            </p>
                        </div>
                        <span class="font-semibold">{{
                            money(item.line_total)
                        }}</span>
                    </div>
                </div>

                <div class="divider my-2"></div>

                <div class="space-y-1 text-[11px]">
                    <div class="flex justify-between">
                        <span>Subtotal</span>
                        <span>{{ money(receiptData.subtotal) }}</span>
                    </div>
                    <div
                        v-if="receiptData.promo_discount > 0"
                        class="flex justify-between"
                    >
                        <span>Promo savings</span>
                        <span>-{{ money(receiptData.promo_discount) }}</span>
                    </div>
                    <div
                        v-if="receiptData.applied_promos?.length"
                        class="mt-1 space-y-0.5 text-[10px]"
                    >
                        <div
                            v-for="p in receiptData.applied_promos"
                            :key="p.code"
                            class="flex justify-between opacity-70"
                        >
                            <span>{{ p.code }}</span>
                            <span>-{{ money(p.amount) }}</span>
                        </div>
                    </div>
                    <div
                        v-if="receiptData.percentage_discount > 0"
                        class="flex justify-between"
                    >
                        <span>Percentage discount</span>
                        <span
                            >-{{ money(receiptData.percentage_discount) }}</span
                        >
                    </div>
                    <div
                        v-if="receiptData.referral_discount > 0"
                        class="flex justify-between"
                    >
                        <span>
                            Referral
                            <span v-if="receiptData.referral_name"
                                >· {{ receiptData.referral_name }}</span
                            >
                        </span>
                        <span>-{{ money(receiptData.referral_discount) }}</span>
                    </div>
                    <div
                        v-if="
                            receiptData.discount > 0 &&
                            receiptData.discount !== receiptData.promo_discount
                        "
                        class="flex justify-between"
                    >
                        <span>Additional discount</span>
                        <span>
                            -{{
                                money(
                                    Math.max(
                                        0,
                                        receiptData.discount -
                                            receiptData.promo_discount -
                                            (receiptData.percentage_discount ||
                                                0) -
                                            (receiptData.referral_discount ||
                                                0),
                                    ),
                                )
                            }}
                        </span>
                    </div>
                    <div class="flex justify-between text-sm font-bold">
                        <span>TOTAL</span>
                        <span>{{ money(receiptData.total) }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span>Paid</span>
                        <span>{{ money(receiptData.amount_paid) }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span>Change</span>
                        <span>{{ money(receiptData.change_due) }}</span>
                    </div>
                    <div
                        v-if="receiptData.commission > 0"
                        class="mt-2 flex justify-between border-t border-base-300 pt-2 opacity-60"
                    >
                        <span>
                            Commission
                            <span v-if="receiptData.commission_note"
                                >· {{ receiptData.commission_note }}</span
                            >
                        </span>
                        <span>{{ money(receiptData.commission) }}</span>
                    </div>
                </div>

                <div class="divider my-2"></div>
                <p class="text-center text-[10px] opacity-60">
                    Thank you for your visit!
                </p>
            </div>

            <div class="modal-action mt-4 receipt-actions">
                <button
                    type="button"
                    class="btn btn-xs sm:btn-sm btn-outline"
                    @click="printReceipt"
                >
                    Print
                </button>
                <button
                    type="button"
                    class="btn btn-xs sm:btn-sm btn-primary"
                    @click="closeReceipt"
                >
                    Done
                </button>
            </div>
        </div>

        <form method="dialog" class="modal-backdrop">
            <button @click="closeReceipt">close</button>
        </form>
    </dialog>

    <!-- DENOMINATION MODAL -->
    <dialog class="modal" :class="{ 'modal-open': showDenominationModal }">
        <div class="modal-box w-11/12 max-w-md p-4 sm:p-6">
            <div class="flex items-center justify-between mb-1">
                <h3 class="text-sm font-bold capitalize">
                    {{ denominationType.replace("_", " ") }}
                </h3>
                <button
                    type="button"
                    class="btn btn-xs btn-circle btn-ghost"
                    @click="showDenominationModal = false"
                >
                    ✕
                </button>
            </div>
            <div class="divider my-1"></div>

            <div
                v-if="denominationType === 'drawer_count'"
                class="mb-3 rounded-lg bg-info/10 px-3 py-2 text-xs text-info"
            >
                Enter the physical cash you counted. Expected:
                <strong>{{ money(expectedDrawer) }}</strong>
            </div>

            <div class="grid grid-cols-3 gap-2">
                <div v-for="d in denominations" :key="d" class="form-control">
                    <label class="label py-0">
                        <span class="label-text-alt text-[10px]">₱{{ d }}</span>
                    </label>
                    <input
                        v-model.number="manualDenomination[d]"
                        type="number"
                        min="0"
                        class="input input-sm input-bordered w-full text-xs"
                    />
                </div>
            </div>

            <div
                class="mt-3 flex justify-between rounded-lg bg-base-200/40 px-3 py-2 text-sm"
            >
                <span class="font-semibold">Total</span>
                <span class="font-bold text-primary">{{
                    money(manualDenominationTotal)
                }}</span>
            </div>

            <div class="modal-action mt-4">
                <button
                    type="button"
                    class="btn btn-xs sm:btn-sm btn-ghost"
                    @click="showDenominationModal = false"
                >
                    Cancel
                </button>
                <button
                    type="button"
                    class="btn btn-xs sm:btn-sm"
                    :class="{
                        'btn-error': denominationType === 'cash_out',
                        'btn-primary': denominationType === 'drawer_count',
                        'btn-success':
                            denominationType !== 'cash_out' &&
                            denominationType !== 'drawer_count',
                    }"
                    :disabled="manualDenominationTotal <= 0"
                    @click="submitDenomination"
                >
                    Confirm
                </button>
            </div>
        </div>

        <form method="dialog" class="modal-backdrop">
            <button @click="showDenominationModal = false">close</button>
        </form>
    </dialog>

    <!-- CLEAR CART MODAL -->
    <dialog class="modal" :class="{ 'modal-open': showClearCartModal }">
        <div class="modal-box w-11/12 max-w-md p-4 sm:p-6">
            <div class="flex items-start gap-3">
                <div
                    class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-warning/10 text-warning"
                >
                    <i
                        class="hgi hgi-stroke hgi-rounded hgi-alert-02 text-xl"
                    ></i>
                </div>

                <div class="flex-1">
                    <h3 class="text-base font-bold">Clear the cart?</h3>
                    <p class="mt-1 text-xs opacity-70">
                        You are about to remove
                        <span class="font-semibold">{{ cart.length }}</span>
                        {{ cart.length === 1 ? "item" : "items" }} from the
                        cart. This action cannot be undone.
                    </p>
                </div>
            </div>

            <div class="modal-action mt-5">
                <button
                    type="button"
                    class="btn btn-xs sm:btn-sm btn-ghost"
                    @click="closeClearCartModal"
                >
                    Cancel
                </button>
                <button
                    type="button"
                    class="btn btn-xs sm:btn-sm btn-warning"
                    @click="confirmClearCart"
                >
                    Yes, clear
                </button>
            </div>
        </div>

        <form method="dialog" class="modal-backdrop">
            <button @click="closeClearCartModal">close</button>
        </form>
    </dialog>
</template>
