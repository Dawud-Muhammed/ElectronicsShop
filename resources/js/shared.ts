import { usePage } from "@inertiajs/react";
type Branch = { id: number; name: string; [key: string]: any };
type Shop = {
    [key: string]: unknown;
    user: {
        id: number;
        name: string;
        email: string;
        kind: "owner" | "staff" | "customer";
        phone: string;
    } | null;
    branch: Branch | null;
    branches: Branch[];
    shops: Branch[];
    storeBranch: number;
    permissions: string[];
    locale: string;
    brand: Record<string, any>;
    unread: number;
    flash: { success?: string; error?: string };
};
export function useShop() {
    const props = usePage<Shop>().props;
    return {
        ...props,
        can: (key: string) => props.permissions.includes(key),
    };
}
export function hasBranchPhone(phone?: string) {
    // These two numbers come from the sample branches in IdentitySeeder.
    return (
        !!phone &&
        phone !== "Set phone" &&
        !(
            document.body.hasAttribute("data-demo") &&
            ["+251900000000", "+251900000001"].includes(phone)
        )
    );
}
let currentCurrency = "ETB";
export function setCurrency(code: string) {
    currentCurrency = code || "ETB";
}
export function etb(value: number | string, currency?: string | null) {
    const n = Number(value) / 100;
    return (
        n.toLocaleString("en-US", {
            minimumFractionDigits: n % 1 ? 2 : 0,
            maximumFractionDigits: 2,
        }) +
        " " +
        (currency || currentCurrency)
    );
}
export type Line = { id: number; qty: number };
export function bag(): Line[] {
    try {
        const data = JSON.parse(localStorage.getItem("electronics.bag") || "[]");
        if (Array.isArray(data))
            return data.filter(
                (item) =>
                    Number.isSafeInteger(item?.id) && Number.isSafeInteger(item?.qty) && item.qty > 0,
            );
    } catch {}
    return [];
}
export function saveBag(items: Line[]) {
    try {
        localStorage.setItem("electronics.bag", JSON.stringify(items));
        window.dispatchEvent(new Event("storage"));
        return true;
    } catch {
        alert("Your browser is blocking the shopping bag. Allow site storage to continue.");
        return false;
    }
}
