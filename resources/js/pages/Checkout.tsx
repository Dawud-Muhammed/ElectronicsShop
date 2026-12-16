import { SerialInputs } from "./SerialInputs";
import { useState } from "react";
import { Head, Link, router } from "@inertiajs/react";
import { Check, MapPin, Minus, Plus, ShoppingBag, Truck } from "lucide-react";
import { etb, useShop } from "../shared";
import "../../css/commerce.css";

type Line = {
    variant_id: number;
    sku: string;
    barcode?: string;
    serialized: boolean;
    warranty_months: number;
    size: string;
    name: string;
    image: string;
    price: number;
    quantity: number;
};
type Location = {
    id: number;
    name: string;
    address: string;
    pickup: boolean;
    delivery: boolean;
    delivery_fee: number;
    phone: string;
};
type Stock = { branch_id: number; variant_id: number; available: number };
export default function Checkout({
    locations,
    lines,
    counter,
    direct,
    inventory,
    preferred,
    token,
}: {
    locations: Location[];
    lines: Line[];
    counter: boolean;
    direct: boolean;
    inventory: Stock[];
    preferred: number;
    token: string;
}) {
    const { user, can, brand } = useShop();
    const [items, setItems] = useState<Line[]>(counter ? [] : lines);
    const [term, setTerm] = useState("");
    const qty = (branch: number, id: number) =>
        inventory.find((x) => x.branch_id === branch && x.variant_id === id)?.available ?? 0;
    const valid = (b: Location) =>
        (counter || b.delivery || b.pickup) &&
        items.every((i) => qty(b.id, i.variant_id) >= i.quantity);
    const defaults =
        locations.find((b) => b.id === preferred && valid(b)) ?? locations.find(valid) ?? locations[0];
    const [place, setPlace] = useState(defaults?.id);
    const b = locations.find((x) => x.id === place) ?? defaults;
    const [delivery, setDelivery] = useState(!counter && !defaults?.pickup && defaults?.delivery);
    const [release, setRelease] = useState(false);
    const [cash, setCash] = useState(false);
    const [busy, setBusy] = useState(false);
    const amount = items.reduce((sum, i) => sum + i.price * i.quantity, 0);
    const total = amount + (delivery ? (b?.delivery_fee ?? 0) : 0);
    const adjust = (i: Line, n: number) =>
        setItems((current) =>
            current.find((x) => x.variant_id === i.variant_id)
                ? current
                      .map((x) =>
                          x.variant_id === i.variant_id ? { ...x, quantity: x.quantity + n } : x,
                      )
                      .filter((x) => x.quantity > 0)
                : [...current, { ...i, quantity: 1 }],
        );
    const title = counter ? "Counter sale" : "Checkout";
    if (!b)
        return (
            <div className="page">
                <h1>{title}</h1>
                <p>No branch is currently open for sales.</p>
            </div>
        );
    return (
        <form
            className="page stack commerce"
            onSubmit={(e) => {
                e.preventDefault();
                if (busy || !valid(b) || !items.length) return;
                const data = Object.fromEntries(new FormData(e.currentTarget));
                setBusy(true);
                router.post(
                    counter ? "/desk/counter" : "/checkout",
                    {
                        ...data,
                        branch_id: b.id,
                        total,
                        currency: brand.currency,
                        token,
                        direct,
                        method: delivery ? "delivery" : "pickup",
                        cashNow: cash,
                        items: items.map((i) => i.variant_id + ":" + i.quantity).join(","),
                    },
                    { onFinish: () => setBusy(false) },
                );
            }}
        >
            <Head title={title} />
            <div className="page-head">
                <div>
                    <div className="eyebrow">
                        {brand.name} / {counter ? b.name : "01 — Order details"}
                    </div>
                    <h1>{title}</h1>
                </div>
                <Link className="btn secondary" href={counter ? "/desk/orders" : "/bag"}>
                    {counter ? "Orders" : "Edit bag"}
                </Link>
            </div>
            <div className="grid2 commerce-grid">
                <div className="stack">
                    {counter && (
                        <section className="panel stack">
                            <h2>Find a product</h2>
                            <input
                                aria-label="Search catalogue"
                                placeholder="Name, SKU, barcode or configuration"
                                value={term}
                                onChange={(e) => setTerm(e.target.value)}
                                onKeyDown={(e) => {
                                    if (e.key !== "Enter") return;
                                    e.preventDefault();
                                    const key = term.trim().toLowerCase();
                                    if (!key) return;
                                    const match = lines.find(
                                        (item) =>
                                            item.sku.toLowerCase() === key ||
                                            item.barcode?.toLowerCase() === key,
                                    );
                                    if (
                                        match &&
                                        (items.find((row) => row.variant_id === match.variant_id)
                                            ?.quantity ?? 0) < Math.min(99, qty(b.id, match.variant_id))
                                    ) {
                                        adjust(match, 1);
                                        setTerm("");
                                    }
                                }}
                            />
                            <div className="commerce-list">
                                {lines
                                    .filter((i) =>
                                        [i.name, i.sku, i.size, i.barcode]
                                            .join(" ")
                                            .toLowerCase()
                                            .includes(term.trim().toLowerCase()),
                                    )
                                    .map((i) => (
                                        <button
                                            key={i.variant_id}
                                            type="button"
                                            className="commerce-item"
                                            onClick={() => adjust(i, 1)}
                                            disabled={
                                                Math.min(qty(b.id, i.variant_id), 99) <=
                                                (items.find((x) => x.variant_id === i.variant_id)
                                                    ?.quantity ?? 0)
                                            }
                                        >
                                            <img src={i.image} alt="" />
                                            <span>
                                                {i.name} · {i.size}
                                                <small>
                                                    {i.sku} / {qty(b.id, i.variant_id)} in stock
                                                </small>
                                            </span>
                                            <b>{etb(i.price)}</b>
                                            <Plus size={17} />
                                        </button>
                                    ))}
                            </div>
                        </section>
                    )}
                    <section className="panel stack">
                        <h2>{counter ? "Customer details" : "Your details"}</h2>
                        <div className="grid2">
                            <label>
                                Full name
                                <input
                                    name="name"
                                    autoComplete="name"
                                    defaultValue={counter ? "Walk-in" : (user?.name ?? "")}
                                    required
                                    maxLength={120}
                                />
                            </label>
                            <label>
                                Phone
                                <input
                                    name="phone"
                                    type="tel"
                                    autoComplete="tel"
                                    defaultValue={counter ? "" : (user?.phone ?? "")}
                                    required={!counter || delivery || !cash || !release}
                                    placeholder="Include country code"
                                />
                            </label>
                        </div>
                        <h2>How to receive your order</h2>
                        {!counter && (
                            <label>
                                Branch
                                <select
                                    value={b.id}
                                    onChange={(e) => {
                                        const id = Number(e.target.value);
                                        setPlace(id);
                                        setDelivery(!locations.find((x) => x.id === id)?.pickup);
                                    }}
                                >
                                    {locations.map((place) => (
                                        <option
                                            key={place.id}
                                            value={place.id}
                                            disabled={!valid(place)}
                                        >
                                            {place.name}
                                            {!valid(place) ? " — unavailable" : ""}
                                        </option>
                                    ))}
                                </select>
                            </label>
                        )}
                        <div className="row">
                            <button
                                type="button"
                                aria-pressed={!delivery}
                                className={"btn " + (delivery ? "secondary" : "")}
                                disabled={!b.pickup && !counter}
                                onClick={() => setDelivery(false)}
                            >
                                <MapPin size={16} />
                                Pick up
                            </button>
                            {b.delivery && (
                                <button
                                    type="button"
                                    aria-pressed={!!delivery}
                                    className={"btn " + (!delivery ? "secondary" : "")}
                                    onClick={() => setDelivery(true)}
                                >
                                    <Truck size={16} />
                                    Delivery + {etb(b.delivery_fee)}
                                </button>
                            )}
                        </div>
                        <p className="muted">
                            {b.name} / {b.address} / {b.phone}
                        </p>
                        {delivery && (
                            <label>
                                Delivery address and landmark
                                <textarea
                                    name="address"
                                    required
                                    maxLength={500}
                                    placeholder={brand.address_format || undefined}
                                />
                            </label>
                        )}
                        <small>{delivery ? brand.delivery : brand.pickup}</small>
                    </section>
                </div>
                <aside className="panel stack commerce-basket">
                    <h2 className="row">
                        <ShoppingBag size={22} /> Order summary
                    </h2>
                    {!items.length && <p className="muted">Select the products to sell.</p>}
                    {items.map((i) => (
                        <div className="commerce-item" key={i.variant_id}>
                            <img src={i.image} alt="" />
                            <div>
                                {i.name}
                                <small>
                                    {i.size} / {i.sku}
                                </small>
                                {i.warranty_months > 0 && (
                                    <small>{i.warranty_months}-month warranty</small>
                                )}
                                {counter && (
                                    <div className="row">
                                        <button
                                            aria-label="Decrease"
                                            type="button"
                                            className="btn secondary sm"
                                            onClick={() => adjust(i, -1)}
                                        >
                                            <Minus size={14} />
                                        </button>
                                        {i.quantity}
                                        <button
                                            aria-label="Increase"
                                            type="button"
                                            className="btn secondary sm"
                                            disabled={
                                                i.quantity >= Math.min(qty(b.id, i.variant_id), 99)
                                            }
                                            onClick={() => adjust(i, 1)}
                                        >
                                            <Plus size={14} />
                                        </button>
                                    </div>
                                )}
                            </div>
                            <b>
                                {i.quantity} × {etb(i.price)}
                            </b>
                        </div>
                    ))}
                    {delivery && (
                        <div className="between">
                            <span>Delivery</span>
                            <b>{etb(b.delivery_fee)}</b>
                        </div>
                    )}
                    <div className="between commerce-total">
                        <span>Total</span>
                        <strong>{etb(total)}</strong>
                    </div>
                    {!valid(b) && (
                        <p className="error">
                            No eligible branch has this selection. Change configurations, reduce
                            quantities or split your order.
                        </p>
                    )}
                    {counter && can("payments.record_cash") && (
                        <>
                            <label className="commerce-check">
                                <input
                                    type="checkbox"
                                    checked={cash}
                                    onChange={(e) => setCash(e.target.checked)}
                                />
                                Full cash amount received now
                            </label>
                            {cash && !delivery && can("orders.handover") && (
                                <label className="commerce-check">
                                    <input
                                        type="checkbox"
                                        checked={release}
                                        onChange={(e) => setRelease(e.target.checked)}
                                        name="releaseNow"
                                        value="1"
                                    />
                                    Goods handed over now
                                </label>
                            )}
                        </>
                    )}
                    {counter && cash && release && !delivery && <SerialInputs lines={items} />}
                    {!counter && (
                        <p className="commerce-instructions">
                            Your branch will confirm availability and price before you pay.
                        </p>
                    )}
                    {brand.policies && (
                        <details>
                            <summary>Order policies</summary>
                            <p>{brand.policies}</p>
                        </details>
                    )}
                    <button className="btn" disabled={busy || !items.length || !valid(b)}>
                        <Check size={16} />
                        {busy ? "Saving…" : counter ? "Record sale" : "Request order"}
                    </button>
                </aside>
            </div>
        </form>
    );
}
