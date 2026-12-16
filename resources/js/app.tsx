import { createInertiaApp, Head, Link, router, usePage } from "@inertiajs/react";
import { createRoot } from "react-dom/client";
import { ReactNode, useEffect, useState } from "react";
import {
    Menu,
    X,
    Search,
    UserRound,
    ShoppingBag,
    LogOut,
    Bell,
    LayoutDashboard,
    Store,
    Users,
    ShoppingBasket,
    Cpu,
    ChartNoAxesCombined,
    Package,
    Settings,
    ShieldCheck,
    Building2,
    ContactRound,
    History,
    WalletCards,
    Coins,
    Receipt,
    ArrowUpRight,
    Heart,
    MapPin,
    ChevronDown,
    Wrench,
    LayoutGrid,
    RefreshCw,
    type LucideIcon,
} from "lucide-react";
import { bag, useShop, setCurrency } from "./shared";
import "@fontsource-variable/dm-sans/index.css";
import "../css/app.css";
import "../css/navigation.css";

function Wordmark({ desk = false }) {
    const { brand } = useShop();
    return (
        <Link href={desk ? "/desk" : "/"} className="wordmark" title={brand.name}>
            {brand.logo ? (
                <img src={brand.logo} alt="" />
            ) : (
                <svg viewBox="0 0 46 44" fill="currentColor" aria-hidden="true">
                    <path d="M17 3Q18 2 20 2H45L40 11H10ZM9 17H39L34 26H3ZM4 32H32L27 41H0Z" />
                </svg>
            )}
            <span>{brand.name}</span>
        </Link>
    );
}
function Logout() {
    return (
        <button
            className="icn"
            title="Sign out"
            aria-label="Sign out"
            onClick={() => router.post("/logout")}
        >
            <LogOut />
        </button>
    );
}
function Inbox() {
    const { unread } = useShop();
    return (
        <Link href="/inbox" className="icn" aria-label="Inbox">
            <Bell />
            {!!unread && <sup>{unread}</sup>}
        </Link>
    );
}
function StoreHeader() {
    const { url } = usePage();
    const { user, brand, shops, storeBranch, can } = useShop();
    const [menu, showMenu] = useState(false);
    const [count, update] = useState(0);
    useEffect(() => {
        const fn = () => update(bag().reduce((a, b) => a + b.qty, 0));
        fn();
        showMenu(false);
        window.addEventListener("storage", fn);
        return () => window.removeEventListener("storage", fn);
    }, [url]);
    const links = [
        ["/collection", "All categories"],
        ["/new", "New arrivals"],
        ["/deals", "Deals"],
        ["/compare", "Compare"],
        user && user.kind !== "customer"
            ? [can("orders.view") ? "/desk/orders" : "/desk", "Workspace"]
            : ["/orders", "Track order"],
        ["/support", "Warranty & repairs"],
    ];
    const location = shops.find((s) => s.id === storeBranch) ?? shops[0];
    const signed = user ? (user.kind === "customer" ? "/account" : "/desk") : "/login";
    return (
        <>
            {brand.notice && <div className="announce">{brand.notice}</div>}
            <header
                className="masthead"
                onKeyDown={(e) => {
                    if (e.key === "Escape") showMenu(false);
                }}
            >
                <div className="topbar">
                    <button
                        className="hamburger icn"
                        aria-label="Navigation"
                        aria-expanded={menu}
                        onClick={() => showMenu(!menu)}
                    >
                        {menu ? <X /> : <Menu />}
                    </button>
                    <Wordmark />
                    <form
                        key={url}
                        role="search"
                        className="model-search"
                        onSubmit={(e) => {
                            e.preventDefault();
                            router.get("/collection", {
                                q: String(new FormData(e.currentTarget).get("q") || "").trim(),
                            });
                        }}
                    >
                        <button type="submit" aria-label="Search">
                            <Search size={21} />
                        </button>
                        <input
                            aria-label="Search products, brands or models"
                            placeholder="Search products, brands or models"
                            name="q"
                            type="search"
                            maxLength={160}
                            defaultValue={
                                new URL(url, window.location.origin).searchParams.get("q") || ""
                            }
                        />
                    </form>
                    {!!location && (
                        <label className="branch-picker">
                            <MapPin />
                            <span>{location.name}</span>
                            <ChevronDown size={16} />
                            <select
                                aria-label="Shopping branch"
                                value={location.id}
                                onChange={(e) =>
                                    router.post(
                                        "/location",
                                        { id: e.target.value },
                                        { preserveScroll: true },
                                    )
                                }
                            >
                                {shops.map((s) => (
                                    <option key={s.id} value={s.id}>
                                        {s.name}
                                    </option>
                                ))}
                            </select>
                        </label>
                    )}
                    <div className="actions">
                        <Link href="/wishlist" className="icn" aria-label="Wishlist">
                            <Heart />
                        </Link>
                        <Link href={signed} className="icn" aria-label={user ? "Account" : "Sign in"}>
                            <UserRound />
                        </Link>
                        <Link href="/bag" aria-label="Shopping bag" className="icn">
                            <ShoppingBag />
                            {count > 0 && <sup>{count}</sup>}
                        </Link>
                    </div>
                </div>
                <nav className={menu ? "expanded" : ""}>
                    {links.map(([href, title], i) => (
                        <Link
                            onClick={() => showMenu(false)}
                            className={url === href ? "current" : ""}
                            key={href}
                            href={href}
                        >
                            {i === 0 && <LayoutGrid size={17} />}
                            {title}
                            {i === 0 && <ChevronDown size={15} />}
                        </Link>
                    ))}
                </nav>
            </header>
        </>
    );
}
function Footer() {
    const { user, brand } = useShop();
    return (
        <footer className="footer">
            <div className="benefits">
                <Link href="/stores">
                    <Store /> Branch pickup
                </Link>
                <Link href="/support">
                    <ShieldCheck />
                    Warranty support
                </Link>
                <Link href="/policies">
                    <RefreshCw />
                    Easy returns
                </Link>
            </div>
            <div className="between footlinks">
                <Wordmark />
                <div className="row">
                    <Link href="/stores">Our stores</Link>
                    <Link href="/contact">Contact</Link>
                    <Link href="/policies#privacy">Privacy</Link>
                    <Link href="/policies">Terms</Link>
                    {user ? (
                        <>
                            <Inbox />
                            <Logout />
                        </>
                    ) : (
                        <Link href="/staff/login">Staff access</Link>
                    )}
                </div>
            </div>
            {brand.footer && (
                <small className="muted">
                    © {new Date().getFullYear()} {brand.name} · {brand.footer}
                </small>
            )}
        </footer>
    );
}
const entries: [string, string, LucideIcon, string?][] = [
    ["", "Overview", LayoutDashboard],
    ["orders", "Orders", ShoppingBasket, "orders.view"],
    ["counter", "Counter sale", Receipt, "orders.counter_sale"],
    ["devices", "Devices & repairs", Wrench, "devices.view"],
    ["customers", "Customers", ContactRound, "customers.view"],
    ["products", "Catalog", Cpu, "catalog.view"],
    ["stock", "Inventory", Package, "stock.view"],
    ["shifts", "Cash shifts", Coins, "shifts.open"],
    ["payments", "Payment accounts", WalletCards, "payment_accounts.manage"],
    ["reports", "Reports", ChartNoAxesCombined, "reports.branch_sales reports.cash reports.inventory"],
    ["audit", "Audit log", History, "audit.view_all audit.view_branch"],
    ["team", "Team", Users, "staff.view"],
    ["roles", "Permissions", ShieldCheck, "roles.view"],
    ["branches", "Branches", Building2, "branches.view"],
    ["settings", "Shop settings", Settings, "brand.manage"],
];
function DeskLayout({ children }: { children: ReactNode }) {
    const { user, can, branch, branches } = useShop(),
        { url } = usePage();
    const [menu, open] = useState(false);
    useEffect(() => open(false), [url]);
    return (
        <div className="workspace">
            {menu && <button className="curtain" aria-label="Close menu" onClick={() => open(false)} />}
            <aside className={"side " + (menu ? "show" : "")}>
                <Wordmark desk />
                <nav>
                    {entries
                        .filter(([, , , perm]) => !perm || perm.split(" ").some(can))
                        .map(([path, title, Icon]) => {
                            const href = path ? "/desk/" + path : "/desk";
                            return (
                                <Link
                                    href={href}
                                    key={path}
                                    className={
                                        url.split("?")[0] === href ||
                                        (path && url.startsWith(href + "/"))
                                            ? "active"
                                            : ""
                                    }
                                    onClick={() => open(false)}
                                >
                                    <Icon size={17} />
                                    {title}
                                </Link>
                            );
                        })}
                </nav>
                <Link href="/">
                    <Store size={17} />
                    View storefront
                    <ArrowUpRight size={14} />
                </Link>
            </aside>
            <div className="desk-main">
                <header className="desk-nav">
                    <button className="icn mobile" onClick={() => open(true)} aria-label="Menu">
                        <Menu />
                    </button>
                    {branches.length > 1 && can("branches.switch") ? (
                        <select
                            aria-label="Active branch"
                            value={branch?.id}
                            onChange={(e) =>
                                router.post(
                                    "/desk/switch",
                                    { branch_id: e.target.value },
                                    { preserveState: false },
                                )
                            }
                        >
                            {branches.map((b) => (
                                <option value={b.id} key={b.id}>
                                    {b.name}
                                </option>
                            ))}
                        </select>
                    ) : (
                        <b>{branch?.name}</b>
                    )}
                    <div className="row">
                        <Inbox />
                        <Link href="/profile" className="icn" aria-label="Your profile">
                            <UserRound />
                            <span>{user?.name}</span>
                        </Link>
                        <Logout />
                    </div>
                </header>
                {children}
            </div>
        </div>
    );
}
function Flash() {
    const { flash, errors } = useShop();
    const message = Object.values(errors).filter(Boolean).join(" ") || flash?.error || flash?.success;
    const [hide, setHide] = useState(false);
    useEffect(() => {
        setHide(false);
        if (!message || flash?.error || Object.keys(errors).length) return;
        const timer = setTimeout(() => setHide(true), 5200);
        return () => clearTimeout(timer);
    }, [flash, errors, message]);
    if (!message || hide) return null;
    return (
        <div
            role="alert"
            className={"toast " + (flash?.error || Object.keys(errors).length ? "problem" : "")}
        >
            <span>{message}</span>
            <button className="icn" aria-label="Dismiss" onClick={() => setHide(true)}>
                <X size={18} />
            </button>
        </div>
    );
}
function Shell({ children }: { children: ReactNode }) {
    const { user, brand, branch, locale } = useShop(),
        { url, component } = usePage();
    setCurrency(brand.currency);
    const path = url.split("?")[0];
    const desk =
        path.startsWith("/desk") ||
        (user && user.kind !== "customer" && ["/profile", "/inbox"].includes(path));
    useEffect(() => {
        document.documentElement.style.setProperty("--accent", brand.accent);
        document.documentElement.lang = locale;
        const icon = document.querySelector<HTMLLinkElement>('link[rel="icon"]');
        if (icon) icon.href = brand.icon || "/mark.svg";
        return router.on("before", ({ detail: { visit } }) => {
            if (branch && visit.url.pathname.startsWith("/desk"))
                visit.headers["X-ElectronicsShop-Branch"] = String(branch.id);
        });
    }, [branch?.id, brand, locale]);
    return (
        <>
            <Head title={brand.name} />
            <Flash />
            {desk ? (
                <DeskLayout>{children}</DeskLayout>
            ) : (
                <div className="public">
                    <StoreHeader />
                    <main>{children}</main>
                    <Footer />
                </div>
            )}
        </>
    );
}
const pages = import.meta.glob<any>("./pages/**/*.tsx");
createInertiaApp({
    resolve: async (name) => {
        const mod = await pages["./pages/" + name + ".tsx"]();
        mod.default.layout = (page: ReactNode) => <Shell>{page}</Shell>;
        return mod.default;
    },
    setup: ({ el, App, props }) => createRoot(el).render(<App {...props} />),
    progress: { color: "#ff7300", showSpinner: false },
});
