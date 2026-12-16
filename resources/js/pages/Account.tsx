import { Head, Link, router } from "@inertiajs/react";
import { ArrowUpRight, Bell, LogOut, ShieldCheck, ShoppingBag, UserRound, Wrench } from "lucide-react";
import { etb, useShop } from "../shared";
import "./reports.css";

type Order = {
    id: number;
    number: string;
    total: number;
    status: string;
    branch: string;
};
type Repair = { reference: string; status: string; name: string };

export default function Account({
    orders,
    repairs,
    devices,
}: {
    orders: Order[];
    repairs: Repair[];
    devices: number;
}) {
    const { user, unread } = useShop();
    const shortcuts = [
        {
            href: "/orders",
            label: "My orders",
            Icon: ShoppingBag,
            info: "Track payments and receipts",
        },
        {
            href: "/devices",
            label: "My devices",
            Icon: ShieldCheck,
            info: devices
                ? devices + (devices === 1 ? " registered device" : " registered devices")
                : "Warranty and service history",
        },
        {
            href: "/inbox",
            label: "Inbox",
            Icon: Bell,
            info: unread ? unread + " unread" : "All messages",
        },
        { href: "/profile", label: "My profile", Icon: UserRound, info: "Details and security" },
    ];
    return (
        <main className="page stack ops-page">
            <Head title="My account" />
            <header className="page-head">
                <div>
                    <span className="eyebrow">My account</span>
                    <h1>{user?.name}</h1>
                </div>
                <button className="btn secondary sm" onClick={() => router.post("/logout")}>
                    <LogOut size={16} /> Sign out
                </button>
            </header>
            <nav className="ops-highlights" aria-label="My account">
                {shortcuts.map(({ href, label, Icon, info }) => (
                    <Link href={href} key={href} className="panel ops-tile">
                        <div className="between">
                            <span className="ops-icon">
                                <Icon size={20} />
                            </span>
                            <ArrowUpRight size={17} />
                        </div>
                        <h2>{label}</h2>
                        <span className="muted">{info}</span>
                    </Link>
                ))}
            </nav>
            <div className="grid2">
                <section className="panel">
                    <div className="between">
                        <h2>Recent orders</h2>
                        {!!orders.length && (
                            <Link className="linky" href="/orders">
                                View all
                            </Link>
                        )}
                    </div>
                    {orders.map((o) => (
                        <Link className="noteline between" href={"/orders/" + o.id} key={o.id}>
                            <div>
                                <strong>{o.number}</strong>
                                <div className="muted">
                                    {o.branch} · {etb(o.total)}
                                </div>
                            </div>
                            <span className="row">
                                <span className="badge">{o.status.replaceAll("_", " ")}</span>
                                <ArrowUpRight size={16} />
                            </span>
                        </Link>
                    ))}
                    {!orders.length && (
                        <div className="noteline stack">
                            <p className="muted">New orders and payment updates will appear here.</p>
                            <Link href="/collection" className="btn secondary">
                                Shop electronics <ArrowUpRight size={16} />
                            </Link>
                        </div>
                    )}
                </section>
                <section className="panel">
                    <div className="between">
                        <h2>Warranty & repairs</h2>
                        <Wrench size={20} color="var(--accent)" />
                    </div>
                    {repairs.map((c) => (
                        <Link
                            key={c.reference}
                            className="noteline between"
                            href={"/devices?q=" + encodeURIComponent(c.reference)}
                        >
                            <div>
                                <strong>{c.name}</strong>
                                <div className="muted">{c.reference}</div>
                            </div>
                            <span className="badge">{c.status.replaceAll("_", " ")}</span>
                        </Link>
                    ))}
                    <div className="noteline stack">
                        {!repairs.length && (
                            <p className="muted">
                                {devices
                                    ? "No open repairs. Select a registered device to check coverage or request service."
                                    : "After handover, your registered devices and their warranty details will appear here."}
                            </p>
                        )}
                        <Link className="btn" href="/devices">
                            View devices <ArrowUpRight size={16} />
                        </Link>
                    </div>
                </section>
            </div>
        </main>
    );
}
