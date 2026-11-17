<script setup>
import { computed, onMounted, ref } from "vue";
import ResortChart from "./ResortChart.vue";
import { allowedPages, dateOnly, money, quote, request } from "./resort-api";

const user = ref(null),
    policies = ref({}),
    csrf = ref(""),
    ready = ref(false),
    busy = ref(false),
    error = ref(""),
    success = ref("");
const mode = ref(
    ["/manage", "/owner-dashboard", "/staff-dashboard", "/dashboard"].includes(
        location.pathname,
    )
        ? "manage"
        : location.pathname === "/resort"
          ? "website"
          : "login",
);
const page = ref("dashboard"),
    mobileNav = ref(false),
    rows = ref([]),
    pagination = ref({}),
    dashboard = ref({
        metrics: {},
        recent: [],
        upcoming: [],
        activity: [],
        revenue: [],
    });
const search = ref(""),
    statusFilter = ref(""),
    selected = ref(null),
    modal = ref(null),
    form = ref({}),
    formFields = ref([]),
    details = ref(null),
    receipt = ref(null);
const login = ref({ login: "", password: "" });
const authLinks = {
    login: document.getElementById("resort-app")?.dataset.loginUrl || "/login",
    signup:
        document.getElementById("resort-app")?.dataset.signupUrl || "/sign-up",
};
const heroImage = computed(() => rows.value.find((room) => room.image)?.image);
function hideHeroImage() {
    const room = rows.value.find((room) => room.image === heroImage.value);
    if (room) room.image = null;
}
const today = new Date().toLocaleDateString("en-CA", {
    timeZone: "Asia/Manila",
});
const filters = ref({
    check_in: "",
    check_out: "",
    guests: 1,
    type: "",
    min_price: "",
    max_price: "",
});
const lookup = ref({ reference: "", phone: "" }),
    lookupResult = ref(null),
    bookingResult = ref(null);
const report = ref({
    from: today.slice(0, 7) + "-01",
    to: today,
    type: "daily",
});
const reportData = ref({ rows: [], groups: {}, revenue: 0 });
const pages = computed(() => allowedPages(user.value?.role));
const canEditRooms = computed(() =>
    ["owner", "manager", "staff"].includes(user.value?.role),
);
const canDeleteRooms = computed(() =>
    ["owner", "manager", "staff"].includes(user.value?.role),
);
const total = computed(() =>
    quote(
        selected.value?.rate || 0,
        form.value.check_in,
        form.value.check_out,
        selected.value?.type === "Cottage" ? form.value.units : 1,
    ),
);
const title = computed(
    () =>
        ({
            dashboard: `${user.value?.role === "owner" ? "Owner" : user.value?.role === "manager" ? "Management" : "Staff"} dashboard`,
            resources: "Rooms & facilities",
            bookings: "Reservations",
            customers: "Guest directory",
            payments: "Payment records",
            reports: "Reports & analytics",
            users: "Team accounts",
            settings: "Resort policies",
            activity: "Audit trail",
            notifications: "Notification delivery",
        })[page.value],
);
const labels = {
    name: "Full name",
    email: "Email address",
    phone: "Contact number",
    address: "Address",
    username: "Username",
    password: "Password (12+ characters)",
    password_confirmation: "Confirm password",
    role: "Role",
    is_active: "Active account",
    type: "Space type",
    description: "Description",
    capacity: "Maximum guests",
    capacity_unlimited: "No guest limit",
    quantity: "Cottage quantity",
    units: "Cottages requested",
    rate: "Rate per day / night (PHP)",
    status: "Status",
    amenities: "Amenities (comma separated)",
    image: "Photo (JPG, PNG, WebP; max 2 MB)",
    resource_id: "Room / facility ID",
    guest_name: "Guest full name",
    guest_email: "Guest email",
    guest_phone: "Guest contact number",
    guest_address: "Guest address",
    check_in: "Check-in",
    check_out: "Check-out",
    guests: "Number of guests",
    payment_method: "Choose how you plan to pay",
    notes: "Special requests",
    booking_id: "Booking ID",
    amount: "Amount (PHP)",
    method: "Payment method",
    reference: "Transaction reference",
    paid_at: "Payment date",
    refund_reference: "Completed refund reference",
    current_password: "Your current password",
    review_notes: "Verification / refund notes",
};
const pretty = (key) =>
    labels[key] ||
    key.replaceAll("_", " ").replace(/^./, (c) => c.toUpperCase());
const options = (key) =>
    ({
        type: ["Room", "Cottage", "Function Hall", "Pool"],
        role:
            user.value?.role === "manager"
                ? ["staff", "user"]
                : ["owner", "manager", "staff", "user"],
        status:
            modal.value === "resource"
                ? ["available", "maintenance", "archived"]
                : [
                      "pending",
                      "confirmed",
                      "checked-in",
                      "checked-out",
                      "cancelled",
                      "completed",
                  ],
        method: ["cash", "gcash", "bank_transfer", "card"],
        payment_method: ["cash", "gcash", "bank_transfer", "card"],
    })[key];
const fieldType = (key) =>
    /email/.test(key)
        ? "email"
        : /password/.test(key)
          ? "password"
          : ["check_in", "check_out", "paid_at"].includes(key)
            ? "date"
            : [
                    "capacity",
                    "quantity",
                    "units",
                    "rate",
                    "guests",
                    "amount",
                    "booking_id",
                    "resource_id",
                ].includes(key)
              ? "number"
              : "text";
const paymentMethodLabel = (method) =>
    ({
        cash: "Cash",
        gcash: "GCash",
        bank_transfer: "Bank Transfer",
        card: "Card",
    })[method] || "Not selected";
const bookingPaymentStatus = (row) =>
    Number(row.pending_payment_amount || 0) > 0
        ? "Awaiting verification"
        : Number(row.total_amount || 0) > 0 &&
            Number(row.paid_amount || 0) >= Number(row.total_amount || 0)
          ? "Paid"
          : Number(row.paid_amount || 0) > 0
            ? "Partially paid"
            : "Unpaid";
const query = (object) =>
    new URLSearchParams(
        Object.entries(object).filter(
            ([, value]) =>
                value !== "" && value !== null && value !== undefined,
        ),
    ).toString();
const api = (path, options = {}) =>
    request(path, { csrf: csrf.value, ...options });

async function run(action) {
    if (busy.value) return;
    busy.value = true;
    error.value = "";
    success.value = "";
    try {
        await action();
    } catch (e) {
        error.value = e.message;
        if (e.status === 401 || e.status === 419) {
            user.value = null;
            mode.value = "login";
        }
    } finally {
        busy.value = false;
    }
}
async function load(number = 1) {
    if (mode.value === "website") {
        const data = await api(
            `resources?${query({ ...filters.value, q: search.value, page: number })}`,
        );
        rows.value = data.data;
        pagination.value = data;
        return;
    }
    if (page.value === "dashboard") dashboard.value = await api("dashboard");
    else if (page.value === "reports")
        reportData.value = await api(
            `reports?${query({ ...report.value, q: search.value })}`,
        );
    else if (page.value === "settings") form.value = { ...policies.value };
    else {
        const data = await api(
            `${page.value}?${query({ q: search.value, page: number, status: page.value === "bookings" ? statusFilter.value : undefined, all: page.value === "resources" ? 1 : undefined })}`,
        );
        rows.value = data.data;
        pagination.value = data;
    }
}
function navigate(next) {
    page.value = next;
    search.value = "";
    mobileNav.value = false;
    details.value = null;
    receipt.value = null;
    run(() => load());
}
function website() {
    mode.value = "website";
    search.value = "";
    run(() => load());
}
async function signIn() {
    await run(async () => {
        const data = await api("login", { method: "POST", body: login.value });
        user.value = data.user;
        csrf.value = data.csrf;
        policies.value = data.policies;
        login.value.password = "";
        if (pages.value.length) {
            mode.value = "manage";
            page.value = "dashboard";
            await load();
        } else {
            mode.value = "website";
            await load();
        }
    });
}
async function signOut() {
    await run(async () => {
        const data = await api("logout", { method: "POST" });
        csrf.value = data.csrf;
        user.value = null;
        mode.value = "login";
        rows.value = [];
        details.value = null;
    });
}
function open(kind, row = null) {
    if (kind === "booking" && mode.value === "website") {
        error.value =
            "Please contact the resort. Staff will create your booking.";
        return;
    }
    error.value = "";
    success.value = "";
    modal.value = kind;
    selected.value = row;
    if (kind === "resource") {
        formFields.value = [
            "name",
            "type",
            "description",
            "capacity",
            "capacity_unlimited",
            "quantity",
            "rate",
            "amenities",
            "status",
            "image",
        ];
        form.value = row
            ? {
                  ...row,
                  capacity_unlimited: row.capacity === null,
                  amenities: (row.amenities || []).join(", "),
                  status: row.status === "booked" ? "available" : row.status,
              }
            : {
                  type: "Room",
                  capacity: 2,
                  capacity_unlimited: false,
                  quantity: 1,
                  rate: 0,
                  status: "available",
                  amenities: "",
              };
    } else if (kind === "customer") {
        formFields.value = ["name", "email", "phone", "address"];
        form.value = row ? { ...row } : {};
    } else if (kind === "user") {
        formFields.value = [
            "name",
            "username",
            "email",
            "role",
            "is_active",
            "password",
            "password_confirmation",
        ];
        form.value = row
            ? { ...row, password: "", password_confirmation: "" }
            : { role: "staff", is_active: true };
    } else if (kind === "payment") {
        formFields.value = [
            "booking_id",
            "amount",
            "method",
            "reference",
            "paid_at",
        ];
        form.value = {
            method: row?.payment_method || "cash",
            paid_at: today,
            booking_id: row?.id,
        };
    } else if (kind === "review") {
        formFields.value =
            row.nextStatus === "refunded"
                ? ["review_notes", "refund_reference", "current_password"]
                : ["review_notes"];
        form.value = { status: row.nextStatus };
    } else if (kind === "booking") {
        formFields.value =
            mode.value === "website"
                ? [
                      "guest_name",
                      "guest_email",
                      "guest_phone",
                      "guest_address",
                      "check_in",
                      "check_out",
                      "guests",
                      "payment_method",
                      ...(row?.type === "Cottage" ? ["units"] : []),
                      "notes",
                  ]
                : [
                      "resource_id",
                      "guest_name",
                      "guest_email",
                      "guest_phone",
                      "guest_address",
                      "check_in",
                      "check_out",
                      "guests",
                      "units",
                      "payment_method",
                      "notes",
                  ];
        form.value = {
            resource_id: row?.id,
            check_in: filters.value.check_in,
            check_out: filters.value.check_out,
            guests: filters.value.guests || 1,
            units: 1,
            privacy_consent: false,
            payment_method: "",
        };
    } else if (kind === "reschedule") {
        formFields.value = ["check_in", "check_out"];
        form.value = {
            check_in: dateOnly(row.check_in),
            check_out: dateOnly(row.check_out),
        };
    }
}
async function save() {
    await run(async () => {
        let path,
            method = "POST",
            body = { ...form.value };
        if (modal.value === "resource") {
            path = selected.value
                ? `resources/${selected.value.id}`
                : "resources";
            const data = new FormData();
            for (const key of formFields.value.filter(
                (k) =>
                    !["image", "amenities", "capacity_unlimited"].includes(k),
            ))
                data.append(
                    key,
                    key === "capacity" && body.capacity_unlimited
                        ? ""
                        : (body[key] ?? ""),
                );
            const amenities = (body.amenities || "")
                .split(",")
                .map((a) => a.trim())
                .filter(Boolean);
            amenities.forEach((a) => data.append("amenities[]", a));
            if (!amenities.length) data.append("amenities", "");
            if (body.image instanceof File) data.append("image", body.image);
            for (const image of body.gallery || [])
                data.append("gallery[]", image);
            body = data;
        } else if (modal.value === "customer" || modal.value === "user") {
            path = modal.value === "customer" ? "customers" : "users";
            if (selected.value) {
                path += `/${selected.value.id}`;
                method = "PUT";
            }
        } else if (modal.value === "booking")
            path = mode.value === "website" ? "reservations" : "bookings";
        else if (modal.value === "payment") path = "payments";
        else if (modal.value === "review") {
            path = `payments/${selected.value.id}`;
            method = "PATCH";
        } else if (modal.value === "reschedule") {
            path = `bookings/${selected.value.id}`;
            method = "PATCH";
        }
        const result = await api(path, { method, body });
        if (modal.value === "booking" && mode.value === "website") {
            bookingResult.value = result;
            lookup.value = {
                reference: result.reference,
                secret: result.secret,
            };
        }
        modal.value = null;
        success.value = "Saved successfully.";
        if (mode.value === "manage") await load();
        else await load();
    });
}
async function bookingStatus(row, status) {
    const body = { status };
    if (status === "cancelled") {
        const reason = window.prompt("Reason for cancellation (required):");
        if (!reason?.trim()) return;
        body.cancellation_reason = reason;
    } else if (!window.confirm(`Change ${row.reference} to ${status}?`)) return;
    await run(async () => {
        await api(`bookings/${row.id}`, { method: "PATCH", body });
        await load();
        success.value = "Booking status updated.";
    });
}
async function removeResource(row) {
    if (
        !window.confirm(
            `Remove ${row.name}? Listings with booking history will be archived.`,
        )
    )
        return;
    await run(async () => {
        await api(`resources/${row.id}`, { method: "DELETE" });
        await load();
        success.value = "Listing removed or archived.";
    });
}
async function findBooking() {
    await run(async () => {
        lookupResult.value = await api("lookup", {
            method: "POST",
            body: lookup.value,
        });
    });
}
async function changePublic(action) {
    if (!window.confirm(`Request ${action} for this reservation?`)) return;
    await run(async () => {
        lookupResult.value = await api("reservation-change", {
            method: "POST",
            body: {
                ...lookup.value,
                action,
                check_in: filters.value.check_in || undefined,
                check_out: filters.value.check_out || undefined,
            },
        });
        success.value = "Reservation updated.";
    });
}
async function saveSettings() {
    await run(async () => {
        policies.value = await api("settings", {
            method: "PUT",
            body: form.value,
        });
        success.value = "Policies saved.";
    });
}
async function retry(row) {
    await run(async () => {
        await api(`notifications/${row.id}/retry`, { method: "POST" });
        await load();
        success.value = "Retry queued.";
    });
}
async function refreshNotification(row) {
    await run(async () => {
        await api(`notifications/${row.id}/refresh`, { method: "POST" });
        await load();
    });
}
async function removeImage(image) {
    if (!window.confirm("Remove this gallery photo?")) return;
    await run(async () => {
        await api(`resources/${selected.value.id}/images/${image.id}`, {
            method: "DELETE",
        });
        selected.value.images = selected.value.images.filter(
            (item) => item.id !== image.id,
        );
        await load();
    });
}
function reportExport() {
    window.location.assign(
        `/api/v1/reports?${query({ ...report.value, q: search.value, format: "csv" })}`,
    );
}
function printPage() {
    window.print();
}
onMounted(async () => {
    await run(async () => {
        const data = await api("session");
        user.value = data.user;
        policies.value = data.policies;
        csrf.value = data.csrf;
        if (mode.value === "manage" && !pages.value.length)
            mode.value = "login";
        if (mode.value !== "login") await load();
    });
    ready.value = true;
});
</script>

<template>
    <div
        v-if="!ready"
        class="grid min-h-screen place-items-center"
        role="status"
    >
        Preparing your resort workspace…
    </div>
    <div v-else :aria-busy="busy">
        <header
            class="no-print sticky top-0 z-30 flex items-center justify-between gap-2 border-b border-slate-200 bg-white/95 px-4 py-4 backdrop-blur sm:gap-5 sm:px-6 lg:px-12"
        >
            <a
                href="/resort"
                class="flex items-center gap-3"
                aria-label="NextGen Pascual Resort home"
            >
                <span
                    class="grid size-10 place-items-center rounded-xl bg-resort text-xl font-bold text-white"
                    >N</span
                >
                <span
                    ><strong class="block text-xs tracking-tight sm:text-base"
                        >NEXTGEN
                        <span class="block font-normal sm:inline"
                            >PASCUAL</span
                        ></strong
                    ><span
                        class="hidden text-[10px] uppercase tracking-[0.25em] text-slate-500 sm:block"
                        >Your next getaway</span
                    ></span
                >
            </a>
            <nav
                v-if="mode === 'website'"
                class="hidden items-center gap-7 text-sm font-medium text-slate-600 lg:flex"
                aria-label="Resort navigation"
            >
                <a href="#spaces" class="hover:text-teal-800"
                    >Rooms &amp; facilities</a
                ><a href="#reservation" class="hover:text-teal-800"
                    >My reservation</a
                ><a href="#contact" class="hover:text-teal-800">Contact</a>
            </nav>
            <div
                class="ml-auto flex shrink-0 items-center gap-2 text-sm sm:gap-3 lg:ml-0"
            >
                <button
                    v-if="mode !== 'website'"
                    class="hidden text-teal-800 sm:block"
                    @click="website"
                >
                    Explore the resort ↗
                </button>
                <button
                    v-if="user && mode === 'website' && pages.length"
                    class="btn-secondary"
                    @click="
                        mode = 'manage';
                        navigate('dashboard');
                    "
                >
                    Workspace
                </button>
                <button
                    v-if="user"
                    class="btn-secondary"
                    :disabled="busy"
                    @click="signOut"
                >
                    Sign out
                </button>
                <template v-else
                    ><a
                        :href="authLinks.signup"
                        class="rounded-full border border-teal-700 px-3 py-2 text-xs font-semibold text-teal-800 transition hover:bg-teal-50 sm:px-5 sm:text-sm"
                        >Sign up</a
                    ><a
                        :href="authLinks.login"
                        class="rounded-full bg-resort px-3 py-2 text-xs font-semibold text-white transition hover:bg-teal-800 sm:px-5 sm:text-sm"
                        >Log in</a
                    ></template
                >
                <button
                    v-if="mode === 'manage'"
                    class="btn-secondary md:hidden"
                    aria-label="Toggle navigation"
                    :aria-expanded="mobileNav"
                    @click="mobileNav = !mobileNav"
                >
                    ☰
                </button>
            </div>
        </header>

        <div
            v-if="error"
            class="fixed inset-x-4 top-24 z-50 mx-auto max-w-2xl rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800 shadow"
            role="alert"
        >
            {{ error }}
            <button
                class="float-right px-2"
                aria-label="Dismiss error"
                @click="error = ''"
            >
                ×
            </button>
        </div>
        <div
            v-if="success"
            class="no-print mx-auto mt-4 max-w-4xl rounded-xl bg-teal-100 p-3 text-sm text-teal-900"
            role="status"
        >
            {{ success }}
        </div>
        <div
            v-if="busy"
            class="no-print fixed inset-x-0 top-0 z-[60] h-1 animate-pulse bg-teal-600"
            role="status"
            aria-label="Loading"
        ></div>

        <main
            v-if="mode === 'login'"
            class="mx-auto grid min-h-[85vh] max-w-6xl items-center gap-12 px-6 py-16 lg:grid-cols-2"
        >
            <section
                class="relative order-2 overflow-hidden rounded-[2rem] bg-resort p-10 text-white md:p-16 lg:order-1"
            >
                <span class="text-xs uppercase tracking-[0.3em] text-teal-200"
                    >A thoughtful stay starts here</span
                >
                <h1 class="mt-8 font-serif text-5xl leading-tight md:text-6xl">
                    Room to relax.<br />Space to connect.
                </h1>
                <p class="mt-6 max-w-sm leading-7 text-teal-100">
                    A welcoming escape, and a simpler way to care for every
                    guest. Welcome to NextGen Pascual Resort.
                </p>
                <button
                    class="mt-10 rounded-full border border-teal-200 px-6 py-3 text-sm hover:bg-teal-900"
                    @click="website"
                >
                    Discover rooms & facilities →
                </button>
                <div
                    class="mt-20 flex gap-6 border-t border-white/20 pt-5 text-xs text-teal-100"
                >
                    <span>Philippine hospitality</span
                    ><span>Memorable gatherings</span>
                </div>
            </section>
            <section class="order-1 mx-auto w-full max-w-md lg:order-2">
                <p class="eyebrow">Your resort workspace</p>
                <h2 class="mt-3 text-3xl font-semibold">Welcome back</h2>
                <p class="mt-3 text-slate-500">
                    Sign in to manage reservations and guest experiences.
                </p>
                <form class="mt-8 grid gap-5" @submit.prevent="signIn">
                    <label
                        >Username or email<input
                            v-model="login.login"
                            name="login"
                            autocomplete="username"
                            required
                            placeholder="Enter your username or email"
                    /></label>
                    <label
                        >Password<input
                            v-model="login.password"
                            name="password"
                            type="password"
                            autocomplete="current-password"
                            required
                            placeholder="Enter your password"
                    /></label>
                    <a
                        href="/forgot-password"
                        class="text-right text-sm text-teal-700"
                        >Forgot password?</a
                    >
                    <button class="btn py-3.5" :disabled="busy">
                        {{ busy ? "Signing in…" : "Sign in to workspace →" }}
                    </button>
                </form>
                <p
                    class="mt-8 border-t border-slate-200 pt-6 text-center text-sm text-slate-500"
                >
                    Planning a visit?
                    <button
                        class="font-semibold text-teal-800"
                        @click="website"
                    >
                        Browse the resort
                    </button>
                </p>
            </section>
        </main>

        <main
            v-else-if="mode === 'website'"
            class="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-9"
        >
            <section
                class="relative overflow-hidden rounded-[2rem] bg-resort text-white"
            >
                <div
                    aria-hidden="true"
                    class="pointer-events-none absolute -left-28 -top-32 size-96 rounded-full border border-white/10"
                ></div>
                <div
                    class="relative grid items-center gap-10 px-7 pb-20 pt-10 sm:px-10 md:grid-cols-[1.15fr_1fr] md:gap-12 md:px-14 md:pb-24 md:pt-14"
                >
                    <div>
                        <p
                            class="inline-flex items-center gap-2 rounded-full border border-teal-300/30 bg-white/5 px-4 py-2 text-[10px] font-semibold uppercase tracking-[0.2em] text-teal-100"
                        >
                            <span
                                class="size-1.5 rounded-full bg-teal-200"
                            ></span
                            >Welcome to {{ policies.resort_name }}
                        </p>
                        <h1
                            class="mt-6 font-serif text-5xl leading-[1.08] tracking-tight sm:text-6xl lg:text-7xl"
                        >
                            A little escape.<br /><span class="text-teal-200"
                                >A lot to remember.</span
                            >
                        </h1>
                        <p
                            class="mt-6 max-w-md text-sm leading-7 text-teal-50/85 sm:text-base"
                        >
                            {{
                                policies.introduction ||
                                "Slow down, spend time together, and find your favorite place to unwind at NextGen Pascual Resort."
                            }}
                        </p>
                        <div class="mt-8 flex flex-wrap items-center gap-4">
                            <a
                                href="#availability"
                                class="inline-flex items-center gap-3 rounded-full bg-white px-6 py-3 text-sm font-semibold text-resort transition hover:bg-teal-50"
                                >Plan your stay
                                <span aria-hidden="true">↗</span></a
                            ><a
                                href="#spaces"
                                class="text-sm font-medium text-white underline decoration-white/40 underline-offset-4"
                                >Explore the resort</a
                            >
                        </div>
                        <p class="mt-8 text-xs tracking-wide text-teal-100/80">
                            Comfortable stays · Meaningful celebrations · Time
                            together
                        </p>
                    </div>
                    <div class="relative min-w-0">
                        <div
                            class="overflow-hidden rounded-t-[6rem] rounded-b-3xl border border-white/20 bg-teal-900/30"
                        >
                            <img
                                v-if="heroImage"
                                :src="`/storage/${heroImage}`"
                                alt="A space to enjoy at NextGen Pascual Resort"
                                class="h-56 w-full object-cover sm:h-72 md:h-80"
                                @error="hideHeroImage"
                            />
                            <div
                                v-else
                                class="relative flex min-h-64 flex-col justify-center gap-3 bg-gradient-to-br from-teal-800 to-teal-950 px-8 py-10 text-center md:min-h-80"
                            >
                                <span
                                    class="text-xs uppercase tracking-[0.3em] text-teal-200"
                                    >Make yourself at home</span
                                >
                                <p class="font-serif text-5xl leading-tight">
                                    Stay.<br />Gather.<br />Unwind.
                                </p>
                            </div>
                            <div
                                class="flex items-center justify-between gap-4 bg-white p-5 text-slate-800"
                            >
                                <div>
                                    <p
                                        class="text-[10px] font-bold uppercase tracking-[0.2em] text-teal-700"
                                    >
                                        Your getaway awaits
                                    </p>
                                    <p class="mt-1 text-sm font-semibold">
                                        Rooms, cottages &amp; spaces to
                                        celebrate
                                    </p>
                                </div>
                                <a
                                    href="#spaces"
                                    aria-label="Explore rooms and facilities"
                                    class="grid size-10 shrink-0 place-items-center rounded-full bg-teal-50 text-xl text-teal-800"
                                    >↗</a
                                >
                            </div>
                        </div>
                    </div>
                </div>
            </section>
            <form
                id="availability"
                class="panel relative z-10 mx-3 -mt-10 grid scroll-mt-28 items-end gap-4 p-5 shadow-lg sm:mx-6 sm:grid-cols-2 sm:p-7 lg:grid-cols-4"
                @submit.prevent="run(() => load())"
            >
                <div
                    class="flex items-center justify-between gap-4 border-b border-slate-100 pb-4 sm:col-span-2 lg:col-span-4"
                >
                    <div>
                        <p class="eyebrow">Start your getaway</p>
                        <h2 class="mt-1 text-xl font-semibold">
                            Find your perfect stay
                        </h2>
                    </div>
                    <span class="hidden text-xs text-slate-500 sm:block"
                        >Choose your dates. Discover your space.</span
                    >
                </div>
                <label
                    >Check-in<input
                        v-model="filters.check_in"
                        type="date"
                        :min="today"
                        :required="!!filters.check_out" /></label
                ><label
                    >Check-out<input
                        v-model="filters.check_out"
                        type="date"
                        :min="filters.check_in || today"
                        :required="!!filters.check_in"
                /></label>
                <label
                    >Guests<input
                        v-model="filters.guests"
                        type="number"
                        min="1"
                        required /></label
                ><label
                    >Space type<select v-model="filters.type">
                        <option value="">All spaces</option>
                        <option>Room</option>
                        <option>Cottage</option>
                        <option>Function Hall</option>
                        <option>Pool</option>
                    </select></label
                >
                <label
                    >Minimum price (PHP)<input
                        v-model="filters.min_price"
                        type="number"
                        min="0" /></label
                ><label
                    >Maximum price (PHP)<input
                        v-model="filters.max_price"
                        type="number"
                        min="0" /></label
                ><label
                    >Search by name<input
                        v-model="search"
                        placeholder="Room or facility name" /></label
                ><button class="btn" :disabled="busy">
                    Search availability
                </button>
            </form>
            <section id="spaces" class="mt-14 scroll-mt-28">
                <p class="eyebrow">Find your perfect setting</p>
                <h2 class="mt-2 text-3xl font-semibold">Rooms & facilities</h2>
                <p class="mt-2 text-sm text-slate-500">
                    Booked spaces may still have availability on other dates.
                    The system checks the dates you select before accepting a
                    reservation.
                </p>
                <div class="mt-6 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                    <article
                        v-for="room in rows"
                        :key="room.id"
                        class="panel overflow-hidden transition duration-300 hover:-translate-y-1 hover:shadow-lg"
                    >
                        <img
                            v-if="room.image"
                            :src="`/storage/${room.image}`"
                            :alt="room.name"
                            class="h-52 w-full object-cover"
                            loading="lazy"
                            @error="room.image = null"
                        />
                        <div
                            v-else
                            class="flex h-52 items-center justify-center bg-gradient-to-br from-teal-100 to-amber-50 text-sm text-teal-800"
                        >
                            {{ room.type }} · Photo to be added by resort
                        </div>
                        <div class="p-6">
                            <div class="flex items-start justify-between gap-3">
                                <span class="eyebrow">{{ room.type }}</span
                                ><span
                                    :class="
                                        room.status === 'booked'
                                            ? 'bg-red-50 text-red-700'
                                            : 'bg-emerald-50 text-emerald-700'
                                    "
                                    class="rounded-full px-3 py-1 text-xs font-semibold capitalize"
                                    >{{ room.status }}</span
                                >
                            </div>
                            <h3 class="mt-2 text-xl font-semibold">
                                {{ room.name }}
                            </h3>
                            <p
                                class="mt-2 line-clamp-2 text-sm leading-6 text-slate-500"
                            >
                                {{ room.description }}
                            </p>
                            <p class="mt-3 text-sm">
                                {{
                                    room.capacity === null
                                        ? "No guest limit"
                                        : "Up to " + room.capacity + " guests"
                                }}<span v-if="room.type === 'Cottage'">
                                    · {{ room.quantity }} cottages total</span
                                >
                            </p>
                            <div
                                class="mt-5 flex items-center justify-between border-t border-slate-100 pt-4"
                            >
                                <strong
                                    >{{ money(room.rate)
                                    }}<span
                                        class="text-xs font-normal text-slate-400"
                                    >
                                        / day or night</span
                                    ></strong
                                ><button
                                    class="text-sm font-semibold text-teal-800"
                                    @click="details = room"
                                >
                                    View details →
                                </button>
                            </div>
                        </div>
                    </article>
                </div>
                <p
                    v-if="!rows.length"
                    class="panel mt-6 p-12 text-center text-slate-500"
                >
                    No spaces match these filters. Try other dates, capacity, or
                    prices.
                </p>
            </section>
            <section
                v-if="bookingResult"
                class="mt-10 rounded-2xl border border-teal-300 bg-teal-50 p-6"
                role="status"
            >
                <h2 class="text-xl font-semibold">
                    Reservation request received
                </h2>
                <p class="mt-3">
                    Reference: <strong>{{ bookingResult.reference }}</strong>
                </p>
                <p class="mt-2 break-all">
                    Private lookup key:
                    <strong>{{ bookingResult.secret }}</strong>
                </p>
                <p class="mt-3 text-sm">
                    Save both values securely. The key is shown only now. Your
                    booking is pending confirmation. Total:
                    {{ money(bookingResult.total_amount) }}. Payment preference:
                    {{ paymentMethodLabel(bookingResult.payment_method) }}.
                </p>
                <button class="btn-secondary mt-4" @click="printPage">
                    Print / save reference
                </button>
            </section>
            <section
                id="reservation"
                class="panel mt-12 scroll-mt-28 p-6 md:p-8"
            >
                <p class="eyebrow">Already booked?</p>
                <h2 class="mt-2 text-2xl font-semibold">
                    Find your reservation
                </h2>
                <form
                    class="mt-5 grid items-end gap-4 md:grid-cols-[1fr_2fr_auto]"
                    @submit.prevent="findBooking"
                >
                    <label
                        >Booking reference<input
                            v-model="lookup.reference"
                            required
                            autocomplete="off" /></label
                    ><label
                        >Registered contact number<input
                            v-model="lookup.phone"
                            type="tel"
                            required
                            autocomplete="off" /></label
                    ><button class="btn" :disabled="busy">
                        Look up booking
                    </button>
                </form>
                <div
                    v-if="lookupResult"
                    class="mt-6 grid gap-3 border-t border-slate-200 pt-5"
                >
                    <strong
                        >{{ lookupResult.reference }} ·
                        {{ lookupResult.resource }}</strong
                    >
                    <p>
                        {{ dateOnly(lookupResult.check_in) }} →
                        {{ dateOnly(lookupResult.check_out) }} ·
                        <span class="badge">{{ lookupResult.status }}</span>
                    </p>
                    <p>
                        Total {{ money(lookupResult.total_amount) }} ·
                        {{ lookupResult.payment_status }} · Balance
                        {{ money(lookupResult.balance) }}
                    </p>
                    <p>
                        Payment preference:
                        {{ paymentMethodLabel(lookupResult.payment_method) }}
                    </p>
                    <div class="flex flex-wrap gap-3">
                        <button
                            class="btn-secondary"
                            :disabled="busy"
                            @click="changePublic('cancel')"
                        >
                            Cancel reservation</button
                        ><button
                            class="btn-secondary"
                            :disabled="busy"
                            @click="changePublic('reschedule')"
                        >
                            Reschedule using search dates above
                        </button>
                    </div>
                </div>
            </section>
            <section
                class="panel mt-6 p-6 md:p-8"
                aria-label="Reservation and payment steps"
            >
                <h2 class="text-xl font-semibold">
                    Reservation &amp; payment steps
                </h2>
                <ol class="mt-4 grid gap-4 text-sm leading-6 md:grid-cols-3">
                    <li>
                        <strong>1. Request your stay</strong>
                        <p>
                            Contact resort staff with your dates and selected
                            space. Staff records the guest details and provides
                            your booking reference.
                        </p>
                    </li>
                    <li>
                        <strong>2. Confirm, then pay</strong>
                        <p>
                            Submit your booking request and wait for staff
                            confirmation. Once confirmed, payment instructions
                            will be emailed to you. Pay cash at the front desk,
                            or transfer to the verified GCash or bank account
                            and submit your receipt for review.
                        </p>
                    </li>
                    <li>
                        <strong>3. Arrive and settle your balance</strong>
                        <p>
                            Bring your booking reference and valid ID. Only
                            verified payments reduce your balance. Settle the
                            full amount before check-in; staff records check-in,
                            check-out, and completion.
                        </p>
                    </li>
                </ol>
                <div
                    v-if="lookupResult"
                    class="mt-6 grid gap-4 border-t border-slate-200 pt-5"
                >
                    <p v-if="lookupResult.status === 'pending'" class="text-sm">
                        Your booking is awaiting staff confirmation. Payment
                        instructions will be emailed after confirmation.
                    </p>
                    <p
                        v-if="
                            ['confirmed', 'checked-in'].includes(
                                lookupResult.status,
                            ) && Number(lookupResult.balance) > 0
                        "
                        class="text-sm"
                    >
                        Suggested advance payment still due:
                        {{ money(lookupResult.deposit_due) }}. Remaining
                        balance: {{ money(lookupResult.balance) }}. You may pay
                        the balance in cash at the front desk, even if your
                        advance payment used GCash or bank transfer.
                    </p>
                    <a
                        v-if="lookupResult.checkout_url"
                        :href="lookupResult.checkout_url"
                        class="btn justify-self-start"
                        >Continue to secure payment</a
                    >
                    <p
                        v-if="Number(lookupResult.pending_amount) > 0"
                        class="rounded-xl bg-amber-50 p-4 text-sm text-amber-900"
                    >
                        {{ money(lookupResult.pending_amount) }} is awaiting
                        confirmation. A submitted receipt or checkout return
                        does not count as verified payment.
                    </p>
                    <p class="text-sm">
                        Contact resort staff to record your payment, or sign in
                        to your linked customer account to submit proof.
                    </p>
                    <div v-if="lookupResult.payments?.length">
                        <h3 class="font-semibold">Your payment history</h3>
                        <ul class="mt-3 grid gap-3">
                            <li
                                v-for="payment in lookupResult.payments"
                                :key="payment.id"
                                class="rounded-xl border border-slate-200 p-4 text-sm"
                            >
                                <p>
                                    {{ paymentMethodLabel(payment.method) }} ·
                                    {{ money(payment.amount) }} ·
                                    <strong>{{
                                        payment.status === "failed"
                                            ? "Rejected / unsuccessful"
                                            : payment.status
                                    }}</strong>
                                </p>
                                <p v-if="payment.reference">
                                    Reference: {{ payment.reference }}
                                </p>
                                <p v-if="payment.review_notes" class="mt-1">
                                    Staff notes: {{ payment.review_notes }}
                                </p>
                            </li>
                        </ul>
                    </div>
                </div>
            </section>
            <footer
                id="contact"
                class="mt-12 grid scroll-mt-28 gap-6 border-t border-slate-200 py-8 text-sm md:grid-cols-2"
            >
                <div>
                    <strong>{{ policies.resort_name }}</strong>
                    <p class="mt-2 text-slate-500">
                        {{
                            policies.address ||
                            "Address awaiting owner configuration."
                        }}
                    </p>
                    <p class="mt-2">
                        {{
                            policies.contact_phone ||
                            "Contact number awaiting owner configuration."
                        }}
                    </p>
                    <p>{{ policies.contact_email }}</p>
                </div>
                <div>
                    <strong>Booking information</strong>
                    <p class="mt-2 text-slate-500">
                        Check-in {{ policies.check_in_time }} · Check-out
                        {{ policies.check_out_time }}
                    </p>
                </div>
            </footer>
        </main>

        <div v-else class="flex min-h-[90vh]">
            <aside
                :class="
                    mobileNav
                        ? 'fixed inset-y-20 left-0 z-30 block w-64 shadow-xl'
                        : 'hidden w-60 shrink-0 md:block'
                "
                class="no-print border-r border-slate-200 bg-white p-5"
            >
                <p
                    class="px-3 py-4 text-xs uppercase tracking-widest text-slate-400"
                >
                    Management workspace
                </p>
                <nav aria-label="Management">
                    <button
                        v-for="item in pages"
                        :key="item"
                        :class="
                            page === item
                                ? 'bg-teal-50 text-teal-900'
                                : 'text-slate-500 hover:bg-slate-50'
                        "
                        class="mb-1 flex w-full rounded-xl px-4 py-3 text-left text-sm font-medium capitalize"
                        @click="navigate(item)"
                    >
                        {{
                            item === "resources"
                                ? "Rooms & facilities"
                                : item === "activity"
                                  ? "Audit trail"
                                  : item
                        }}
                    </button>
                </nav>
                <div class="mt-10 border-t border-slate-100 p-3 text-sm">
                    <strong>{{ user?.name }}</strong>
                    <p class="mt-1 text-xs uppercase text-slate-400">
                        {{ user?.role }}
                    </p>
                </div>
            </aside>
            <main class="min-w-0 flex-1 p-5 md:p-9">
                <div
                    class="mb-7 flex flex-wrap items-center justify-between gap-4"
                >
                    <div>
                        <p class="eyebrow">
                            {{
                                new Date().toLocaleDateString("en-PH", {
                                    weekday: "long",
                                    year: "numeric",
                                    month: "long",
                                    day: "numeric",
                                })
                            }}
                        </p>
                        <h1 class="mt-2 text-3xl font-semibold tracking-tight">
                            {{ title }}
                        </h1>
                    </div>
                    <div class="no-print flex gap-2">
                        <button
                            v-if="page === 'resources' && canEditRooms"
                            class="btn"
                            @click="open('resource')"
                        >
                            + Add space</button
                        ><button
                            v-if="page === 'customers'"
                            class="btn"
                            @click="open('customer')"
                        >
                            + Add guest</button
                        ><button
                            v-if="page === 'bookings'"
                            class="btn"
                            @click="open('booking')"
                        >
                            + New reservation</button
                        ><button
                            v-if="page === 'payments'"
                            class="btn"
                            @click="open('payment')"
                        >
                            + Record payment</button
                        ><button
                            v-if="page === 'users'"
                            class="btn"
                            @click="open('user')"
                        >
                            + Team account
                        </button>
                    </div>
                </div>

                <template v-if="page === 'dashboard'">
                    <p class="mb-6 text-sm text-slate-500">
                        Your resort at a glance. Today’s availability is
                        calculated from reservation dates.
                    </p>
                    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
                        <div
                            v-for="(value, label) in dashboard.metrics"
                            :key="label"
                            class="panel p-5"
                        >
                            <p class="text-xs text-slate-500">{{ label }}</p>
                            <p
                                class="mt-3 text-3xl font-semibold tracking-tight"
                            >
                                {{
                                    label === "Recorded Revenue"
                                        ? money(value)
                                        : value
                                }}
                            </p>
                        </div>
                    </div>
                    <div class="mt-6 grid gap-6 xl:grid-cols-2">
                        <section class="panel p-6">
                            <h2 class="mb-5 font-semibold">
                                Booking activity · last 14 days
                            </h2>
                            <ResortChart
                                :rows="dashboard.activity"
                                title="Reservations"
                            />
                        </section>
                        <section v-if="user.role !== 'staff'" class="panel p-6">
                            <h2 class="mb-5 font-semibold">
                                Recorded revenue · last 14 days
                            </h2>
                            <ResortChart
                                :rows="dashboard.revenue"
                                title="Revenue (PHP)"
                            />
                        </section>
                        <section v-else class="panel p-6">
                            <h2 class="font-semibold">Front desk actions</h2>
                            <p class="mt-3 text-sm text-slate-500">
                                Welcome guests, check dates, and keep
                                reservations up to date.
                            </p>
                            <div class="mt-6 flex flex-wrap gap-3">
                                <button
                                    class="btn"
                                    @click="navigate('bookings')"
                                >
                                    Manage reservations</button
                                ><button
                                    class="btn-secondary"
                                    @click="navigate('resources')"
                                >
                                    Find available spaces
                                </button>
                            </div>
                        </section>
                    </div>
                    <div class="mt-6 grid gap-6 xl:grid-cols-2">
                        <section
                            v-for="(list, index) in [
                                dashboard.recent,
                                dashboard.upcoming,
                            ]"
                            :key="index"
                            class="panel p-6"
                        >
                            <h2 class="font-semibold">
                                {{
                                    index
                                        ? "Upcoming stays"
                                        : "Recent reservations"
                                }}
                            </h2>
                            <div
                                v-for="booking in list"
                                :key="booking.id"
                                class="flex items-center justify-between gap-3 border-b border-slate-100 py-4 text-sm"
                            >
                                <div>
                                    <strong>{{ booking.guest_name }}</strong>
                                    <p class="mt-1 text-xs text-slate-500">
                                        {{ booking.resource?.name }} ·
                                        {{ dateOnly(booking.check_in) }}
                                    </p>
                                </div>
                                <span class="badge">{{
                                    booking.reference
                                }}</span>
                            </div>
                            <p
                                v-if="!list.length"
                                class="py-8 text-sm text-slate-400"
                            >
                                No reservations to display.
                            </p>
                        </section>
                    </div>
                </template>

                <form
                    v-else-if="page === 'settings'"
                    class="panel grid max-w-4xl gap-5 p-6 md:grid-cols-2"
                    @submit.prevent="saveSettings"
                >
                    <p
                        class="rounded-xl bg-amber-50 p-4 text-sm text-amber-900 md:col-span-2"
                    >
                        Default values are examples requiring owner review. Set
                        the actual resort policies and privacy notice before
                        accepting bookings.
                    </p>
                    <label
                        v-for="(_, key) in policies"
                        :key="key"
                        :class="
                            key.includes('policy') ||
                            [
                                'booking_terms',
                                'privacy_notice',
                                'introduction',
                            ].includes(key)
                                ? 'md:col-span-2'
                                : ''
                        "
                        >{{ pretty(key)
                        }}<textarea
                            v-if="
                                key.includes('policy') ||
                                [
                                    'booking_terms',
                                    'privacy_notice',
                                    'introduction',
                                    'address',
                                ].includes(key)
                            "
                            v-model="form[key]"
                            rows="3"
                            required
                        ></textarea
                        ><input
                            v-else
                            v-model="form[key]"
                            :type="
                                key.includes('hours')
                                    ? 'number'
                                    : key.includes('time')
                                      ? 'time'
                                      : key.includes('email')
                                        ? 'email'
                                        : 'text'
                            "
                            :min="
                                key.includes('hours') ? 0 : undefined
                            " /></label
                    ><button class="btn md:col-span-2" :disabled="busy">
                        Save resort policies
                    </button>
                </form>

                <template v-else-if="page === 'reports'">
                    <form
                        class="no-print panel mb-6 grid items-end gap-4 p-5 sm:grid-cols-2 xl:grid-cols-5"
                        @submit.prevent="run(() => load())"
                    >
                        <label
                            >From<input
                                v-model="report.from"
                                type="date"
                                required /></label
                        ><label
                            >Through<input
                                v-model="report.to"
                                type="date"
                                :min="report.from"
                                required /></label
                        ><label
                            >Report<select v-model="report.type">
                                <option
                                    v-for="type in [
                                        'daily',
                                        'weekly',
                                        'monthly',
                                        'available',
                                        'booked',
                                        'cancelled',
                                        'payments',
                                        'revenue',
                                        'occupancy',
                                    ]"
                                    :key="type"
                                    :value="type"
                                >
                                    {{ pretty(type) }}
                                </option>
                            </select></label
                        ><label>Guest search<input v-model="search" /></label
                        ><button class="btn" :disabled="busy">
                            Generate report
                        </button>
                    </form>
                    <div
                        class="mb-6 flex flex-wrap items-center justify-between gap-3"
                    >
                        <p>
                            Valid payments in period:
                            <strong>{{ money(reportData.revenue) }}</strong>
                        </p>
                        <div class="no-print flex gap-3">
                            <button class="btn-secondary" @click="reportExport">
                                Export CSV</button
                            ><button class="btn-secondary" @click="printPage">
                                Print / save PDF
                            </button>
                        </div>
                    </div>
                    <section v-if="reportData.occupancy" class="panel mb-6 p-6">
                        <h2 class="font-semibold">
                            Occupancy: {{ reportData.occupancy.percent }}%
                        </h2>
                        <p class="mt-2 text-sm text-slate-500">
                            {{ reportData.occupancy.occupied_nights }} occupied
                            room nights /
                            {{ reportData.occupancy.room_nights }} possible room
                            nights. Uses current active room inventory; the
                            ending date is checkout.
                        </p>
                    </section>
                    <section class="panel mb-6 p-6">
                        <h2 class="mb-4 font-semibold">
                            {{ pretty(report.type) }} report ·
                            {{ report.from }} – {{ report.to }}
                        </h2>
                        <ResortChart
                            :rows="
                                Object.entries(reportData.groups).map(
                                    ([date, total]) => ({ date, total }),
                                )
                            "
                            title="Records"
                        />
                    </section>
                    <div class="panel print-scroll overflow-x-auto">
                        <table class="w-full divide-y divide-slate-100">
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Reference / space</th>
                                    <th>Guest</th>
                                    <th>Status</th>
                                    <th>Date</th>
                                    <th>Amount / rate</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <tr
                                    v-for="row in reportData.rows"
                                    :key="row.id"
                                >
                                    <td>{{ row.id }}</td>
                                    <td>{{ row.reference || row.name }}</td>
                                    <td>
                                        {{
                                            row.guest_name ||
                                            row.booking?.guest_name ||
                                            "—"
                                        }}
                                    </td>
                                    <td>{{ row.status }}</td>
                                    <td>
                                        {{
                                            dateOnly(
                                                row.check_in || row.paid_at,
                                            )
                                        }}
                                    </td>
                                    <td>
                                        {{
                                            money(
                                                row.amount ||
                                                    row.total_amount ||
                                                    row.rate,
                                            )
                                        }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                        <p
                            v-if="!reportData.rows.length"
                            class="p-10 text-center text-slate-400"
                        >
                            No records in this period.
                        </p>
                    </div>
                </template>

                <template v-else>
                    <form
                        class="no-print mb-5 flex max-w-lg gap-3"
                        @submit.prevent="run(() => load())"
                    >
                        <label class="flex-1"
                            ><span class="sr-only">Search records</span
                            ><input
                                v-model="search"
                                placeholder="Search by name or reference" /></label
                        ><button class="btn-secondary" :disabled="busy">
                            Search
                        </button>
                    </form>
                    <label
                        v-if="page === 'bookings'"
                        class="no-print mb-5 max-w-xs"
                        >Reservation status<select
                            v-model="statusFilter"
                            @change="run(() => load())"
                        >
                            <option value="">All statuses</option>
                            <option
                                v-for="status in [
                                    'pending',
                                    'confirmed',
                                    'checked-in',
                                    'checked-out',
                                    'cancelled',
                                    'completed',
                                ]"
                                :key="status"
                                :value="status"
                            >
                                {{ pretty(status) }}
                            </option>
                        </select></label
                    >
                    <p
                        v-if="page === 'payments'"
                        class="mb-5 text-sm text-slate-500"
                    >
                        Manual GCash or bank entries are recorded only after
                        staff verifies the received transfer. Never enter card
                        numbers or CVV.
                    </p>
                    <p
                        v-if="page === 'notifications'"
                        class="mb-5 text-sm text-slate-500"
                    >
                        Queued, transport acceptance, and verified delivery are
                        different states. Local mail output does not deliver
                        email.
                    </p>
                    <div
                        v-if="page === 'resources'"
                        class="mb-5 grid gap-3 rounded-xl bg-white p-4 sm:grid-cols-2"
                    >
                        <label
                            >Guest capacity<input
                                v-model="filters.guests"
                                type="number"
                                min="1" /></label
                        ><button
                            class="btn-secondary self-end"
                            @click="
                                run(async () => {
                                    const data = await api(
                                        `resources?${query({ guests: filters.guests, all: 1 })}`,
                                    );
                                    rows = data.data;
                                    pagination = data;
                                })
                            "
                        >
                            Filter capacity
                        </button>
                    </div>
                    <div class="panel print-scroll overflow-x-auto">
                        <table class="w-full divide-y divide-slate-100">
                            <thead>
                                <tr>
                                    <template v-if="page === 'resources'"
                                        ><th>ID / space</th>
                                        <th>Type</th>
                                        <th>Capacity</th>
                                        <th>Rate</th>
                                        <th>Status</th></template
                                    >
                                    <template v-else-if="page === 'bookings'"
                                        ><th>Reference / ID</th>
                                        <th>Guest</th>
                                        <th>Space</th>
                                        <th>Stay</th>
                                        <th>Total / balance</th>
                                        <th>Payment</th>
                                        <th>Status</th></template
                                    >
                                    <template v-else-if="page === 'customers'"
                                        ><th>Guest</th>
                                        <th>Contact</th>
                                        <th>Address</th>
                                        <th>Bookings</th></template
                                    >
                                    <template v-else-if="page === 'payments'"
                                        ><th>ID / booking</th>
                                        <th>Amount</th>
                                        <th>Method</th>
                                        <th>Reference</th>
                                        <th>Status</th>
                                        <th>Payment date</th></template
                                    >
                                    <template v-else-if="page === 'users'"
                                        ><th>Account</th>
                                        <th>Email</th>
                                        <th>Role</th>
                                        <th>Status</th></template
                                    >
                                    <template v-else-if="page === 'activity'"
                                        ><th>Time</th>
                                        <th>Actor</th>
                                        <th>Action</th>
                                        <th>Record</th></template
                                    >
                                    <template
                                        v-else-if="page === 'notifications'"
                                        ><th>Booking</th>
                                        <th>Event</th>
                                        <th>Channel</th>
                                        <th>Status</th>
                                        <th>Attempts / error</th></template
                                    >
                                    <th class="no-print">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <tr
                                    v-for="row in rows"
                                    :key="row.id"
                                    class="hover:bg-slate-50/70"
                                >
                                    <template v-if="page === 'resources'"
                                        ><td>
                                            <strong>{{ row.name }}</strong>
                                            <p
                                                class="mt-1 text-xs text-slate-400"
                                            >
                                                #{{ row.id }}
                                            </p>
                                        </td>
                                        <td>{{ row.type }}</td>
                                        <td>
                                            {{
                                                row.capacity === null
                                                    ? "No limit"
                                                    : row.capacity + " guests"
                                            }}
                                            <p
                                                v-if="row.type === 'Cottage'"
                                                class="text-xs text-slate-400"
                                            >
                                                {{ row.quantity }} total
                                            </p>
                                        </td>
                                        <td>{{ money(row.rate) }}</td>
                                        <td>
                                            <span class="badge">{{
                                                row.status
                                            }}</span>
                                        </td></template
                                    >
                                    <template v-else-if="page === 'bookings'"
                                        ><td>
                                            <strong>{{
                                                row.reference || `#${row.id}`
                                            }}</strong>
                                            <p class="text-xs text-slate-400">
                                                ID {{ row.id }}
                                            </p>
                                        </td>
                                        <td>
                                            {{ row.guest_name }}
                                            <p class="text-xs text-slate-400">
                                                {{ row.guests }} guests
                                            </p>
                                        </td>
                                        <td>{{ row.resource?.name }}</td>
                                        <td class="whitespace-nowrap">
                                            {{ dateOnly(row.check_in) }}<br />{{
                                                dateOnly(row.check_out)
                                            }}
                                        </td>
                                        <td>
                                            {{ money(row.total_amount) }}
                                            <p class="text-xs text-slate-400">
                                                Due
                                                {{
                                                    money(
                                                        Math.max(
                                                            0,
                                                            Number(
                                                                row.total_amount,
                                                            ) -
                                                                Number(
                                                                    row.paid_amount ||
                                                                        0,
                                                                ),
                                                        ),
                                                    )
                                                }}
                                            </p>
                                        </td>
                                        <td>
                                            {{
                                                paymentMethodLabel(
                                                    row.payment_method ||
                                                        row.latest_payment
                                                            ?.method,
                                                )
                                            }}
                                            <p class="text-xs text-slate-400">
                                                {{ bookingPaymentStatus(row) }}
                                            </p>
                                        </td>
                                        <td>
                                            <span class="badge">{{
                                                row.status
                                            }}</span>
                                        </td></template
                                    >
                                    <template v-else-if="page === 'customers'"
                                        ><td class="font-semibold">
                                            {{ row.name }}
                                        </td>
                                        <td>
                                            {{ row.email }}
                                            <p class="text-slate-400">
                                                {{ row.phone }}
                                            </p>
                                        </td>
                                        <td>{{ row.address || "—" }}</td>
                                        <td>
                                            {{ row.bookings_count }}
                                        </td></template
                                    >
                                    <template v-else-if="page === 'payments'"
                                        ><td>
                                            #{{ row.id }}
                                            <p class="text-xs text-slate-400">
                                                {{
                                                    row.booking?.reference ||
                                                    `Booking #${row.booking_id}`
                                                }}
                                            </p>
                                        </td>
                                        <td>{{ money(row.amount) }}</td>
                                        <td>{{ pretty(row.method) }}</td>
                                        <td>{{ row.reference || "—" }}</td>
                                        <td>
                                            <span class="badge">{{
                                                row.status
                                            }}</span>
                                        </td>
                                        <td>
                                            {{ dateOnly(row.paid_at) }}
                                        </td></template
                                    >
                                    <template v-else-if="page === 'users'"
                                        ><td>
                                            <strong>{{ row.name }}</strong>
                                            <p class="text-xs text-slate-400">
                                                {{ row.username }}
                                            </p>
                                        </td>
                                        <td>{{ row.email }}</td>
                                        <td>{{ row.role }}</td>
                                        <td>
                                            <span class="badge">{{
                                                row.is_active
                                                    ? "Active"
                                                    : "Inactive"
                                            }}</span>
                                        </td></template
                                    >
                                    <template v-else-if="page === 'activity'"
                                        ><td>
                                            {{
                                                new Date(
                                                    row.created_at,
                                                ).toLocaleString("en-PH")
                                            }}
                                        </td>
                                        <td>
                                            {{
                                                row.user?.name ||
                                                "Customer / system"
                                            }}
                                        </td>
                                        <td>{{ row.type }}</td>
                                        <td>{{ row.description }}</td></template
                                    >
                                    <template
                                        v-else-if="page === 'notifications'"
                                        ><td>
                                            {{
                                                row.booking?.reference ||
                                                row.booking_id
                                            }}
                                        </td>
                                        <td>{{ row.event }}</td>
                                        <td>{{ row.channel }}</td>
                                        <td>
                                            <span class="badge">{{
                                                row.status
                                            }}</span>
                                        </td>
                                        <td>
                                            {{ row.attempts }}
                                            <p class="text-xs text-red-700">
                                                {{ row.error }}
                                            </p>
                                        </td></template
                                    >
                                    <td class="no-print">
                                        <div
                                            class="flex flex-wrap gap-2 text-xs font-semibold text-teal-800"
                                        >
                                            <template
                                                v-if="page === 'resources'"
                                                ><button @click="details = row">
                                                    Details</button
                                                ><button
                                                    v-if="
                                                        row.status ===
                                                        'available'
                                                    "
                                                    @click="
                                                        open('booking', row)
                                                    "
                                                >
                                                    Reserve</button
                                                ><button
                                                    v-if="canEditRooms"
                                                    @click="
                                                        open('resource', row)
                                                    "
                                                >
                                                    Edit</button
                                                ><button
                                                    v-if="canDeleteRooms"
                                                    class="text-red-700"
                                                    @click="removeResource(row)"
                                                >
                                                    Remove
                                                </button></template
                                            >
                                            <template v-if="page === 'bookings'"
                                                ><button
                                                    v-if="
                                                        row.status === 'pending'
                                                    "
                                                    @click="
                                                        bookingStatus(
                                                            row,
                                                            'confirmed',
                                                        )
                                                    "
                                                >
                                                    Confirm</button
                                                ><button
                                                    v-if="
                                                        row.status ===
                                                        'confirmed'
                                                    "
                                                    @click="
                                                        bookingStatus(
                                                            row,
                                                            'checked-in',
                                                        )
                                                    "
                                                >
                                                    Check in</button
                                                ><button
                                                    v-if="
                                                        row.status ===
                                                        'checked-in'
                                                    "
                                                    @click="
                                                        bookingStatus(
                                                            row,
                                                            'checked-out',
                                                        )
                                                    "
                                                >
                                                    Check out</button
                                                ><button
                                                    v-if="
                                                        row.status ===
                                                        'checked-out'
                                                    "
                                                    @click="
                                                        bookingStatus(
                                                            row,
                                                            'completed',
                                                        )
                                                    "
                                                >
                                                    Complete</button
                                                ><template
                                                    v-if="
                                                        [
                                                            'pending',
                                                            'confirmed',
                                                        ].includes(row.status)
                                                    "
                                                    ><button
                                                        v-if="
                                                            [
                                                                'pending',
                                                                'confirmed',
                                                            ].includes(
                                                                row.status,
                                                            ) &&
                                                            Number(
                                                                row.paid_amount ||
                                                                    0,
                                                            ) <
                                                                Number(
                                                                    row.total_amount,
                                                                ) &&
                                                            Number(
                                                                row.pending_payment_amount ||
                                                                    0,
                                                            ) === 0
                                                        "
                                                        @click="
                                                            open('payment', row)
                                                        "
                                                    >
                                                        Record
                                                        {{
                                                            paymentMethodLabel(
                                                                row.payment_method ||
                                                                    "cash",
                                                            )
                                                        }}</button
                                                    ><button
                                                        v-if="
                                                            row.status ===
                                                            'confirmed'
                                                        "
                                                        @click="
                                                            open(
                                                                'reschedule',
                                                                row,
                                                            )
                                                        "
                                                    >
                                                        Reschedule</button
                                                    ><button
                                                        class="text-red-700"
                                                        @click="
                                                            bookingStatus(
                                                                row,
                                                                'cancelled',
                                                            )
                                                        "
                                                    >
                                                        Cancel
                                                    </button></template
                                                ><button
                                                    v-if="
                                                        row.status ===
                                                            'checked-in' &&
                                                        Number(
                                                            row.paid_amount ||
                                                                0,
                                                        ) <
                                                            Number(
                                                                row.total_amount,
                                                            ) &&
                                                        Number(
                                                            row.pending_payment_amount ||
                                                                0,
                                                        ) === 0
                                                    "
                                                    @click="
                                                        open('payment', row)
                                                    "
                                                >
                                                    Record
                                                    {{
                                                        paymentMethodLabel(
                                                            row.payment_method ||
                                                                "cash",
                                                        )
                                                    }}
                                                </button></template
                                            >
                                            <template
                                                v-if="page === 'customers'"
                                                ><button
                                                    @click="
                                                        open('customer', row)
                                                    "
                                                >
                                                    Edit</button
                                                ><button
                                                    @click="
                                                        run(async () => {
                                                            const data =
                                                                await api(
                                                                    `bookings?customer_id=${row.id}`,
                                                                );
                                                            page = 'bookings';
                                                            rows = data.data;
                                                            pagination = data;
                                                        })
                                                    "
                                                >
                                                    Booking history
                                                </button></template
                                            >
                                            <template v-if="page === 'payments'"
                                                ><button @click="receipt = row">
                                                    Receipt</button
                                                ><a
                                                    v-if="row.receipt_path"
                                                    :href="row.receipt_url"
                                                    >Download transfer proof</a
                                                ><template
                                                    v-if="
                                                        row.status ===
                                                            'pending' &&
                                                        !row.provider_session_id
                                                    "
                                                    ><button
                                                        @click="
                                                            open('review', {
                                                                ...row,
                                                                nextStatus:
                                                                    'paid',
                                                            })
                                                        "
                                                    >
                                                        Verify received funds</button
                                                    ><button
                                                        @click="
                                                            open('review', {
                                                                ...row,
                                                                nextStatus:
                                                                    'failed',
                                                            })
                                                        "
                                                    >
                                                        Reject
                                                    </button></template
                                                >
                                                <p
                                                    v-if="
                                                        row.status ===
                                                            'pending' &&
                                                        row.provider_session_id
                                                    "
                                                    class="text-xs text-slate-500"
                                                >
                                                    Awaiting provider
                                                    confirmation
                                                </p>
                                                <button
                                                    v-if="
                                                        row.status === 'paid' &&
                                                        !row.provider_session_id &&
                                                        user.role === 'owner'
                                                    "
                                                    @click="
                                                        open('review', {
                                                            ...row,
                                                            nextStatus:
                                                                'refunded',
                                                        })
                                                    "
                                                >
                                                    Record refund
                                                </button></template
                                            >
                                            <button
                                                v-if="page === 'users'"
                                                @click="open('user', row)"
                                            >
                                                Edit / reset password</button
                                            ><button
                                                v-if="
                                                    page === 'notifications' &&
                                                    [
                                                        'failed',
                                                        'not_configured',
                                                    ].includes(row.status)
                                                "
                                                @click="retry(row)"
                                            >
                                                Retry</button
                                            ><button
                                                v-if="
                                                    page === 'notifications' &&
                                                    row.channel === 'sms' &&
                                                    row.provider_reference
                                                "
                                                @click="
                                                    refreshNotification(row)
                                                "
                                            >
                                                Check provider status
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                        <p
                            v-if="!rows.length"
                            class="p-14 text-center text-sm text-slate-400"
                        >
                            No records found. Add a record or change your
                            search.
                        </p>
                    </div>
                    <nav
                        v-if="pagination.last_page > 1"
                        class="no-print mt-5 flex items-center justify-between text-sm"
                        aria-label="Pagination"
                    >
                        <button
                            class="btn-secondary"
                            :disabled="busy || pagination.current_page === 1"
                            @click="
                                run(() => load(pagination.current_page - 1))
                            "
                        >
                            ← Previous</button
                        ><span
                            >Page {{ pagination.current_page }} of
                            {{ pagination.last_page }}</span
                        ><button
                            class="btn-secondary"
                            :disabled="
                                busy ||
                                pagination.current_page === pagination.last_page
                            "
                            @click="
                                run(() => load(pagination.current_page + 1))
                            "
                        >
                            Next →
                        </button>
                    </nav>
                </template>
            </main>
        </div>

        <div
            v-if="mode === 'website' && pagination.last_page > 1"
            class="mx-auto flex max-w-7xl justify-between px-9 pb-8"
        >
            <button
                class="btn-secondary"
                :disabled="pagination.current_page === 1"
                @click="run(() => load(pagination.current_page - 1))"
            >
                Previous</button
            ><button
                class="btn-secondary"
                :disabled="pagination.current_page === pagination.last_page"
                @click="run(() => load(pagination.current_page + 1))"
            >
                Next
            </button>
        </div>

        <div
            v-if="modal"
            class="no-print fixed inset-0 z-40 grid items-start justify-items-center overflow-y-auto bg-slate-950/50 px-4 py-10"
            @click.self="modal = null"
        >
            <section
                class="panel w-full max-w-2xl p-6 md:p-8"
                role="dialog"
                aria-modal="true"
                aria-labelledby="form-title"
                @keydown.esc="modal = null"
            >
                <div class="flex justify-between gap-5">
                    <h2 id="form-title" class="text-2xl font-semibold">
                        {{ pretty(modal) }}
                        {{
                            selected?.reference ||
                            (modal === "booking" ? selected?.name : "")
                        }}
                    </h2>
                    <button
                        class="text-2xl"
                        aria-label="Close dialog"
                        @click="modal = null"
                    >
                        ×
                    </button>
                </div>
                <p
                    v-if="modal === 'booking' && mode === 'website'"
                    class="mt-3 text-sm text-slate-500"
                >
                    Check-in {{ policies.check_in_time }}, check-out
                    {{ policies.check_out_time }}.
                </p>
                <p
                    v-if="modal === 'review'"
                    class="mt-3 text-sm text-amber-800"
                >
                    Record {{ form.status }} only after verifying the actual
                    transaction or refund outside this system.
                </p>
                <form
                    class="mt-6 grid gap-5 sm:grid-cols-2"
                    @submit.prevent="save"
                >
                    <label
                        v-for="field in formFields"
                        v-show="field !== 'quantity' || form.type === 'Cottage'"
                        :key="field"
                        :class="
                            [
                                'description',
                                'amenities',
                                'notes',
                                'review_notes',
                            ].includes(field)
                                ? 'sm:col-span-2'
                                : ''
                        "
                        >{{
                            modal === "resource" && field === "name"
                                ? "Space name"
                                : pretty(field)
                        }}
                        <input
                            v-if="field === 'image'"
                            type="file"
                            accept="image/jpeg,image/png,image/webp"
                            @change="form.image = $event.target.files[0]"
                        />
                        <input
                            v-else-if="
                                ['is_active', 'capacity_unlimited'].includes(
                                    field,
                                )
                            "
                            v-model="form[field]"
                            type="checkbox"
                        />
                        <select
                            v-else-if="options(field)"
                            v-model="form[field]"
                            required
                        >
                            <option
                                v-if="field === 'payment_method'"
                                value=""
                                disabled
                            >
                                Select a payment method
                            </option>
                            <option
                                v-for="option in options(field)"
                                :key="option"
                                :value="option"
                            >
                                {{ pretty(option) }}
                            </option>
                        </select>
                        <p
                            v-if="field === 'payment_method'"
                            class="mt-1 text-xs leading-5 text-slate-500"
                        >
                            The required payment must be recorded and verified
                            before staff confirms the booking.
                        </p>
                        <textarea
                            v-else-if="
                                [
                                    'description',
                                    'notes',
                                    'address',
                                    'guest_address',
                                    'review_notes',
                                ].includes(field)
                            "
                            v-model="form[field]"
                            rows="3"
                            :required="
                                ['description', 'review_notes'].includes(field)
                            "
                        ></textarea>
                        <input
                            v-else
                            v-model="form[field]"
                            :type="fieldType(field)"
                            :step="
                                ['rate', 'amount'].includes(field)
                                    ? '0.01'
                                    : undefined
                            "
                            :min="
                                [
                                    'guests',
                                    'capacity',
                                    'quantity',
                                    'units',
                                    'resource_id',
                                    'booking_id',
                                ].includes(field)
                                    ? 1
                                    : ['rate', 'amount'].includes(field)
                                      ? 0
                                      : undefined
                            "
                            :max="
                                field === 'units' &&
                                selected?.type === 'Cottage'
                                    ? selected.quantity
                                    : field === 'quantity'
                                      ? 10000
                                      : undefined
                            "
                            :minlength="
                                field !== 'current_password' &&
                                field.includes('password')
                                    ? 12
                                    : undefined
                            "
                            :autocomplete="
                                field === 'current_password'
                                    ? 'current-password'
                                    : field.includes('password')
                                      ? 'new-password'
                                      : undefined
                            "
                            :required="
                                field === 'reference' && modal === 'payment'
                                    ? form.method !== 'cash'
                                    : field === 'capacity'
                                      ? !form.capacity_unlimited
                                      : field === 'quantity'
                                        ? form.type === 'Cottage'
                                        : ![
                                              'amenities',
                                              'reference',
                                              'password',
                                              'password_confirmation',
                                          ].includes(field) ||
                                          (modal === 'user' && !selected)
                            "
                            :disabled="
                                (field === 'capacity' &&
                                    form.capacity_unlimited) ||
                                (field === 'quantity' &&
                                    form.type !== 'Cottage')
                            "
                            :placeholder="
                                ['password', 'password_confirmation'].includes(
                                    field,
                                ) && selected
                                    ? 'Leave blank to keep current password'
                                    : field === 'capacity'
                                      ? 'Leave blank when no limit is selected'
                                      : ''
                            "
                        />
                    </label>
                    <div
                        v-if="modal === 'booking'"
                        class="grid gap-4 sm:col-span-2"
                    >
                        <label class="flex items-start gap-3"
                            ><input
                                v-model="form.privacy_consent"
                                type="checkbox"
                                required
                            /><span
                                >Guest consent to the booking terms and privacy
                                notice has been recorded.</span
                            ></label
                        >
                        <p
                            v-if="selected && total !== null"
                            class="rounded-xl bg-teal-50 p-4 font-semibold"
                        >
                            Estimated total: {{ money(total) }} · Final price is
                            calculated by the server.
                        </p>
                    </div>
                    <div
                        v-if="modal === 'resource'"
                        class="grid gap-4 sm:col-span-2"
                    >
                        <label
                            >Additional gallery photos (up to 8 per
                            upload)<input
                                type="file"
                                multiple
                                accept="image/jpeg,image/png,image/webp"
                                @change="
                                    form.gallery = Array.from(
                                        $event.target.files,
                                    )
                                "
                        /></label>
                        <div class="flex flex-wrap gap-3">
                            <div
                                v-for="image in selected?.images"
                                :key="image.id"
                            >
                                <img
                                    :src="`/storage/${image.path}`"
                                    alt="Current gallery photo"
                                    class="h-20 w-28 rounded-lg object-cover"
                                /><button
                                    type="button"
                                    class="text-xs text-red-700"
                                    @click="removeImage(image)"
                                >
                                    Remove photo
                                </button>
                            </div>
                        </div>
                    </div>
                    <div
                        class="flex justify-end gap-3 border-t border-slate-100 pt-4 sm:col-span-2"
                    >
                        <button
                            type="button"
                            class="btn-secondary"
                            @click="modal = null"
                        >
                            Cancel</button
                        ><button class="btn" :disabled="busy">
                            {{
                                busy
                                    ? "Saving…"
                                    : modal === "booking"
                                      ? "Submit reservation request"
                                      : "Save changes"
                            }}
                        </button>
                    </div>
                </form>
            </section>
        </div>

        <div
            v-if="details"
            class="fixed inset-0 z-40 overflow-y-auto bg-slate-950/50 px-4 py-10"
            @click.self="details = null"
        >
            <section
                class="panel mx-auto max-w-3xl overflow-hidden"
                role="dialog"
                aria-modal="true"
                aria-label="Record details"
            >
                <div class="no-print flex justify-end p-3">
                    <button
                        aria-label="Close details"
                        class="px-3 text-2xl"
                        @click="details = null"
                    >
                        ×
                    </button>
                </div>
                <template v-if="details.guest_name"
                    ><div class="p-7">
                        <p class="eyebrow">
                            Reservation {{ details.reference }}
                        </p>
                        <h2 class="mt-2 text-2xl font-semibold">
                            {{ details.guest_name }}
                        </h2>
                        <p class="mt-4">
                            {{ details.resource?.name }} ·
                            {{ details.guests }} guests
                        </p>
                        <p>
                            {{ dateOnly(details.check_in) }} →
                            {{ dateOnly(details.check_out) }} ·
                            {{ details.status }}
                        </p>
                        <p class="mt-3">
                            {{ details.guest_email }} ·
                            {{ details.guest_phone }}
                        </p>
                        <p>{{ details.guest_address }}</p>
                        <p class="mt-3">
                            Special requests: {{ details.notes || "None" }}
                        </p>
                        <p class="mt-3 text-xl font-semibold">
                            {{ money(details.total_amount) }}
                        </p>
                        <h3 class="mt-6 font-semibold">Payment history</h3>
                        <p
                            v-for="payment in details.payments"
                            :key="payment.id"
                            class="mt-2 text-sm"
                        >
                            #{{ payment.id }} · {{ money(payment.amount) }} ·
                            {{ payment.method }} · {{ payment.status }}
                        </p>
                        <p
                            v-if="!details.payments?.length"
                            class="mt-2 text-sm text-slate-400"
                        >
                            No payments recorded.
                        </p>
                        <button
                            class="btn-secondary no-print mt-5"
                            @click="printPage"
                        >
                            Print reservation
                        </button>
                    </div></template
                >
                <template v-else
                    ><img
                        v-if="details.image"
                        :src="`/storage/${details.image}`"
                        :alt="details.name"
                        class="max-h-96 w-full object-cover"
                    />
                    <div
                        v-if="details.images?.length"
                        class="grid grid-cols-2 gap-2 p-3 sm:grid-cols-3"
                    >
                        <a
                            v-for="image in details.images"
                            :key="image.id"
                            :href="`/storage/${image.path}`"
                            target="_blank"
                            rel="noopener"
                            ><img
                                :src="`/storage/${image.path}`"
                                :alt="`${details.name} gallery photo`"
                                class="h-32 w-full rounded-lg object-cover"
                                loading="lazy"
                        /></a>
                    </div>
                    <div class="p-7">
                        <p class="eyebrow">{{ details.type }}</p>
                        <h2 class="mt-3 text-3xl font-semibold">
                            {{ details.name }}
                        </h2>
                        <p class="mt-4 leading-7 text-slate-500">
                            {{ details.description }}
                        </p>
                        <p class="mt-4 font-semibold">
                            {{
                                details.capacity === null
                                    ? "No guest limit"
                                    : "Up to " + details.capacity + " guests"
                            }}<span v-if="details.type === 'Cottage'">
                                · {{ details.quantity }} cottages total</span
                            >
                            · {{ money(details.rate) }} per day / night
                        </p>
                        <div class="mt-4 flex flex-wrap gap-2">
                            <span
                                v-for="amenity in details.amenities"
                                :key="amenity"
                                class="badge"
                                >{{ amenity }}</span
                            >
                        </div>
                        <p
                            class="mt-6 rounded-xl bg-blue-50 p-4 text-sm text-blue-800"
                        >
                            To reserve this space, please contact the resort.
                            Staff will create the booking.
                        </p>
                        <p
                            v-if="details.status !== 'available'"
                            class="mt-6 rounded-xl bg-red-50 p-4 text-sm text-red-700"
                        >
                            This space is booked and cannot be reserved right
                            now.
                        </p>
                    </div></template
                >
            </section>
        </div>

        <div
            v-if="receipt"
            class="fixed inset-0 z-40 overflow-y-auto bg-slate-950/50 px-4 py-10"
            @click.self="receipt = null"
        >
            <section
                class="panel mx-auto max-w-xl p-8"
                role="dialog"
                aria-modal="true"
                aria-label="Payment receipt"
            >
                <button
                    class="no-print float-right text-2xl"
                    aria-label="Close receipt"
                    @click="receipt = null"
                >
                    ×
                </button>
                <p class="eyebrow">{{ policies.resort_name }}</p>
                <h2 class="mt-4 text-2xl font-semibold">
                    Payment record receipt
                </h2>
                <dl class="mt-6 grid grid-cols-2 gap-4 text-sm">
                    <dt>Record</dt>
                    <dd>#{{ receipt.id }}</dd>
                    <dt>Booking</dt>
                    <dd>
                        {{ receipt.booking?.reference || receipt.booking_id }}
                    </dd>
                    <dt>Guest</dt>
                    <dd>{{ receipt.booking?.guest_name }}</dd>
                    <dt>Amount</dt>
                    <dd>{{ money(receipt.amount) }}</dd>
                    <dt>Method</dt>
                    <dd>{{ receipt.method }}</dd>
                    <dt>Date</dt>
                    <dd>{{ dateOnly(receipt.paid_at) }}</dd>
                    <dt>Status</dt>
                    <dd>{{ receipt.status }}</dd>
                    <dt>Transaction reference</dt>
                    <dd>{{ receipt.reference || "—" }}</dd>
                </dl>
                <p class="mt-6 text-xs text-slate-500">
                    This acknowledges a system record. Pending payments are
                    unverified. This is not a tax invoice or payment-provider
                    confirmation.
                </p>
                <button class="btn no-print mt-6" @click="printPage">
                    Print / save receipt
                </button>
            </section>
        </div>
    </div>
</template>
