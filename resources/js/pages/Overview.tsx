import { Head, Link, router } from "@inertiajs/react";
import {
    ArrowRight,
    ArrowUpRight,
    Wrench,
    CircleDollarSign,
    Coins,
    Inbox,
    Package,
    ReceiptText,
    RotateCcw,
    Search,
    ShoppingBag,
    ShoppingBasket,
    type LucideIcon,
} from "lucide-react";
import { useState } from "react";
import { etb, useShop } from "../shared";
import "./reports.css";

type Card = {
    name: string;
    value: number | string;
    href: string;
    hint: string;
};
type Update = {
    id: number;
    title: string;
    body: string;
    url: string;
    created_at: string;
    read_at: string | null;
};
type Point = { date: string; gross: number; orders: number };
type Stock = { physical: number; reserved: number; unavailable: number };
type OverviewProps = {
    cards: Card[];
    updates: Update[];
    day: string;
    sales: Point[] | null;
    stock: Stock | null;
};
const icons: Record<string, LucideIcon> = {
    Receipts: ReceiptText,
    Payments: CircleDollarSign,
    Aftercare: RotateCcw,
    Service: Wrench,
    Inventory: Package,
    Orders: ShoppingBag,
};

function DeskSearch() {
    const { can } = useShop();
    const [q, setQ] = useState("");
    const searchOrders = can("orders.view");
    const searchCustomers = can("customers.view") && can("customers.search");
    const [kind, setKind] = useState(searchOrders ? "orders" : "customers");
    if (!searchOrders && !searchCustomers) return null;
    return (
        <form
            className="row"
            role="search"
            onSubmit={(e) => {
                e.preventDefault();
                router.get("/desk/" + kind, { q: q.trim() });
            }}
        >
            {searchOrders && searchCustomers && (
                <select
                    aria-label="Search in"
                    style={{ width: "auto" }}
                    value={kind}
                    onChange={(e) => setKind(e.target.value)}
                >
                    <option value="orders">Orders</option>
                    <option value="customers">Customers</option>
                </select>
            )}
            <input
                style={{ flex: "1 1 220px" }}
                type="search"
                aria-label={"Find " + kind}
                maxLength={120}
                value={q}
                onChange={(e) => setQ(e.target.value)}
                placeholder={kind === "orders" ? "Order number, name or phone" : "Name, phone or email"}
            />
            <button className="btn secondary" type="submit">
                <Search size={17} />
                Search
            </button>
        </form>
    );
}

function Highlights({ cards }: { cards: Card[] }) {
    if (!cards.length) return null;
    return (
        <section aria-label="Today at a glance" className="ops-highlights">
            {cards.map((card) => {
                const Icon = icons[card.hint] ?? ShoppingBag;
                return (
                    <Link className="panel ops-tile" key={card.name} href={card.href}>
                        <span className="between">
                            <span className="ops-icon">
                                <Icon size={19} />
                            </span>
                            <ArrowUpRight size={16} />
                        </span>
                        <strong>{card.hint === "Receipts" ? etb(card.value) : card.value}</strong>
                        <span className="muted">{card.name}</span>
                    </Link>
                );
            })}
        </section>
    );
}

function SalesChart({ sales }: { sales: Point[] }) {
    const [range, setRange] = useState(7);
    const [hover, setHover] = useState<number | null>(null);
    const points = sales.slice(-range);
    const max = Math.max(1, ...points.map((p) => p.gross));
    const total = points.reduce((sum, p) => sum + p.gross, 0);
    const orders = points.reduce((sum, p) => sum + p.orders, 0);
    const label = (p: Point, short = false) =>
        Intl.DateTimeFormat(
            "en-GB",
            short && range === 7
                ? { weekday: "short", timeZone: "UTC" }
                : { day: "numeric", month: "short", timeZone: "UTC" },
        ).format(new Date(p.date));
    const focus = hover === null ? null : points[hover];
    const reportLink = (from: string, to: string) =>
        "/desk/reports?report=sales&from=" + from + "&to=" + to;
    return (
        <section className="panel ops-sales">
            <div className="between">
                <Link className="row" href={reportLink(points[0].date, points[range - 1].date)}>
                    <h2>Gross sales</h2>
                    <ArrowUpRight size={16} />
                </Link>
                <div className="ops-tabs" role="group" aria-label="Sales period">
                    {[7, 14, 30].map((r) => (
                        <button
                            key={r}
                            onClick={() => {
                                setHover(null);
                                setRange(r);
                            }}
                            aria-pressed={r === range}
                            aria-label={"Last " + r + " days"}
                        >
                            {r}D
                        </button>
                    ))}
                </div>
            </div>
            <strong className="ops-total">{etb(focus ? focus.gross : total)}</strong>
            <div className="muted">
                {focus ? label(focus) : "Last " + range + " days"} · {focus ? focus.orders : orders}{" "}
                completed {(focus?.orders ?? orders) === 1 ? "order" : "orders"}
            </div>
            <div className="ops-chart" onMouseLeave={() => setHover(null)}>
                {points.map((p, i) => (
                    <Link
                        key={p.date}
                        aria-label={label(p) + ", " + etb(p.gross) + ", " + p.orders + " orders"}
                        href={reportLink(p.date, p.date)}
                        onMouseEnter={() => setHover(i)}
                        onFocus={() => setHover(i)}
                        onBlur={() => setHover(null)}
                    >
                        <i style={{ height: (100 * p.gross) / max + "%" }} data-zero={!p.gross} />
                        {(range === 7 ||
                            i === range - 1 ||
                            (range === 14 ? i % 4 === 0 && i < 12 : i % 7 === 0 && i < 28)) && (
                            <small>{label(p, true)}</small>
                        )}
                    </Link>
                ))}
            </div>
        </section>
    );
}

function StockMeter({ stock }: { stock: Stock }) {
    const physical = Number(stock.physical);
    const free = physical - stock.reserved - stock.unavailable;
    const boundary = (units: number) => (physical ? (100 * units) / physical : 0);
    const levels: [string, number, string][] = [
        ["Available", free, "var(--accent)"],
        ["Reserved", stock.reserved, "#eaeaea"],
        ["Unavailable", stock.unavailable, "#69696b"],
    ];
    const gradient = physical
        ? `conic-gradient(var(--accent) 0 ${boundary(free)}%, #eaeaea ${boundary(free)}% ${boundary(physical - stock.unavailable)}%, #69696b 0)`
        : "#464648";
    return (
        <section className="panel ops-stock">
            <Link className="between" href="/desk/stock">
                <h2>Stock on hand</h2>
                <ArrowUpRight size={16} />
            </Link>
            <div className="ops-ring" style={{ background: gradient }}>
                <div>
                    <strong>{physical.toLocaleString()}</strong>
                    <small className="muted">Units</small>
                </div>
            </div>
            {levels.map(([label, value, color]) => (
                <div key={label} className="between">
                    <span className="row">
                        <i style={{ background: color }} />
                        {label}
                    </span>
                    <strong>{Number(value).toLocaleString()}</strong>
                </div>
            ))}
        </section>
    );
}

function WorkList({ cards }: { cards: Card[] }) {
    const groups = Array.from(new Set(cards.map((c) => c.hint)));
    return (
        <section className="panel stack">
            <h2>Branch activity</h2>
            {groups.map((group) => (
                <div key={group}>
                    <h3 className="eyebrow">{group}</h3>
                    {cards
                        .filter((c) => c.hint === group)
                        .map((c) => (
                            <Link
                                className="between noteline"
                                style={{ paddingBlock: 10 }}
                                key={c.name}
                                href={c.href}
                            >
                                <span>{c.name}</span>
                                <span className="row">
                                    <strong
                                        style={{
                                            fontVariantNumeric: "tabular-nums",
                                        }}
                                    >
                                        {c.hint === "Receipts" ? etb(c.value) : c.value}
                                    </strong>
                                    <ArrowRight size={15} />
                                </span>
                            </Link>
                        ))}
                </div>
            ))}
        </section>
    );
}

function Updates({ updates }: { updates: Update[] }) {
    const { unread, brand } = useShop();
    function open(item: Update) {
        const path = /^\/(?![\\/])/.test(item.url) ? item.url : "/inbox";
        if (item.read_at) router.visit(path);
        else
            router.post(
                "/inbox/read",
                { id: item.id },
                { preserveScroll: true, onSuccess: () => router.visit(path) },
            );
    }
    return (
        <section className="panel">
            <div className="between">
                <h2>Latest updates</h2>
                <Link href="/inbox" className="row" style={{ gap: 6 }}>
                    Inbox {unread > 0 && <span className="badge">{unread}</span>}
                    <ArrowRight size={16} />
                </Link>
            </div>
            {updates.map((item) => (
                <button
                    key={item.id}
                    type="button"
                    onClick={() => open(item)}
                    className="noteline"
                    style={{
                        textAlign: "left",
                        display: "block",
                        width: "100%",
                        overflowWrap: "anywhere",
                    }}
                >
                    <span className="between">
                        <strong>{item.title}</strong>
                        {!item.read_at && <span className="badge">New</span>}
                    </span>
                    <span style={{ display: "block", marginBlock: 5 }}>{item.body}</span>
                    <small className="muted">
                        {new Date(item.created_at.replace(" ", "T") + "Z").toLocaleString("en-GB", {
                            timeZone: brand.timezone,
                            dateStyle: "medium",
                            timeStyle: "short",
                        })}
                    </small>
                </button>
            ))}
            {!updates.length && (
                <div className="noteline row muted">
                    <Inbox size={20} />
                    No recent messages.
                </div>
            )}
        </section>
    );
}

export default function Overview({ cards, updates, day, sales, stock }: OverviewProps) {
    const { can, branch } = useShop();
    const ranked = [...cards].sort((a, b) => Number(!!b.value) - Number(!!a.value));
    const first = ranked.filter((c, i) => ranked.findIndex((x) => x.hint === c.hint) === i);
    const highlights = [...new Set([...first, ...ranked])].slice(0, 4);
    const rest = cards.filter((c) => !highlights.includes(c));
    return (
        <main className="page stack ops-page">
            <Head title="Overview" />
            <header className="page-head">
                <div>
                    <div className="eyebrow">{day}</div>
                    <h1>
                        {branch?.name ?? "Overview"}
                        <span style={{ color: "var(--accent)" }}>.</span>
                    </h1>
                </div>
                <div className="row">
                    {can("devices.view") && (
                        <Link href="/desk/devices" className="btn secondary">
                            <Wrench size={17} />
                            Devices & repairs
                        </Link>
                    )}
                    {can("shifts.open") && (
                        <Link href="/desk/shifts" className="btn secondary">
                            <Coins size={17} />
                            Cash shifts
                        </Link>
                    )}
                    {can("orders.counter_sale") && (
                        <Link href="/desk/counter" className="btn">
                            <ShoppingBasket size={17} />
                            New sale
                        </Link>
                    )}
                </div>
            </header>
            <DeskSearch />
            <Highlights cards={highlights} />
            {(sales || stock) && (
                <div className={sales && stock ? "ops-charts" : "stack"}>
                    {sales && <SalesChart sales={sales} />}
                    {stock && <StockMeter stock={stock} />}
                </div>
            )}
            <div className={rest.length ? "grid2" : "stack"}>
                {rest.length > 0 && <WorkList cards={rest} />}
                <Updates updates={updates} />
            </div>
        </main>
    );
}
