import TestEmail from "../TestEmail";
import { Head, Link, router, usePage } from "@inertiajs/react";
import { useEffect, useRef, useState, type FormEvent } from "react";
import {
    Check,
    UploadCloud,
    History,
    Monitor,
    Smartphone,
    Printer,
    Mail,
    Globe2,
    Search,
    Store,
    GalleryHorizontal,
    ShoppingBag,
    ArrowUpRight,
    Undo2,
} from "lucide-react";
import { useShop } from "../shared";
import "../../css/settings.css";

type Slide = { slug: string; headline: string; subtitle: string };
type Version = {
    id: number;
    data: Record<string, any>;
    published_at: string | null;
    created_at: string;
    author: string;
    base_version: number;
    reason?: string;
};
type Props = {
    versions: { data: Version[]; next_page_url?: string; prev_page_url?: string };
    products: { slug: string; name: string; image: string | null }[];
    countries: string[];
    currencies: string[];
    timezones: string[];
    currencyLocked: boolean;
    revision: number;
};
const countryNames = new Intl.DisplayNames(["en"], { type: "region" });
const regions = [
    ["Ethiopia", "ET", "ETB", "Africa/Addis_Ababa", "Street, neighborhood, city and nearest landmark"],
    ["United Kingdom", "GB", "GBP", "Europe/London", "Address, town or city, postcode"],
    ["United Arab Emirates", "AE", "AED", "Asia/Dubai", "Building, street, district, emirate"],
    ["United States", "US", "USD", "America/New_York", "Street, city, state, ZIP code"],
    ["Germany", "DE", "EUR", "Europe/Berlin", "Street and house number, postal code, city"],
];
const tabs = [
    ["Identity", Store, "name logo icon color email phone social announcement"],
    ["Region", Globe2, "preset country money currency tax address time zone"],
    ["Home", GalleryHorizontal, "product slides promotion hero headlines"],
    ["Orders", ShoppingBag, "policy policies returns payment pickup delivery receipt"],
    ["Discovery", Search, "SEO search title description about sitemap"],
    ["History", History, "revision restore publish versions"],
] as const;
const previews = [
    ["Desktop", Monitor],
    ["Mobile", Smartphone],
    ["Email", Mail],
    ["Receipt", Printer],
] as const;
const friendly = (key: string) => key.replaceAll("_", " ");
const printable = (value: unknown) =>
    Array.isArray(value)
        ? value.map((s: Slide) => s.slug + " • " + s.headline + " • " + s.subtitle).join(" / ")
        : String(value ?? "—");

export default function Settings({
    versions,
    products,
    countries,
    currencies,
    timezones,
    currencyLocked,
    revision,
}: Props) {
    const { brand, can } = useShop();
    const { errors } = usePage().props;
    const [live, preview] = useState(brand);
    const [active, tab] = useState(0);
    const [search, setSearch] = useState("");
    const [mode, display] = useState("Desktop");
    const [draft, select] = useState<Version | null>(null);
    const [busy, setBusy] = useState(false);
    const [dirty, touch] = useState(false);
    const [reason, explain] = useState("");
    const [slider, focusSlide] = useState(0);
    const [generation, restart] = useState(0);
    const [base, setBase] = useState(revision);
    const uploads = useRef<Record<string, File>>({});
    const blobUrls = useRef<Record<string, string>>({});
    const initial = draft?.data ?? brand;
    const business = can("business.edit");
    const policies = can("policies.edit");
    const slides = live.slides as Slide[];
    const shown = slides[slider] ?? slides[0];
    const hero = products.find((p) => p.slug === shown?.slug);
    const changed = Object.keys(brand).filter((k) => printable(live[k]) !== printable(brand[k]));
    const match = tabs
        .map(([label, , terms], index) => ({ label, terms, index }))
        .filter(({ label, terms }) =>
            (label + " " + terms).toLowerCase().includes(search.toLowerCase().trim()),
        );
    const discard = () => !dirty || confirm("Discard unsaved changes?");
    useEffect(
        () => () => {
            Object.values(blobUrls.current).forEach((url) => URL.revokeObjectURL(url));
        },
        [],
    );
    useEffect(() => {
        if (!dirty || busy) return;
        const guard = (e: BeforeUnloadEvent) => {
            e.preventDefault();
            e.returnValue = true;
        };
        window.addEventListener("beforeunload", guard);
        const stop = router.on("before", (event) => {
            if (
                event.detail.visit.url.pathname === "/desk/settings" &&
                event.detail.visit.method === "post"
            )
                return;
            if (!confirm("Discard unsaved changes?")) event.preventDefault();
        });
        return () => {
            window.removeEventListener("beforeunload", guard);
            stop();
        };
    }, [dirty, busy]);

    function load(version: Version | null, force = false) {
        if (!force && !discard()) return;
        for (const url of Object.values(blobUrls.current)) URL.revokeObjectURL(url);
        blobUrls.current = {};
        uploads.current = {};
        restart((n) => n + 1);
        select(version);
        preview(version?.data ?? brand);
        focusSlide(0);
        setBase(revision);
        setSearch("");
        explain("");
        touch(false);
        tab(0);
        window.scrollTo({ top: 0 });
    }
    function update(changes: Record<string, unknown>) {
        preview((current) => ({ ...current, ...changes }));
        touch(true);
    }
    function file(key: string, next?: File) {
        const previous = blobUrls.current[key];
        if (previous) URL.revokeObjectURL(previous);
        delete uploads.current[key];
        delete blobUrls.current[key];
        if (next) {
            uploads.current[key] = next;
            blobUrls.current[key] = URL.createObjectURL(next);
        }
        update({ [key]: blobUrls.current[key] ?? null });
    }
    function save(e: FormEvent<HTMLFormElement>) {
        e.preventDefault();
        if (busy) return;
        const form = new FormData();
        for (const [key, val] of Object.entries(live)) {
            if (["logo", "icon", "slides"].includes(key)) continue;
            form.set(key, String(val ?? ""));
        }
        slides.forEach((slide, i) =>
            Object.entries(slide).forEach(([key, val]) => form.set(`slides[${i}][${key}]`, val)),
        );
        for (const key of ["logo", "icon"]) {
            if (uploads.current[key]) form.set(key + "_upload", uploads.current[key]);
            if (!live[key] && initial[key]) form.set("remove_" + key, "1");
        }
        if (draft) form.set("source", String(draft.id));
        form.set("base_version", String(base));
        form.set("reason", reason);
        setBusy(true);
        router.post("/desk/settings", form, {
            preserveScroll: true,
            onSuccess: (page) =>
                load(
                    (page.props.versions as Props["versions"]).data.find(
                        (v) => v.id === page.props.savedDraft,
                    ) ?? null,
                    true,
                ),
            onFinish: () => setBusy(false),
            onError: (errors) => {
                const key = Object.keys(errors)[0]?.split(".")[0];
                const group = [
                    [
                        "name",
                        "accent",
                        "email",
                        "phone",
                        "social",
                        "notice",
                        "logo_upload",
                        "icon_upload",
                    ],
                    ["country", "currency", "timezone", "address_format", "tax_id"],
                    ["slides"],
                    ["policies", "delivery", "pickup", "footer", "hold_minutes"],
                    ["about", "seo_title", "seo_description"],
                ].findIndex((fields) => fields.includes(key));
                if (group >= 0) tab(group);
                window.scrollTo({ top: 0 });
            },
        });
    }
    function publish(version: Version) {
        const switchCurrency = version.data.currency !== brand.currency;
        if (
            busy ||
            dirty ||
            !confirm(
                (version.published_at ? "Restore" : "Publish") +
                    " revision #" +
                    version.id +
                    " across all branches?",
            )
        )
            return;
        if (
            switchCurrency &&
            !confirm(
                "Changing the currency keeps all numeric prices and fees unchanged. Have you checked every amount and payment account for " +
                    version.data.currency +
                    "?",
            )
        )
            return;
        setBusy(true);
        router.post(
            "/desk/settings/" + version.id + "/publish",
            { base_version: base, confirm_currency: switchCurrency },
            { preserveState: false, onFinish: () => setBusy(false) },
        );
    }

    function field(key: string, label: string, type = "text", maxLength = 180, readOnly = false) {
        const props = {
            name: key,
            value: live[key] ?? "",
            readOnly,
            maxLength,
            "aria-invalid": !!errors[key],
            onChange: (e: React.ChangeEvent<HTMLInputElement | HTMLTextAreaElement>) =>
                update({ [key]: e.target.value }),
        };
        return (
            <label>
                {label}
                {type === "textarea" ? (
                    <textarea {...props} rows={4} />
                ) : (
                    <input type={type} {...props} />
                )}
                {errors[key] && <small role="alert">{errors[key]}</small>}
            </label>
        );
    }
    function changeSlide(index: number, changes: Partial<Slide>) {
        focusSlide(index);
        update({ slides: slides.map((s, i) => (i === index ? { ...s, ...changes } : s)) });
    }
    const canPublish =
        draft &&
        draft.id !== revision &&
        can("business.publish") &&
        (!draft.published_at || can("business.restore"));
    return (
        <main className="page stack shop-settings">
            <Head title="Shop settings" />
            <header className="page-head">
                <div>
                    <span className="eyebrow">
                        All branches · {revision ? "Live #" + revision : "Shop defaults"}
                    </span>
                    <h1>Shop settings</h1>
                </div>
                <button className="btn secondary" onClick={() => load(null)} disabled={busy}>
                    <Undo2 size={16} /> Load live settings
                </button>
            </header>
            <TestEmail />
            <nav className="shop-sections row" aria-label="Configuration sections">
                <label>
                    <Search size={16} />
                    <input
                        aria-label="Search settings"
                        placeholder="Find a setting"
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                    />
                </label>
                {match.map(({ label, index }) => {
                    const Icon = tabs[index][1];
                    return (
                        <button
                            key={label}
                            className="btn sm secondary"
                            aria-pressed={active === index}
                            onClick={() => {
                                tab(index);
                                setSearch("");
                            }}
                        >
                            <Icon size={16} />
                            {label}
                        </button>
                    );
                })}
                {!match.length && <small className="muted">No matching section.</small>}
            </nav>
            <div className="settings-body">
                {active === 5 ? (
                    <section className="panel stack">
                        <h2>Revision history</h2>
                        {!versions.data.length && (
                            <p className="muted">
                                Your drafts and published versions will appear here.
                            </p>
                        )}
                        {versions.data.map((v) => (
                            <article key={v.id} className="noteline stack">
                                <div className="between">
                                    <b>
                                        #{v.id} · {v.data.name}
                                    </b>
                                    <span className="badge">
                                        {v.id === revision
                                            ? "Live"
                                            : v.published_at
                                              ? "Published"
                                              : "Draft"}
                                    </span>
                                </div>
                                <small className="muted">
                                    {v.author} ·{" "}
                                    {new Date(v.created_at.replace(" ", "T") + "Z").toLocaleString(
                                        "en-GB",
                                        { timeZone: brand.timezone },
                                    )}{" "}
                                    {brand.timezone}
                                </small>
                                {v.reason && <p>{v.reason}</p>}
                                <div className="row">
                                    <button
                                        className="btn secondary sm"
                                        disabled={busy}
                                        onClick={() => load(v)}
                                    >
                                        Review changes <ArrowUpRight size={16} />
                                    </button>
                                </div>
                            </article>
                        ))}
                        <div className="between">
                            {versions.prev_page_url && (
                                <Link
                                    preserveState
                                    className="btn sm secondary"
                                    href={versions.prev_page_url}
                                >
                                    Newer
                                </Link>
                            )}
                            {versions.next_page_url && (
                                <Link
                                    preserveState
                                    className="btn sm secondary"
                                    href={versions.next_page_url}
                                >
                                    Older
                                </Link>
                            )}
                        </div>
                    </section>
                ) : (
                    <form className="stack" noValidate onSubmit={save} key={generation}>
                        <section className="panel stack">
                            {active === 0 && (
                                <>
                                    <h2>Shop identity</h2>
                                    <div className="brand-name-row">
                                        {field("name", "Display name", "text", 40)}
                                        {field("accent", "Accent", "color")}
                                    </div>
                                    {(["logo", "icon"] as const).map((k) => (
                                        <div key={k} className="identity-assets">
                                            <label>
                                                {k === "logo" ? "Logo · 2 MB" : "Browser icon · 800 KB"}
                                                <input
                                                    type="file"
                                                    accept="image/png,image/jpeg,image/webp"
                                                    onChange={(e) => {
                                                        const next = e.target.files?.[0];
                                                        if (next) file(k, next);
                                                        e.target.value = "";
                                                    }}
                                                />
                                            </label>
                                            {live[k] && (
                                                <>
                                                    <img src={live[k]} alt={k} />
                                                    <button
                                                        type="button"
                                                        className="linky"
                                                        onClick={() => file(k)}
                                                    >
                                                        Remove
                                                    </button>
                                                </>
                                            )}
                                        </div>
                                    ))}
                                    <div className="grid2">
                                        {field("phone", "Phone", "tel", 35)}
                                        {field("email", "Contact email", "email")}
                                    </div>
                                    {field("social", "Social profile URL", "url", 255)}
                                    {field("notice", "Announcement", "text", 130)}
                                </>
                            )}
                            {active === 1 && (
                                <>
                                    <h2>Region &amp; currency</h2>
                                    <p className="muted">
                                        Start from a preset, then adjust the fields for your business.
                                    </p>
                                    <div className="row">
                                        {regions.map(
                                            ([label, country, currency, timezone, address_format]) => (
                                                <button
                                                    key={country}
                                                    type="button"
                                                    disabled={!business}
                                                    className="btn sm secondary"
                                                    onClick={() =>
                                                        update({
                                                            country,
                                                            timezone,
                                                            address_format,
                                                            currency: currencyLocked
                                                                ? brand.currency
                                                                : currency,
                                                        })
                                                    }
                                                >
                                                    {label}
                                                </button>
                                            ),
                                        )}
                                    </div>
                                    <div className="grid2">
                                        <label>
                                            Country
                                            <select
                                                value={live.country}
                                                disabled={!business}
                                                onChange={(e) => update({ country: e.target.value })}
                                            >
                                                {countries
                                                    .map((code) => ({
                                                        code,
                                                        label: countryNames.of(code) ?? code,
                                                    }))
                                                    .sort((a, b) => a.label.localeCompare(b.label))
                                                    .map(({ code, label }) => (
                                                        <option key={code} value={code}>
                                                            {label} ({code})
                                                        </option>
                                                    ))}
                                            </select>
                                        </label>
                                        <label>
                                            Currency
                                            <select
                                                value={live.currency}
                                                disabled={!business || currencyLocked}
                                                onChange={(e) => update({ currency: e.target.value })}
                                            >
                                                {currencies.map((code) => (
                                                    <option key={code}>{code}</option>
                                                ))}
                                            </select>
                                        </label>
                                    </div>
                                    <small className="muted">
                                        {currencyLocked
                                            ? "Currency is fixed because this shop has orders or cash shifts."
                                            : "Prices and fees use two decimals. Changing currency keeps the numbers unchanged. Check them before trading."}
                                    </small>
                                    <label>
                                        Time zone
                                        <select
                                            disabled={!business}
                                            value={live.timezone}
                                            onChange={(e) => update({ timezone: e.target.value })}
                                        >
                                            {timezones.map((zone) => (
                                                <option key={zone}>{zone}</option>
                                            ))}
                                        </select>
                                    </label>
                                    {field(
                                        "address_format",
                                        "Checkout address example",
                                        "text",
                                        140,
                                        !business,
                                    )}
                                    {field(
                                        "tax_id",
                                        "Tax registration number for receipts",
                                        "text",
                                        70,
                                        !business,
                                    )}
                                </>
                            )}
                            {active === 2 && (
                                <>
                                    <h2>Homepage slides</h2>
                                    <p className="muted">
                                        Select up to three published products. The storefront uses their
                                        catalogue photos and live prices.
                                    </p>
                                    {slides.map((s, i) => (
                                        <div
                                            className="noteline stack"
                                            key={i}
                                            onFocus={() => focusSlide(i)}
                                        >
                                            <div className="between">
                                                <b>Slide {i + 1}</b>
                                                {slides.length > 1 && (
                                                    <button
                                                        className="linky"
                                                        type="button"
                                                        onClick={() => {
                                                            focusSlide(0);
                                                            update({
                                                                slides: slides.filter(
                                                                    (_, j) => j !== i,
                                                                ),
                                                            });
                                                        }}
                                                    >
                                                        Remove
                                                    </button>
                                                )}
                                            </div>
                                            <label>
                                                Product
                                                <select
                                                    value={s.slug}
                                                    onChange={(e) =>
                                                        changeSlide(i, { slug: e.target.value })
                                                    }
                                                >
                                                    {!products.some((p) => p.slug === s.slug) && (
                                                        <option value={s.slug}>
                                                            {s.slug
                                                                ? s.slug + " · unavailable"
                                                                : "Select a product"}
                                                        </option>
                                                    )}
                                                    {products.map((p) => (
                                                        <option
                                                            key={p.slug}
                                                            value={p.slug}
                                                            disabled={slides.some(
                                                                (other, j) =>
                                                                    j !== i && other.slug === p.slug,
                                                            )}
                                                        >
                                                            {p.name}
                                                        </option>
                                                    ))}
                                                </select>
                                            </label>
                                            <label>
                                                Headline
                                                <input
                                                    maxLength={45}
                                                    value={s.headline}
                                                    onChange={(e) =>
                                                        changeSlide(i, { headline: e.target.value })
                                                    }
                                                />
                                            </label>
                                            <label>
                                                Supporting line
                                                <input
                                                    maxLength={90}
                                                    value={s.subtitle}
                                                    onChange={(e) =>
                                                        changeSlide(i, { subtitle: e.target.value })
                                                    }
                                                />
                                            </label>
                                        </div>
                                    ))}
                                    {slides.length < 3 && (
                                        <button
                                            type="button"
                                            className="btn secondary"
                                            onClick={() => {
                                                focusSlide(slides.length);
                                                update({
                                                    slides: [
                                                        ...slides,
                                                        { slug: "", headline: "", subtitle: "" },
                                                    ],
                                                });
                                            }}
                                        >
                                            Add slide
                                        </button>
                                    )}
                                </>
                            )}
                            {active === 3 && (
                                <>
                                    <h2>Orders &amp; service</h2>
                                    {field(
                                        "hold_minutes",
                                        "Payment window in minutes (10–1,440)",
                                        "number",
                                        4,
                                        !business,
                                    )}
                                    {field("pickup", "Pickup instructions", "textarea", 700, !policies)}
                                    {field(
                                        "delivery",
                                        "Delivery instructions",
                                        "textarea",
                                        700,
                                        !policies,
                                    )}
                                    {field(
                                        "policies",
                                        "Store policies and returns",
                                        "textarea",
                                        5000,
                                        !policies,
                                    )}
                                    {field("footer", "Receipt footer")}
                                </>
                            )}
                            {active === 4 && (
                                <>
                                    <h2>Search &amp; discovery</h2>
                                    {field("seo_title", "Page title", "text", 85)}
                                    {field("seo_description", "Search description", "textarea", 220)}
                                    {field("about", "About the store", "textarea", 2400)}
                                    <div className="identity-stats stack">
                                        <small>{location.origin}</small>
                                        <b>{live.seo_title}</b>
                                        <p>{live.seo_description}</p>
                                    </div>
                                    <a
                                        className="row"
                                        href="/sitemap.xml"
                                        target="_blank"
                                        rel="noreferrer"
                                    >
                                        View sitemap <ArrowUpRight size={16} />
                                    </a>
                                </>
                            )}
                        </section>
                        <section className="panel stack">
                            <label>
                                Revision note (optional)
                                <input
                                    value={reason}
                                    maxLength={180}
                                    placeholder="What changed?"
                                    onChange={(e) => {
                                        explain(e.target.value);
                                        touch(true);
                                    }}
                                />
                            </label>
                            <button className="btn" disabled={busy}>
                                <UploadCloud size={17} /> Save draft
                            </button>
                            <small className="muted">
                                Changes remain private until published. Open History to review any
                                revision.
                            </small>
                        </section>
                    </form>
                )}
                <aside className="stack shop-preview">
                    <section className="panel stack">
                        <div className="between">
                            <h2>Preview</h2>
                            <div className="row">
                                {previews.map(([title, Icon]) => (
                                    <button
                                        className={"btn sm " + (mode === title ? "" : "secondary")}
                                        title={title}
                                        key={title}
                                        aria-label={title}
                                        aria-pressed={mode === title}
                                        onClick={() => display(title)}
                                    >
                                        <Icon size={16} />
                                    </button>
                                ))}
                            </div>
                        </div>
                        <div
                            className="sample-shop stack"
                            data-mode={mode}
                            style={{ "--preview-color": live.accent } as React.CSSProperties}
                        >
                            <div className="row">
                                {live.logo && <img src={live.logo} alt="" height={26} />}
                                <b>{live.name}</b>
                            </div>
                            {mode === "Receipt" ? (
                                <>
                                    <strong>Sample receipt</strong>
                                    <small>
                                        {live.phone} {live.tax_id}
                                    </small>
                                    <hr />
                                    <p>{live.footer}</p>
                                </>
                            ) : mode === "Email" ? (
                                <>
                                    <strong>Your order is ready for pickup</strong>
                                    <p>{live.pickup}</p>
                                    <small>{live.email}</small>
                                </>
                            ) : (
                                <>
                                    {hero?.image && (
                                        <img className="sample-device" src={hero.image} alt="" />
                                    )}
                                    <small>{live.notice}</small>
                                    <div className="eyebrow">{hero?.name ?? shown?.slug}</div>
                                    <h3>{shown?.headline}</h3>
                                    <p>{shown?.subtitle}</p>
                                    <span>Shop now ↗</span>
                                </>
                            )}
                        </div>
                        <small className="muted">
                            {live.country} · {live.currency} · {live.timezone}
                        </small>
                        {draft && (
                            <strong>
                                #{draft.id} · {draft.author} ·{" "}
                                {draft.id === revision
                                    ? "Live"
                                    : draft.published_at
                                      ? "Published"
                                      : "Draft"}
                            </strong>
                        )}
                        {changed.length > 0 && (
                            <details className="settings-diff">
                                <summary>{changed.length} changes from live settings</summary>
                                {changed.map((k) => (
                                    <div className="noteline" key={k}>
                                        <b>{friendly(k)}</b>
                                        <p className="muted">{printable(brand[k])}</p>
                                        <p>{printable(live[k])}</p>
                                    </div>
                                ))}
                            </details>
                        )}
                        {dirty && <small role="status">Unsaved changes</small>}
                        {canPublish && (
                            <button
                                type="button"
                                className="btn"
                                disabled={busy || dirty}
                                onClick={() => publish(draft!)}
                            >
                                <Check size={17} />
                                {draft?.published_at ? "Restore" : "Publish"} revision #{draft?.id}
                            </button>
                        )}
                    </section>
                </aside>
            </div>
        </main>
    );
}
