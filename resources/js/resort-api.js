export const money = (value) =>
    new Intl.NumberFormat("en-PH", {
        style: "currency",
        currency: "PHP",
    }).format(Number(value || 0));
export const dateOnly = (value) => (value ? String(value).slice(0, 10) : "—");
export function quote(rate, checkIn, checkOut, units = 1) {
    const start = Date.parse(checkIn),
        end = Date.parse(checkOut);
    if (!Number.isFinite(start) || !Number.isFinite(end) || end < start)
        return null;
    return (
        Math.round(
            Number(rate) *
                Math.max(1, (end - start) / 86400000) *
                Math.max(1, Number(units) || 1) *
                100,
        ) / 100
    );
}
export function allowedPages(role) {
    const base = [
        "dashboard",
        "resources",
        "bookings",
        "customers",
        "payments",
    ];
    if (["owner", "manager"].includes(role)) base.push("reports", "users");
    if (role === "owner") base.push("settings", "activity", "notifications");
    return ["owner", "manager", "staff"].includes(role) ? base : [];
}
export async function request(path, { method = "GET", body, csrf } = {}) {
    const isForm = body instanceof FormData;
    const response = await fetch(`/api/v1/${path}`, {
        method,
        credentials: "same-origin",
        cache: "no-store",
        headers: {
            Accept: "application/json",
            "X-CSRF-TOKEN":
                csrf ||
                document.querySelector('meta[name="csrf-token"]')?.content ||
                "",
            ...(body && !isForm ? { "Content-Type": "application/json" } : {}),
        },
        body: body ? (isForm ? body : JSON.stringify(body)) : undefined,
    });
    const data = await response.json().catch(() => ({}));
    if (!response.ok) {
        const error = new Error(
            Object.values(data.errors || {})
                .flat()
                .join(" ") ||
                data.message ||
                `Request failed (${response.status}).`,
        );
        error.status = response.status;
        throw error;
    }
    return data;
}
