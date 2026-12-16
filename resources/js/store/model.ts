import { useEffect, useState } from "react";
import { bag, saveBag, useShop } from "../shared";

export type Variant = {
    id: number;
    price: number;
    size: string;
    sku: string;
    stock: Record<number, number>;
};
export type Product = {
    id: number;
    slug: string;
    name: string;
    brand: string;
    description: string;
    category: string;
    color: string;
    collection: string | null;
    image: string;
    gallery: { url: string; alt: string }[];
    variants: Variant[];
    price: number;
    warranty_months: number;
    serialized: boolean;
    attributes: Record<string, string>;
    included?: string;
    care?: string;
    material?: string;
    fit?: string;
};
export type Location = {
    id: number;
    name: string;
    address: string;
    phone: string;
    pickup: boolean;
    delivery: boolean;
    delivery_fee: number;
    opens_at: string;
    closes_at: string;
    closed_days: string;
};
export type Props = {
    products: Product[];
    locations: Location[];
    slug: string | null;
    category: string;
    query: string;
    view: string;
    meta: {
        title: string;
        description: string;
        url: string;
        image: string;
        schema: object;
        private: boolean;
    };
};
export const pretty = (s: string) =>
    s === "tvs" ? "TVs" : s.replace(/(^|[\s_-])\w/g, (c) => c.replace(/[_-]/, " ").toUpperCase());
export const pageOf = (prod: Product, option?: Variant) =>
    "/product/" + encodeURIComponent(prod.slug) + (option ? "?variant=" + option.id : "");
export const categoryOf = (name: string) => "/collection?category=" + encodeURIComponent(name);
export const match = (p: Product, model: string) =>
    !!model &&
    String(p.attributes["Compatible with"] || "")
        .split(",")
        .some((s) => s.trim().toLowerCase() === model.trim().toLowerCase());
export const options = (p: Product, b: number) =>
    p.variants.find((v) => v.stock[b] > 0) || p.variants[0];
export function checkout(items: { id: number; qty: number }[], branch: number, direct = false) {
    return (
        "/checkout?items=" +
        items.map((i) => i.id + ":" + i.qty).join(",") +
        "&branch=" +
        branch +
        (direct ? "&direct=1" : "")
    );
}
export function useStore(products: Product[]) {
    const { storeBranch, shops } = useShop();
    const location = shops.find((b) => b.id === storeBranch) ||
        shops[0] || { id: 0, name: "this branch" };
    const branch = location.id;
    const [saved, setSaved] = useState(() => read("saved"));
    const [comparison, setComparison] = useState(() =>
        read("compare")
            .filter((id) => products.some((p) => p.id === id))
            .slice(0, 4),
    );
    const [items, setItems] = useState(bag);
    const [message, notify] = useState("");
    useEffect(() => {
        const sync = () => {
            setItems(bag());
            setSaved(read("saved"));
            setComparison(
                read("compare")
                    .filter((id) => products.some((p) => p.id === id))
                    .slice(0, 4),
            );
        };
        window.addEventListener("storage", sync);
        return () => window.removeEventListener("storage", sync);
    }, [products]);
    useEffect(() => {
        if (!message) return;
        const id = window.setTimeout(() => notify(""), 3200);
        return () => window.clearTimeout(id);
    }, [message]);
    function toggle(p: Product, compare = false) {
        const prev = compare ? comparison : saved;
        const keep = !prev.includes(p.id);
        if (keep && compare && prev.length >= 4) {
            notify("Remove a model before comparing more than four.");
            return;
        }
        const next = keep ? [...prev, p.id] : prev.filter((id) => id !== p.id);
        try {
            localStorage.setItem(
                "electronics." + (compare ? "compare" : "saved"),
                JSON.stringify(next),
            );
        } catch {
            notify("Enable browser storage to save your selection.");
            return;
        }
        if (compare) setComparison(next);
        else setSaved(next);
        if (keep) notify(compare ? "Added to comparison" : p.name + " saved");
    }
    function adjust(v: Variant, howMuch: number) {
        const prev = bag(),
            qty = (prev.find((i) => i.id === v.id)?.qty || 0) + howMuch;
        if (howMuch > 0 && prev.length >= 40 && !prev.some((i) => i.id === v.id)) {
            notify("You've reached 40 different items. Finish this order before adding more.");
            return;
        }
        if (howMuch > 0 && qty > Math.min(20, v.stock[branch] || 0)) {
            notify("You've reached the available quantity for this branch.");
            return;
        }
        const next = prev.filter((i) => i.id !== v.id);
        if (qty > 0)
            next.splice(
                prev.findIndex((i) => i.id === v.id) === -1
                    ? next.length
                    : prev.findIndex((i) => i.id === v.id),
                0,
                { id: v.id, qty },
            );
        if (saveBag(next) && howMuch > 0) notify("Added to bag");
    }
    return { location, branch, saved, comparison, items, message, notify, toggle, adjust };
}
function read(key: string): number[] {
    try {
        const v = JSON.parse(localStorage.getItem("electronics." + key) || "[]");
        return Array.isArray(v) ? v.filter(Number.isSafeInteger) : [];
    } catch {
        return [];
    }
}
export type Store = ReturnType<typeof useStore>;
