import { Head, Link, router } from "@inertiajs/react";
import {
    ArrowRight,
    MapPin,
    Phone,
    Mail,
    Clock,
    Minus,
    Plus,
    Trash2,
    ShieldCheck,
    Receipt,
    Store as Branch,
    ArrowUpRight,
    X,
} from "lucide-react";
import { useShop, etb, saveBag, hasBranchPhone } from "../shared";
import { type Props, type Store, type Location, checkout, useStore, pageOf } from "../store/model";
import { Row, Section, Hero, Categories, Empty, ItemArt } from "../store/Showcase";
import { Browse, Compare, Detail } from "../store/Browse";
import "../../css/shop.css";

function Bag({ data, s }: { data: Props; s: Store }) {
    const { user, can } = useShop();
    const items = s.items.map((i) => {
        const p = data.products.find((p) => p.variants.some((v) => v.id === i.id));
        const v = p?.variants.find((v) => v.id === i.id);
        return { ...i, p, v };
    });
    if (!items.length)
        return (
            <div className="catalog-shell">
                <Empty
                    title="Your bag is empty"
                    detail="Pick a product and choose a configuration to get started."
                />
            </div>
        );
    const subtotal = items.reduce((sum, i) => sum + i.qty * (i.v?.price || 0), 0);
    const allowed = data.locations.filter(
        (location) =>
            (location.pickup || location.delivery) &&
            items.every((i) => i.v && (i.v.stock[location.id] || 0) >= i.qty),
    );
    const valid = allowed.some((l) => l.id === s.branch);
    return (
        <div className="catalog-shell">
            <Section title="Shopping bag" />
            <div className="bag-grid">
                <section className="stack">
                    {items.map(({ id, p, v, qty }) => (
                        <article className="panel bag-row" key={id}>
                            {p && v ? (
                                <>
                                    <Link href={pageOf(p, v)}>
                                        <ItemArt src={p.image} alt={p.name} />
                                    </Link>
                                    <div>
                                        <Link href={pageOf(p, v)}>
                                            <h3>{p.name}</h3>
                                        </Link>
                                        <span className="muted">{v.size}</span>
                                        {(v.stock[s.branch] || 0) < qty && (
                                            <p className="error">
                                                {v.stock[s.branch] || 0} in stock here
                                            </p>
                                        )}
                                        <div className="qty">
                                            <button
                                                aria-label={"Decrease " + p.name}
                                                onClick={() => s.adjust(v, -1)}
                                            >
                                                <Minus size={15} />
                                            </button>
                                            <b>{qty}</b>
                                            <button
                                                aria-label={"Increase " + p.name}
                                                disabled={qty >= Math.min(20, v.stock[s.branch] || 0)}
                                                onClick={() => s.adjust(v, 1)}
                                            >
                                                <Plus size={15} />
                                            </button>
                                        </div>
                                    </div>
                                    <strong>{etb(qty * v.price)}</strong>
                                </>
                            ) : (
                                <p className="error">
                                    This configuration is no longer available. Remove it to continue.
                                </p>
                            )}
                            <button
                                className="icn"
                                onClick={() => saveBag(s.items.filter((i) => i.id !== id))}
                                aria-label={"Remove " + (p?.name ?? "unavailable item")}
                            >
                                <Trash2 />
                            </button>
                        </article>
                    ))}
                </section>
                <aside className="stack panel summary-card">
                    <div className="eyebrow">Order summary</div>
                    <h2>{etb(subtotal)}</h2>
                    <p>
                        {s.items.reduce((n, i) => n + i.qty, 0)} units · {s.location.name}
                    </p>
                    <p className="muted">
                        Choose pickup or delivery next. You’ll see the total before you request an
                        order.
                    </p>
                    {valid ? (
                        user && user.kind !== "customer" ? (
                            <Link
                                className="btn"
                                href={can("orders.counter_sale") ? "/desk/counter" : "/desk"}
                            >
                                {can("orders.counter_sale") ? "Open counter sale" : "Staff workspace"}
                            </Link>
                        ) : (
                            <Link className="btn" href={checkout(s.items, s.branch)}>
                                Checkout <ArrowRight size={17} />
                            </Link>
                        )
                    ) : (
                        <>
                            <p>
                                This branch can’t supply your whole bag. Adjust quantities or switch
                                branches.
                            </p>
                            {allowed.map((b) => (
                                <button
                                    className="btn secondary"
                                    key={b.id}
                                    onClick={() => router.post("/location", { id: b.id })}
                                >
                                    Switch to {b.name}
                                </button>
                            ))}
                        </>
                    )}
                    <Link href="/collection" className="linky">
                        Keep shopping
                    </Link>
                </aside>
            </div>
        </div>
    );
}
function Info({ data, s }: { data: Props; s: Store }) {
    const { brand, user, can } = useShop();
    const devicePage =
        user && user.kind !== "customer"
            ? can("devices.view")
                ? "/desk/devices"
                : "/desk"
            : "/devices";
    const { view, locations } = data;
    return (
        <div className="catalog-shell info stack">
            {view === "support" && (
                <>
                    <Section title="Warranty & repairs" />
                    <div className="grid3">
                        <article className="panel stack">
                            <ShieldCheck />
                            <h2>Find your device</h2>
                            <p>
                                Serial numbers and warranty terms are linked to your order when the
                                device is handed over. Sign in to check the coverage dates.
                            </p>
                            <Link className="btn" href={devicePage}>
                                My devices <ArrowRight size={18} />
                            </Link>
                        </article>
                        <article className="panel stack">
                            <Receipt />
                            <h2>Request a repair</h2>
                            <p>
                                Choose a registered device, describe the problem and submit a request.
                                You can follow the service history and review any repair quote there.
                            </p>
                            <Link className="linky" href={devicePage + "?open=1"}>
                                View service requests
                            </Link>
                        </article>
                        <article className="panel stack">
                            <Branch />
                            <h2>Bought in store?</h2>
                            <p>
                                Bring your receipt and the device to the selling branch. Staff can look
                                up your purchase and open a service case.
                            </p>
                            <Link href="/stores" className="linky">
                                Our stores
                            </Link>
                        </article>
                    </div>
                    <details className="panel">
                        <summary>How do I pay for a repair?</summary>
                        <p>
                            If a repair needs payment, review the quoted amount and approve it first.
                            Use the payment instructions on the linked order and wait for staff
                            verification.
                        </p>
                    </details>
                    <details className="panel">
                        <summary>Can I return a device?</summary>
                        <p>{brand.policies}</p>
                    </details>
                </>
            )}
            {view === "policies" && (
                <>
                    <Section title="Shop policies" />
                    {[
                        ["Returns and warranty", brand.policies],
                        ["Pickup", brand.pickup],
                        ["Delivery", brand.delivery],
                        [
                            "Payments",
                            "Wait for the team to confirm your order. Pay using the instructions on that order and upload the transfer proof. Staff verify the money received before confirming payment.",
                        ],
                        [
                            "Privacy",
                            "We use contact details, receipts, device identifiers and service records to process orders and support requests. Payment evidence is private. This browser stores your shopping bag, comparisons and wishlist. Contact your branch for questions about your records.",
                        ],
                    ].map(([title, body]) => (
                        <article
                            className="panel stack"
                            id={title === "Privacy" ? "privacy" : undefined}
                            key={title}
                        >
                            <h2>{title}</h2>
                            <p>{body}</p>
                        </article>
                    ))}
                </>
            )}
            {["stores", "contact"].includes(view) && (
                <>
                    <Section title={view === "stores" ? "Our stores" : "Contact us"} />
                    <p>{brand.about}</p>
                    <div className="row">
                        {brand.email && (
                            <a href={"mailto:" + brand.email}>
                                <Mail size={18} /> {brand.email}
                            </a>
                        )}
                        {hasBranchPhone(brand.phone) && (
                            <a href={"tel:" + brand.phone}>
                                <Phone size={18} /> {brand.phone}
                            </a>
                        )}
                        {brand.social && (
                            <a href={brand.social}>
                                Social <ArrowUpRight size={17} />
                            </a>
                        )}
                    </div>
                    <div className="grid2">
                        {locations.map((b) => (
                            <Office key={b.id} b={b} s={s} />
                        ))}
                    </div>
                    <p className="muted">Hours shown in {brand.timezone.replaceAll("_", " ")}.</p>
                </>
            )}
        </div>
    );
}
function Office({ b, s }: { b: Location; s: Store }) {
    const days = ["", "Monday", "Tuesday", "Wednesday", "Thursday", "Friday", "Saturday", "Sunday"];
    const off = typeof b.closed_days === "string" ? JSON.parse(b.closed_days) : b.closed_days;
    return (
        <article className="panel stack">
            <h2>{b.name}</h2>
            <span>
                <MapPin /> {b.address}
            </span>
            {hasBranchPhone(b.phone) && (
                <a href={"tel:" + b.phone}>
                    <Phone /> {b.phone}
                </a>
            )}
            <span>
                <Clock /> {b.opens_at.slice(0, 5)} – {b.closes_at.slice(0, 5)}{" "}
                {off?.length
                    ? " · Closed " + off.map((n: number) => days[n]).join(", ")
                    : " · Every day"}
            </span>
            <span>
                {[b.pickup && "Branch pickup", b.delivery && "Delivery " + etb(b.delivery_fee)]
                    .filter(Boolean)
                    .join(" · ")}
            </span>
            <button
                className="btn secondary"
                disabled={s.branch === b.id}
                onClick={() => router.post("/location", { id: b.id }, { preserveScroll: true })}
            >
                {s.branch === b.id ? "Selected branch" : "Shop this branch"}
            </button>
        </article>
    );
}
export default function StorePage(data: Props) {
    const { view, products, meta } = data;
    const s = useStore(products);
    const product = products.find((p) => p.slug === data.slug);
    const toast =
        s.message === "Added to bag" || s.message.startsWith("You've reached")
            ? ["/bag", "View bag"]
            : s.message.includes("comparison")
              ? ["/compare", "Compare"]
              : ["/wishlist", "Wishlist"];
    return (
        <>
            <Head title={meta.title}>
                {meta.private ? (
                    <meta head-key="robots" name="robots" content="noindex, nofollow" />
                ) : (
                    <>
                        <link head-key="canonical" rel="canonical" href={meta.url} />
                        <meta head-key="description" name="description" content={meta.description} />
                        <meta head-key="ogtitle" property="og:title" content={meta.title} />
                        <meta head-key="ogdesc" property="og:description" content={meta.description} />
                        <meta head-key="ogimage" property="og:image" content={meta.image} />
                        <script
                            head-key="structured"
                            type="application/ld+json"
                            dangerouslySetInnerHTML={{
                                __html: JSON.stringify(meta.schema).replace(/</g, "\\u003c"),
                            }}
                        />
                    </>
                )}
            </Head>
            {view === "home" ? (
                <div className="storefront">
                    <Hero products={products} s={s} />
                    {!!products.length && (
                        <div className="home-rows">
                            <Section title="Shop by category" href="/collection" />
                            <Categories products={products} />
                            <Section title="Featured tech" href="/collection" />
                            <Row products={products.slice(0, 4)} s={s} />
                        </div>
                    )}
                </div>
            ) : view === "product" && product ? (
                <Detail key={product.id} data={data} s={s} p={product} />
            ) : view === "bag" ? (
                <Bag data={data} s={s} />
            ) : view === "compare" ? (
                <Compare products={products} s={s} />
            ) : ["collection", "new", "deals", "wishlist"].includes(view) ? (
                <Browse key={view + data.query + data.category} data={data} s={s} />
            ) : (
                <Info data={data} s={s} />
            )}
            {s.message && (
                <div className="toast" role="status">
                    {s.message}
                    <Link href={toast[0]} className="linky">
                        {toast[1]}
                    </Link>
                    <button aria-label="Dismiss" onClick={() => s.notify("")}>
                        <X size={17} />
                    </button>
                </div>
            )}
        </>
    );
}
