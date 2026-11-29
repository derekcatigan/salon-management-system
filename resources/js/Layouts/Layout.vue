<!-- resources\js\Layouts\Layout.vue -->
<script setup>
import { router, usePage } from "@inertiajs/vue3";
import {
    computed,
    watch,
    onMounted,
    onBeforeUnmount,
    ref,
    nextTick,
} from "vue";
import { toast } from "vue-sonner";
import { SidebarLinks } from "@/Data/SidebarLinks";

const page = usePage();
const user = computed(() => page.props.auth.user?.email ?? "-");
const role = computed(() => page.props.auth.user?.role ?? "-");
const roleLabel = computed(() => page.props.auth.role ?? "-");
const navLinks = computed(() => SidebarLinks[role.value] ?? []);

const initials = computed(() => {
    if (!user) return "-";
    return user.value[0].toUpperCase();
});

/* ------------------------------------------------------------------ */
/* Toasts                                                             */
/* ------------------------------------------------------------------ */
watch(
    () => page.props.flash?.success,
    (msg) => msg && toast.success(msg),
);
watch(
    () => page.props.flash?.error,
    (msg) => msg && toast.error(msg),
);

/* ------------------------------------------------------------------ */
/* Navbar search → routes to a page                                   */
/* ------------------------------------------------------------------ */
/* A small keyword → route-name map so the navbar search can         */
/* "search the page to be routed" without a real backend search.     */
/* Extend this list freely as you add routes.                        */
const routeDirectory = [
    {
        keywords: ["home", "dashboard", "admin"],
        name: "admin.dashboard.index",
        roles: ["admin"],
    },
    {
        keywords: ["staff dashboard", "staff home", "staff"],
        name: "staff.dashboard.index",
        roles: ["staff"],
    },
    {
        keywords: ["cashier", "cashier dashboard", "cashier home"],
        name: "cashier.dashboard.index",
        roles: ["staff"],
    },
    {
        keywords: ["teller", "pos", "point of sale", "checkout", "sale"],
        name: "teller.index",
        roles: ["staff"],
    },
    {
        keywords: [
            "teller report",
            "cash report",
            "shift report",
            "teller reports",
        ],
        name: "teller.report.index",
        roles: ["admin", "staff"],
    },
    {
        keywords: [
            "account",
            "accounts",
            "staff account",
            "users",
            "manage account",
        ],
        name: "manage.account",
        roles: ["admin"],
    },
    {
        keywords: ["service", "services", "manage service", "manage services"],
        name: "manage.service.index",
        roles: ["admin"],
    },
    {
        keywords: [
            "inventory",
            "manage inventory",
            "stock",
            "products",
            "product",
        ],
        name: "manage.inventory",
        roles: ["admin", "staff"],
    },
    {
        keywords: [
            "schedule",
            "booking schedule",
            "manage schedule",
            "calendar",
        ],
        name: "manage.schedule.index",
        roles: ["admin", "staff"],
    },
    {
        keywords: ["booking", "bookings", "manage booking", "appointments"],
        name: "manage.booking.index",
        roles: ["admin", "staff"],
    },
    {
        keywords: ["report", "reports"],
        name: "report.view.index",
        roles: ["admin", "staff"],
    },
    {
        keywords: ["sales report", "revenue", "sales reports"],
        name: "report.sales.index",
        roles: ["admin"],
    },
    {
        keywords: ["inventory report", "stock report", "inventory reports"],
        name: "report.inventory.index",
        roles: ["admin", "staff"],
    },
];

const searchQuery = ref("");
const searchHasError = ref(false);

const findRoute = (query) => {
    const q = query.trim().toLowerCase();
    if (!q) return null;

    const currentRole = role.value;

    // Exact match on any keyword first
    for (const entry of routeDirectory) {
        if (!entry.roles.includes(currentRole)) continue;
        if (entry.keywords.some((k) => k === q)) return entry.name;
    }

    // Then substring match (e.g. "teller" matches "teller report" too)
    for (const entry of routeDirectory) {
        if (!entry.roles.includes(currentRole)) continue;
        if (entry.keywords.some((k) => k.includes(q) || q.includes(k))) {
            return entry.name;
        }
    }

    return null;
};

const submitSearch = () => {
    const name = findRoute(searchQuery.value);
    if (!name) {
        searchHasError.value = true;
        toast.error(`No page matches “${searchQuery.value}”.`);
        setTimeout(() => (searchHasError.value = false), 1500);
        return;
    }
    searchQuery.value = "";
    router.visit(route(name));
};

/* ------------------------------------------------------------------ */
/* Notifications                                                      */
/* ------------------------------------------------------------------ */
const notifications = ref({
    counts: { bookings: 0, low_stock: 0, out_of_stock: 0 },
    total: 0,
    bookings: [],
    low_stock: [],
    out_of_stock: [],
});
const loadingNotifications = ref(false);
const notificationsOpen = ref(false);
const dropdownRef = ref(null);
let pollHandle = null;

const fetchNotifications = async () => {
    if (!window.axios) {
        console.warn(
            "[Notifications] window.axios is undefined — did you forget to import ./bootstrap in app.js?",
        );
        return;
    }

    loadingNotifications.value = true;
    try {
        const { data } = await window.axios.get(route("manage.notifications"), {
            headers: {
                Accept: "application/json",
                "X-Requested-With": "XMLHttpRequest",
            },
        });
        notifications.value = data;
    } catch (e) {
        console.error(
            "[Notifications] Failed to fetch:",
            e?.response?.status,
            e?.response?.data ?? e?.message,
        );
    } finally {
        loadingNotifications.value = false;
    }
};

const goTo = (url) => {
    notificationsOpen.value = false;
    router.visit(url);
};

const handleOutside = (e) => {
    if (dropdownRef.value && !dropdownRef.value.contains(e.target)) {
        notificationsOpen.value = false;
    }
};

onMounted(() => {
    fetchNotifications();
    pollHandle = setInterval(fetchNotifications, 30_000);
    document.addEventListener("click", handleOutside);
});

onBeforeUnmount(() => {
    clearInterval(pollHandle);
    document.removeEventListener("click", handleOutside);
});

const totalBadge = computed(() =>
    notifications.value.total > 99 ? "99+" : String(notifications.value.total),
);

/* ------------------------------------------------------------------ */
/* Logout                                                             */
/* ------------------------------------------------------------------ */
function logout() {
    router.post("/logout");
}
</script>

<template>
    <div class="drawer lg:drawer-open">
        <input
            id="my-drawer-2"
            type="checkbox"
            class="drawer-toggle lg:hidden"
        />
        <div class="drawer-content flex flex-col">
            <!-- Navbar -->
            <div
                class="navbar bg-white w-full border-b border-b-gray-300 justify-between gap-2"
            >
                <div class="flex-none lg:hidden">
                    <label
                        for="my-drawer-2"
                        aria-label="open sidebar"
                        class="btn btn-square btn-ghost drawer-button"
                    >
                        <svg
                            xmlns="http://www.w3.org/2000/svg"
                            fill="none"
                            viewBox="0 0 24 24"
                            class="inline-block h-6 w-6 stroke-current"
                        >
                            <path
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                stroke-width="2"
                                d="M4 6h16M4 12h16M4 18h16"
                            ></path>
                        </svg>
                    </label>
                </div>

                <div class="mx-2 flex-1 px-2 hidden lg:block">
                    SALON MANAGEMENT SYSTEM
                </div>

                <!-- ============ NAVBAR SEARCH ============ -->
                <form
                    class="flex-1 max-w-md hidden sm:block"
                    @submit.prevent="submitSearch"
                >
                    <div class="relative">
                        <span
                            class="absolute inset-y-0 left-0 flex items-center pl-3 text-gray-400 z-1 pointer-events-none"
                        >
                            <i
                                class="hgi hgi-stroke hgi-rounded hgi-search-01 text-base"
                            ></i>
                        </span>
                        <input
                            v-model="searchQuery"
                            type="text"
                            placeholder="Search pages (e.g. booking, inventory, sales report)"
                            class="input input-sm input-bordered w-full rounded-md pl-9 text-xs bg-white"
                            :class="
                                searchHasError
                                    ? 'input-error'
                                    : 'border-gray-300'
                            "
                        />
                        <kbd
                            class="kbd kbd-xs absolute inset-y-0 right-2 my-auto hidden md:inline-flex text-[10px]"
                        >
                            ↵
                        </kbd>
                    </div>
                </form>
                <!-- ============ /NAVBAR SEARCH ============ -->

                <div class="flex-none flex items-center gap-2">
                    <!-- Notifications bell (unchanged) -->
                    <div ref="dropdownRef" class="dropdown dropdown-end">
                        <button
                            type="button"
                            class="btn btn-sm relative"
                            :aria-label="`Notifications (${notifications.total})`"
                            @click="notificationsOpen = !notificationsOpen"
                        >
                            <i
                                class="hgi hgi-stroke hgi-rounded hgi-notification-01 text-lg"
                            ></i>
                            <span
                                v-if="notifications.total > 0"
                                class="absolute -top-0.5 -right-0.5 badge badge-error badge-sm rounded-full font-bold text-[10px] min-w-5 h-5 flex items-center justify-center"
                            >
                                {{ totalBadge }}
                            </span>
                        </button>

                        <div
                            v-if="notificationsOpen"
                            class="dropdown-content z-50 mt-2 w-[calc(100vw-1.5rem)] max-w-sm sm:w-96 bg-base-100 rounded-2xl shadow-xl border border-base-300 overflow-hidden"
                        >
                            <div
                                class="p-3 border-b border-base-200 flex items-center justify-between"
                            >
                                <p class="font-semibold text-sm">
                                    Notifications
                                </p>
                                <button
                                    type="button"
                                    class="btn btn-ghost btn-xs btn-circle"
                                    :disabled="loadingNotifications"
                                    title="Refresh"
                                    @click="fetchNotifications"
                                >
                                    <span
                                        v-if="loadingNotifications"
                                        class="loading loading-spinner loading-xs"
                                    ></span>
                                    <i
                                        v-else
                                        class="hgi hgi-stroke hgi-rounded hgi-refresh text-sm"
                                    ></i>
                                </button>
                            </div>

                            <div
                                v-if="
                                    notifications.total === 0 &&
                                    !loadingNotifications
                                "
                                class="p-6 text-center"
                            >
                                <div
                                    class="rounded-full bg-base-200 w-12 h-12 mx-auto flex items-center justify-center mb-2"
                                >
                                    <i
                                        class="hgi hgi-stroke hgi-rounded hgi-notification-off text-2xl opacity-50"
                                    ></i>
                                </div>
                                <p class="text-sm font-medium">All caught up</p>
                                <p class="text-xs opacity-60 mt-1">
                                    No new bookings or inventory alerts.
                                </p>
                            </div>

                            <div
                                v-else
                                class="max-h-96 overflow-y-auto divide-y divide-base-200"
                            >
                                <div
                                    v-if="notifications.bookings.length"
                                    class="p-2"
                                >
                                    <p
                                        class="text-xs uppercase tracking-widest opacity-60 font-medium px-2 py-1 flex items-center justify-between"
                                    >
                                        <span>
                                            <i
                                                class="hgi hgi-stroke hgi-rounded hgi-calendar-03 mr-1"
                                            ></i>
                                            Incoming Bookings
                                        </span>
                                        <span
                                            class="badge badge-warning badge-sm"
                                            >{{
                                                notifications.counts.bookings
                                            }}</span
                                        >
                                    </p>
                                    <button
                                        v-for="item in notifications.bookings"
                                        :key="item.id"
                                        type="button"
                                        class="w-full text-left rounded-lg hover:bg-base-200 p-2 transition-colors"
                                        @click="goTo(item.url)"
                                    >
                                        <p class="font-medium text-sm truncate">
                                            {{ item.title }}
                                        </p>
                                        <p class="text-xs opacity-70 truncate">
                                            {{ item.subtitle }}
                                        </p>
                                        <p class="text-xs opacity-60 mt-0.5">
                                            {{ item.meta }}
                                        </p>
                                    </button>
                                </div>

                                <div
                                    v-if="notifications.out_of_stock.length"
                                    class="p-2"
                                >
                                    <p
                                        class="text-xs uppercase tracking-widest opacity-60 font-medium px-2 py-1 flex items-center justify-between"
                                    >
                                        <span>
                                            <i
                                                class="hgi hgi-stroke hgi-rounded hgi-alert-02 mr-1"
                                            ></i>
                                            Out of Stock
                                        </span>
                                        <span
                                            class="badge badge-error badge-sm"
                                            >{{
                                                notifications.counts
                                                    .out_of_stock
                                            }}</span
                                        >
                                    </p>
                                    <button
                                        v-for="item in notifications.out_of_stock"
                                        :key="item.id"
                                        type="button"
                                        class="w-full text-left rounded-lg hover:bg-base-200 p-2 transition-colors"
                                        @click="goTo(item.url)"
                                    >
                                        <p class="font-medium text-sm truncate">
                                            {{ item.title }}
                                        </p>
                                        <p class="text-xs opacity-70 truncate">
                                            {{ item.subtitle }}
                                        </p>
                                    </button>
                                </div>

                                <div
                                    v-if="notifications.low_stock.length"
                                    class="p-2"
                                >
                                    <p
                                        class="text-xs uppercase tracking-widest opacity-60 font-medium px-2 py-1 flex items-center justify-between"
                                    >
                                        <span>
                                            <i
                                                class="hgi hgi-stroke hgi-rounded hgi-alert-01 mr-1"
                                            ></i>
                                            Low Stock
                                        </span>
                                        <span
                                            class="badge badge-warning badge-sm"
                                            >{{
                                                notifications.counts.low_stock
                                            }}</span
                                        >
                                    </p>
                                    <button
                                        v-for="item in notifications.low_stock"
                                        :key="item.id"
                                        type="button"
                                        class="w-full text-left rounded-lg hover:bg-base-200 p-2 transition-colors"
                                        @click="goTo(item.url)"
                                    >
                                        <p class="font-medium text-sm truncate">
                                            {{ item.title }}
                                        </p>
                                        <p class="text-xs opacity-70 truncate">
                                            {{ item.subtitle }}
                                        </p>
                                        <p class="text-xs opacity-60 mt-0.5">
                                            {{ item.meta }}
                                        </p>
                                    </button>
                                </div>
                            </div>

                            <div
                                class="p-2 border-t border-base-200 text-center"
                            >
                                <button
                                    type="button"
                                    class="btn btn-ghost btn-sm rounded-full w-full"
                                    @click="fetchNotifications"
                                >
                                    <i
                                        class="hgi hgi-stroke hgi-rounded hgi-refresh"
                                    ></i>
                                    Refresh
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Avatar dropdown (Profile only — logout is in sidebar) -->
                    <div class="dropdown dropdown-end cursor-pointer">
                        <div
                            tabindex="0"
                            role="button"
                            class="p-1 border border-gray-300 rounded-sm shadow-sm flex items-center gap-1"
                        >
                            <div class="avatar">
                                <div
                                    class="w-10 rounded flex justify-center items-center bg-gray-200 border border-gray-300"
                                >
                                    {{ initials }}
                                </div>
                            </div>
                            <div class="px-1">
                                <p class="text-xs font-medium line-clamp-1">
                                    {{ user }}
                                </p>
                                <p class="text-xs font-medium text-gray-500">
                                    {{ roleLabel }}
                                </p>
                            </div>
                        </div>

                        <ul
                            tabindex="-1"
                            class="dropdown-content menu bg-base-100 rounded-box z-1 w-52 p-2 shadow-sm"
                        >
                            <li>
                                <Link class="btn btn-xs btn-ghost"
                                    >Profile</Link
                                >
                            </li>
                        </ul>
                    </div>
                </div>
            </div>

            <!-- Page content -->
            <main class="min-h-screen bg-slate-100 p-3">
                <slot></slot>
                <Toaster />
            </main>
        </div>

        <!-- Sidebar -->
        <div class="drawer-side">
            <label
                for="my-drawer-2"
                aria-label="close sidebar"
                class="drawer-overlay"
            ></label>

            <!-- Flex column so nav scrolls and logout sticks to bottom -->
            <div class="bg-white min-h-full w-64 flex flex-col">
                <!-- Brand -->
                <div class="p-4">
                    <div
                        class="p-3 w-full border border-gray-300 rounded-sm shadow-sm bg-linear-to-tl to-pink-400 from-pink-500"
                    >
                        <h1
                            class="text-center font-black text-lg text-yellow-400"
                        >
                            MI BELLA - VIDA
                        </h1>
                        <h3 class="text-center font-bold text-yellow-400">
                            BEAUTY SALON AND SPA
                        </h3>
                    </div>
                </div>

                <!-- Nav links (scrollable) -->
                <div class="flex-1 overflow-y-auto px-4 pb-4">
                    <ul class="menu p-0">
                        <template
                            v-for="group in navLinks"
                            :key="group.category"
                        >
                            <li
                                class="menu-title text-xs text-gray-400 uppercase tracking-wider px-3 mt-3"
                            >
                                {{ group.category }}
                            </li>

                            <li
                                v-for="navLink in group.links"
                                :key="navLink.label"
                                class="mb-1"
                            >
                                <template v-if="navLink.children">
                                    <details
                                        :open="
                                            navLink.children.some((child) =>
                                                $page.url.startsWith(
                                                    child.link,
                                                ),
                                            )
                                        "
                                    >
                                        <summary
                                            class="mb-1 flex items-center gap-2"
                                            :class="{
                                                'bg-secondary text-white mb-1':
                                                    $page.url.startsWith(
                                                        navLink.link,
                                                    ),
                                            }"
                                        >
                                            <i :class="navLink.icon"></i>
                                            <span>{{ navLink.label }}</span>
                                        </summary>
                                        <ul>
                                            <li
                                                v-for="child in navLink.children"
                                                :key="child.label"
                                                class="mb-1"
                                            >
                                                <Link
                                                    :href="child.link"
                                                    class="flex items-center gap-2"
                                                    :class="{
                                                        'bg-secondary text-white':
                                                            $page.url ===
                                                            child.link,
                                                    }"
                                                >
                                                    <i :class="child.icon"></i>
                                                    <span>{{
                                                        child.label
                                                    }}</span>
                                                </Link>
                                            </li>
                                        </ul>
                                    </details>
                                </template>

                                <template v-else>
                                    <Link
                                        :href="navLink.link"
                                        class="flex items-center gap-2"
                                        :class="{
                                            'bg-secondary text-white':
                                                $page.url === navLink.link,
                                        }"
                                    >
                                        <i :class="navLink.icon"></i>
                                        <span>{{ navLink.label }}</span>
                                    </Link>
                                </template>
                            </li>
                        </template>
                    </ul>
                </div>

                <!-- Fixed logout at bottom -->
                <div class="p-4 border-t border-gray-200 bg-white">
                    <button
                        type="button"
                        class="btn btn-sm btn-block justify-start gap-2 border border-red-200 bg-red-50 text-red-600 hover:bg-red-100"
                        @click="logout"
                    >
                        <i
                            class="hgi hgi-stroke hgi-rounded hgi-logout-01 text-base"
                        ></i>
                        Logout
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>
