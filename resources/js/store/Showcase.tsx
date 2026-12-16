import { Link, router } from "@inertiajs/react";
import {
    ArrowUpRight,
    ArrowRight,
    Check,
    Heart,
    ShoppingBag,
    GitCompareArrows,
    Package,
    ChevronLeft,
    ChevronRight,
} from "lucide-react";
import { useState, type PointerEvent } from "react";
import { etb, useShop } from "../shared";
import { pageOf, pretty, categoryOf, options, type Product, type Store } from "./model";

function tilt(e: PointerEvent<HTMLElement>) {
    if (e.pointerType !== "mouse" || window.matchMedia("(prefers-reduced-motion: reduce)").matches)
        return;
    const el = e.currentTarget,
        rect = el.getBoundingClientRect();
    const x = (e.clientX - rect.left) / rect.width - 0.5,
        y = (e.clientY - rect.top) / rect.height - 0.5;
    el.style.setProperty("--ry", x * 12 + "deg");
    el.style.setProperty("--rx", -y * 9 + "deg");
    el.style.setProperty("--light", 50 + x * 75 + "%");
}
function reset(e: PointerEvent<HTMLElement>) {
    for (const prop of ["--ry", "--rx", "--light"]) e.currentTarget.style.removeProperty(prop);
}
export function ItemArt({
    src,
    alt = "",
    priority = false,
    tone = "",
}: {
    src: string;
    alt?: string;
    priority?: boolean;
    tone?: string;
}) {
    const [failed, fail] = useState("");
    if (!src || failed === src) return <Package className="placeholder" aria-label={alt} />;
    return (
        <img
            className={"item-art " + (src.endsWith("#headphones") ? tone.toLowerCase() : "")}
            alt={alt}
            src={src}
            loading={priority ? "eager" : "lazy"}
            decoding="async"
            fetchPriority={priority ? "high" : "auto"}
            onError={() => fail(src)}
            draggable={false}
        />
    );
}
export function Stage({
    src,
    alt = "",
    tone = "",
    priority = false,
}: {
    src: string;
    alt?: string;
    tone?: string;
    priority?: boolean;
}) {
    return (
        <div className="stage">
            <div className="plinth" />
            <ItemArt src={src} alt={alt} tone={tone} priority={priority} />
        </div>
    );
}
export function Favorite({ p, s }: { p: Product; s: Store }) {
    const favorite = s.saved.includes(p.id);
    return (
        <button
            className="save"
            aria-label={(favorite ? "Unsave " : "Save ") + p.name}
            aria-pressed={favorite}
            onClick={() => s.toggle(p)}
        >
            <Heart fill={favorite ? "currentColor" : "none"} />
        </button>
    );
}
export function Card({ p, s, compare = false }: { p: Product; s: Store; compare?: boolean }) {
    const v = options(p, s.branch),
        chosen = s.comparison.includes(p.id),
        available = v.stock[s.branch] > 0;
    return (
        <div className="card-frame">
            <article className="product-card" onPointerMove={tilt} onPointerLeave={reset}>
                <Favorite p={p} s={s} />
                <Link className="card-info" href={pageOf(p, v)}>
                    <Stage src={p.image} alt={p.name} />
                    <h3>{p.name}</h3>
                    <span>{v.size}</span>
                </Link>
                <div className="price-line">
                    <strong>{etb(v.price)}</strong>
                    <button
                        className="bag-btn"
                        aria-label={
                            available ? "Add " + p.name + " to bag" : "View availability for " + p.name
                        }
                        title={available ? "Add " + v.size : "Check other branches"}
                        onClick={() => (available ? s.adjust(v, 1) : router.visit(pageOf(p)))}
                    >
                        {available ? <ShoppingBag /> : <ArrowUpRight />}
                    </button>
                </div>
                {!available && <small className="stock-warning">Unavailable here</small>}
            </article>
            {compare && (
                <button className="compare-btn" aria-pressed={chosen} onClick={() => s.toggle(p, true)}>
                    {chosen ? <Check /> : <GitCompareArrows />}
                    {chosen ? "Selected" : "Compare"}
                </button>
            )}
        </div>
    );
}
export function Row({
    products,
    s,
    compare = false,
}: {
    products: Product[];
    s: Store;
    compare?: boolean;
}) {
    return (
        <div className="product-grid">
            {products.map((p) => (
                <Card key={p.id} p={p} s={s} compare={compare} />
            ))}
        </div>
    );
}

type Slide = { slug: string; headline: string; subtitle: string };
export function Hero({ products, s }: { products: Product[]; s: Store }) {
    const { brand } = useShop();
    const slides = (brand.slides as Slide[]).filter((sl) => products.some((p) => p.slug === sl.slug));
    const [slide, jump] = useState(0),
        [option, choose] = useState<number>();
    const count = slides.length || 1,
        index = slide % count,
        current = slides[index];
    const p = products.find((p) => p.slug === current?.slug) || products[0];
    if (!p)
        return (
            <section className="page stack">
                <h1>{brand.name}</h1>
                <p>{brand.about}</p>
                <Link className="btn" href="/stores">
                    Find a branch
                </Link>
            </section>
        );
    const v = p.variants.find((v) => v.id === option) || options(p, s.branch);
    const headline = (current?.headline || p.name).replace(/\.$/, "");
    const change = (n: number) => {
        jump((n + count) % count);
        choose(undefined);
    };
    const colors: Record<string, string> = {
        Titanium: "linear-gradient(128deg,#403b37,#eee 42%,#888 70%,white)",
        Graphite: "linear-gradient(140deg,#6c6b6b,#0b0b0b)",
        Orange: "linear-gradient(145deg,#ffb058,#f65a00)",
    };
    const swatches = p.variants.every((v) => !!colors[v.size]);
    return (
        <section
            aria-label="Featured models"
            aria-roledescription="carousel"
            className="hero"
            onKeyDown={(e) => {
                if (e.key === "ArrowLeft") change(index - 1);
                if (e.key === "ArrowRight") change(index + 1);
            }}
        >
            <div className="hero-scene" key={p.slug} onPointerMove={tilt} onPointerLeave={reset}>
                <div className="waves" />
                <div className="beam" />
                <div className="reflection" />
                <Link className="hero-device" href={pageOf(p, v)} aria-label={"View " + p.name}>
                    <ItemArt src={p.image} priority tone={v.size} />
                </Link>
            </div>
            <div className="hero-copy" key={"copy" + index} aria-live="polite">
                <div className="hero-label">
                    {p.name} <span>/</span>{" "}
                    {p.slug === "aero-h1" ? "Wireless headphones" : pretty(p.category)}
                </div>
                <h1 className={headline.length > 22 ? "long" : ""}>
                    {headline}
                    <em>.</em>
                </h1>
                <p>{current?.subtitle || v.size}</p>
                <div className="purchase">
                    <Link href={pageOf(p, v)} className="btn">
                        {p.name.length > 20 ? "Shop now" : "Shop " + p.name}
                        <ArrowUpRight />
                    </Link>
                    <strong>{etb(v.price)}</strong>
                </div>
            </div>
            <div className="hero-base">
                <div className="switcher">
                    <button
                        onClick={() => change(index - 1)}
                        aria-label="Previous model"
                        disabled={count === 1}
                    >
                        <ChevronLeft size={17} />
                    </button>
                    <span>
                        {String(index + 1).padStart(2, "0")} / {String(count).padStart(2, "0")}
                    </span>
                    {slides.map((sl, i) => (
                        <button
                            key={i}
                            className="dash"
                            aria-pressed={i === index}
                            onClick={() => change(i)}
                            aria-label={sl.headline}
                        />
                    ))}
                    <button
                        onClick={() => change(index + 1)}
                        aria-label="Next model"
                        disabled={count === 1}
                    >
                        <ChevronRight size={17} />
                    </button>
                </div>
                {swatches ? (
                    <div className="swatches">
                        {p.variants.map((o) => (
                            <button
                                key={o.id}
                                aria-label={o.size}
                                aria-pressed={o.id === v.id}
                                onClick={() => choose(o.id)}
                                style={{ background: colors[o.size] }}
                            />
                        ))}
                        <span>{v.size}</span>
                    </div>
                ) : (
                    <select
                        className="hero-select"
                        aria-label="Featured configuration"
                        onChange={(e) => choose(+e.target.value)}
                        value={v.id}
                    >
                        {p.variants.map((o) => (
                            <option key={o.id} value={o.id}>
                                {o.size}
                            </option>
                        ))}
                    </select>
                )}
            </div>
        </section>
    );
}
export function Section({ title, href }: { title: string; href?: string }) {
    return (
        <div className="section-head">
            <h2>
                {title}
                <em>.</em>
            </h2>
            {href && (
                <Link href={href}>
                    View all <ArrowUpRight size={19} />
                </Link>
            )}
        </div>
    );
}
export function Categories({ products }: { products: Product[] }) {
    const names = Array.from(new Set(products.map((p) => p.category)));
    const sorted = [
        ...new Set(["phones", "laptops", "audio", "watches", "tvs", "accessories", ...names]),
    ].filter((n) => names.includes(n));
    return (
        <div className="categories">
            {sorted.map((category) => {
                const p = products.find((p) => p.category === category)!;
                return (
                    <Link
                        href={categoryOf(category)}
                        key={category}
                        onPointerMove={tilt}
                        onPointerLeave={reset}
                    >
                        <Stage
                            src={
                                p.image === "/tech/studio.svg#phone"
                                    ? "/tech/studio.svg#orange-phone"
                                    : p.image
                            }
                        />
                        {pretty(category)}
                    </Link>
                );
            })}
        </div>
    );
}
export function Empty({
    title,
    detail,
    href = "/collection",
    action = "Shop all products",
}: {
    title: string;
    detail: string;
    href?: string;
    action?: string;
}) {
    return (
        <section className="panel empty-box stack">
            <Package size={43} />
            <h2>{title}</h2>
            <p>{detail}</p>
            <Link className="btn" href={href}>
                {action} <ArrowRight size={17} />
            </Link>
        </section>
    );
}
