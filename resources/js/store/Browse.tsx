import { Link, router } from "@inertiajs/react";
import { useState } from "react";
import {
    ArrowRight,
    Check,
    ChevronLeft,
    GitCompareArrows,
    ShoppingBag,
    X,
    ShieldCheck,
    MapPin,
} from "lucide-react";
import { etb, useShop } from "../shared";
import {
    type Product,
    type Props,
    type Store,
    options,
    pretty,
    match,
    pageOf,
    categoryOf,
    checkout,
} from "./model";
import { Row, Section, Stage, Favorite, Empty, ItemArt } from "./Showcase";

export function Browse({ data, s }: { data: Props; s: Store }) {
    const { products, category, query, view } = data;
    const [brand, changeBrand] = useState(""),
        [model, changeModel] = useState(""),
        [stock, onlyStock] = useState(false),
        [ceiling, limit] = useState(""),
        [sort, sortBy] = useState(view === "new" ? "new" : "featured");
    const [page, more] = useState(1);
    const { brand: shop } = useShop();
    const src = products.filter((p) =>
        view === "wishlist"
            ? s.saved.includes(p.id)
            : view === "deals"
              ? p.collection?.toLowerCase() === "deals"
              : true,
    );
    const models = products.filter(
        (p) => p.attributes.Model && products.some((a) => match(a, p.attributes.Model)),
    );
    const terms = query.toLowerCase().trim().split(/\s+/).filter(Boolean);
    const results = src
        .filter((p) => {
            const fields = [
                p.name,
                p.category,
                p.brand,
                p.color,
                p.attributes.Model,
                p.description,
                ...p.variants.flatMap((v) => [v.size, v.sku]),
                ...Object.entries(p.attributes)
                    .filter(([k]) => k !== "Compatible with")
                    .flat(),
            ]
                .join(" ")
                .toLowerCase();
            return (
                (!category || category === p.category) &&
                (!brand || p.brand === brand) &&
                (!model || match(p, model)) &&
                terms.every((w) => fields.includes(w)) &&
                p.variants.some(
                    (v) =>
                        (!stock || v.stock[s.branch] > 0) &&
                        (!ceiling || v.price <= Number(ceiling) * 100),
                )
            );
        })
        .sort((a, b) =>
            sort === "new"
                ? b.id - a.id
                : sort === "low"
                  ? a.price - b.price
                  : sort === "high"
                    ? b.price - a.price
                    : a.id - b.id,
        );
    const updateCategory = (value: string) =>
        router.get("/" + view, {
            ...(query ? { q: query } : {}),
            ...(value ? { category: value } : {}),
        });
    const title = query
        ? "Search for “" + query + "”"
        : view === "wishlist"
          ? "Wishlist"
          : view === "new"
            ? "New arrivals"
            : view === "deals"
              ? "Deals"
              : category
                ? pretty(category)
                : "All products";
    return (
        <div className="catalog-shell">
            <div className="section-head">
                <h1>
                    {title}
                    <em>.</em>
                </h1>
                <Link href="/compare">
                    <GitCompareArrows size={18} /> Compare ({s.comparison.length})
                </Link>
            </div>
            {view === "wishlist" && !src.length ? (
                <Empty
                    title="Save your favorites"
                    detail="Tap a heart to keep an item on this browser."
                />
            ) : (
                <>
                    <div className="filters">
                        <label>
                            Category
                            <select value={category} onChange={(e) => updateCategory(e.target.value)}>
                                <option value="">All categories</option>
                                {Array.from(new Set(src.map((p) => p.category))).map((c) => (
                                    <option key={c} value={c}>
                                        {pretty(c)}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <label>
                            Brand
                            <select value={brand} onChange={(e) => changeBrand(e.target.value)}>
                                <option value="">All brands</option>
                                {Array.from(new Set(src.map((p) => p.brand).filter(Boolean)))
                                    .sort()
                                    .map((c) => (
                                        <option key={c}>{c}</option>
                                    ))}
                            </select>
                        </label>
                        <label>
                            Compatible with
                            <select value={model} onChange={(e) => changeModel(e.target.value)}>
                                <option value="">Any model</option>
                                {models.map((p) => (
                                    <option key={p.id} value={p.attributes.Model}>
                                        {p.name}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <label>
                            Max price ({shop.currency})
                            <input
                                type="number"
                                min="0"
                                placeholder="Any price"
                                value={ceiling}
                                onChange={(e) => limit(e.target.value)}
                            />
                        </label>
                        <label>
                            Sort by
                            <select value={sort} onChange={(e) => sortBy(e.target.value)}>
                                <option value="featured">Featured</option>
                                <option value="new">Newest first</option>
                                <option value="low">Lowest price</option>
                                <option value="high">Highest price</option>
                            </select>
                        </label>
                    </div>
                    <div className="between count-line">
                        <span>
                            {results.length} {results.length === 1 ? "product" : "products"}
                        </span>
                        <label>
                            <input
                                type="checkbox"
                                checked={stock}
                                onChange={(e) => onlyStock(e.target.checked)}
                            />{" "}
                            In stock in {s.location.name}
                        </label>
                        <button
                            className="linky"
                            onClick={() => {
                                limit("");
                                changeBrand("");
                                onlyStock(false);
                                changeModel("");
                                sortBy("featured");
                                router.visit("/" + view);
                            }}
                        >
                            Clear filters
                        </button>
                    </div>
                    {results.length ? (
                        <Row products={results.slice(0, page * 12)} s={s} compare />
                    ) : (
                        <Empty
                            title="No matching products"
                            detail="Try a different category, model or price."
                        />
                    )}
                    {results.length > page * 12 && (
                        <button className="btn secondary load-more" onClick={() => more(page + 1)}>
                            Show more products
                        </button>
                    )}
                </>
            )}
            {!!s.comparison.length && (
                <div className="comparison-bar">
                    <span>{s.comparison.length} of 4 selected</span>
                    <Link href="/compare" className="btn sm">
                        Compare <ArrowRight size={17} />
                    </Link>
                </div>
            )}
        </div>
    );
}
export function Detail({ data, s, p }: { data: Props; s: Store; p: Product }) {
    const { brand, user, can } = useShop();
    const [which, select] = useState(
            Number(new URLSearchParams(window.location.search).get("variant")),
        ),
        [photo, choose] = useState(0);
    const v = p.variants.find((v) => v.id === which) || options(p, s.branch);
    const media = Array.from(new Set([p.image, ...p.gallery.map((g) => g.url)].filter(Boolean)));
    const compatibles = data.products.filter(
        (a) => a.id !== p.id && (match(a, p.attributes.Model) || match(p, a.attributes.Model)),
    );
    const similar = data.products.filter(
        (a) => a.category === p.category && a.id !== p.id && !compatibles.includes(a),
    );
    const qty = v.stock[s.branch] || 0;
    return (
        <div className="catalog-shell">
            <Link className="row back-link" href={categoryOf(p.category)}>
                <ChevronLeft size={16} />
                {pretty(p.category)}
            </Link>
            <section className="detail">
                <div className="gallery">
                    <Favorite p={p} s={s} />
                    <Stage
                        src={media[photo]}
                        alt={p.gallery.find((g) => g.url === media[photo])?.alt || p.name}
                        priority
                        tone={v.size}
                    />
                    {media.length > 1 && (
                        <div className="row gallery-picker">
                            {media.map((src, i) => (
                                <button
                                    key={src}
                                    aria-pressed={i === photo}
                                    onClick={() => choose(i)}
                                    aria-label={"Image " + (i + 1)}
                                >
                                    <ItemArt src={src} />
                                </button>
                            ))}
                        </div>
                    )}
                </div>
                <div className="stack product-copy">
                    <span className="eyebrow">
                        {p.brand} / {p.attributes.Model || v.sku}
                    </span>
                    <h1>
                        {p.name}
                        <em>.</em>
                    </h1>
                    <strong className="detail-price">{etb(v.price)}</strong>
                    <p>{p.description}</p>
                    <div className="row options">
                        {p.variants.map((a) => (
                            <button
                                key={a.id}
                                aria-pressed={a.id === v.id}
                                onClick={() => {
                                    select(a.id);
                                    choose(0);
                                }}
                            >
                                {a.size}
                            </button>
                        ))}
                    </div>
                    <div className="row">
                        <MapPin size={18} />
                        <strong>
                            {qty ? (qty < 3 ? "Only " + qty + " left" : "In stock") : "Unavailable"} in{" "}
                            {s.location.name}
                        </strong>
                    </div>
                    <div className="row buy-options">
                        <button className="btn" onClick={() => s.adjust(v, 1)} disabled={!qty}>
                            <ShoppingBag size={19} /> Add to bag
                        </button>
                        {!!qty &&
                            (user && user.kind !== "customer" ? (
                                can("orders.counter_sale") && (
                                    <Link className="btn secondary" href="/desk/counter">
                                        Counter sale <ArrowRight size={18} />
                                    </Link>
                                )
                            ) : (
                                <Link
                                    className="btn secondary"
                                    href={checkout([{ id: v.id, qty: 1 }], s.branch, true)}
                                >
                                    Buy now <ArrowRight size={18} />
                                </Link>
                            ))}
                    </div>
                    <button
                        className="row compare-btn"
                        aria-pressed={s.comparison.includes(p.id)}
                        onClick={() => s.toggle(p, true)}
                    >
                        <GitCompareArrows size={18} />
                        {s.comparison.includes(p.id) ? "Remove from comparison" : "Add to comparison"}
                    </button>
                    {!!p.warranty_months && (
                        <Link href="/support" className="row">
                            <ShieldCheck size={20} />
                            {p.warranty_months} months of warranty coverage
                        </Link>
                    )}
                    <details>
                        <summary>Availability at other branches</summary>
                        {data.locations.map((b) => (
                            <div key={b.id} className="between noteline">
                                <span>
                                    {b.name} · {v.stock[b.id] || 0} in stock
                                </span>
                                {s.branch === b.id ? (
                                    <Check size={18} />
                                ) : (
                                    <button
                                        className="linky"
                                        onClick={() =>
                                            router.post(
                                                "/location",
                                                { id: b.id },
                                                { preserveScroll: true },
                                            )
                                        }
                                    >
                                        Select branch
                                    </button>
                                )}
                            </div>
                        ))}
                    </details>
                    <details>
                        <summary>Pickup, delivery and returns</summary>
                        <p>{brand.pickup}</p>
                        <p>{brand.delivery}</p>
                        <p>{brand.policies}</p>
                    </details>
                </div>
            </section>
            <Section title="Specifications" />
            <dl className="spec-sheet panel">
                {Object.entries({
                    ...p.attributes,
                    Configuration: v.size,
                    SKU: v.sku,
                    Color: p.image?.endsWith("#headphones") ? v.size : p.color,
                    "In the box": p.included,
                    Materials: p.material,
                    Care: p.care,
                })
                    .filter(([, val]) => !!val)
                    .map(([k, val]) => (
                        <div key={k}>
                            <dt>{k}</dt>
                            <dd>{val}</dd>
                        </div>
                    ))}
            </dl>
            {!!compatibles.length && (
                <>
                    <Section title="Compatible products" />
                    <Row products={compatibles.slice(0, 4)} s={s} />
                </>
            )}
            {!!similar.length && (
                <>
                    <Section title="Similar models" href={categoryOf(p.category)} />
                    <Row products={similar.slice(0, 4)} s={s} compare />
                </>
            )}
        </div>
    );
}
export function Compare({ products, s }: { products: Product[]; s: Store }) {
    const chosen = s.comparison
        .map((id) => products.find((p) => p.id === id))
        .filter((p): p is Product => !!p);
    const [diff, differences] = useState(false),
        [configs, choose] = useState<Record<number, number>>({});
    const selected = (p: Product) =>
        p.variants.find((v) => v.id === configs[p.id]) || options(p, s.branch);
    const attributes = chosen.map(
        (p) =>
            ({
                Brand: p.brand,
                ...p.attributes,
                Configuration: selected(p).size,
                Warranty: p.warranty_months ? p.warranty_months + " months" : "—",
                "In stock": (selected(p).stock[s.branch] || 0) > 0 ? "Yes" : "No",
                "In the box": p.included,
            }) as Record<string, string>,
    );
    const keys = Array.from(new Set(attributes.flatMap((a) => Object.keys(a)))).filter(
        (k) => !diff || chosen.length <= 1 || new Set(attributes.map((a) => a[k])).size > 1,
    );
    return (
        <div className="catalog-shell">
            <div className="section-head">
                <h1>
                    Compare models<em>.</em>
                </h1>
                <Link href="/collection">
                    Shop all <ArrowRight size={18} />
                </Link>
            </div>
            <div className="between panel">
                {chosen.length < 4 ? (
                    <label>
                        Add a model
                        <select
                            value=""
                            onChange={(e) => {
                                const p = products.find((p) => p.id === +e.target.value);
                                if (p) s.toggle(p, true);
                            }}
                        >
                            <option value="">Select a product</option>
                            {products
                                .filter((p) => !chosen.includes(p))
                                .sort(
                                    (a, b) =>
                                        Number(b.category === chosen[0]?.category) -
                                        Number(a.category === chosen[0]?.category),
                                )
                                .map((p) => (
                                    <option key={p.id} value={p.id}>
                                        {p.name}
                                    </option>
                                ))}
                        </select>
                    </label>
                ) : (
                    <span>4 of 4 models</span>
                )}
                <label>
                    <input
                        type="checkbox"
                        checked={diff}
                        onChange={(e) => differences(e.target.checked)}
                    />
                    Show differences only
                </label>
            </div>
            {!chosen.length ? (
                <>
                    <Section title="Start with a product" />
                    <Row products={products.slice(0, 4)} s={s} compare />
                </>
            ) : (
                <div className="table-wrap comparison">
                    <table>
                        <thead>
                            <tr>
                                <th>{s.location.name}</th>
                                {chosen.map((p) => (
                                    <th scope="col" key={p.id}>
                                        <button
                                            className="icn"
                                            aria-label={"Remove " + p.name}
                                            onClick={() => s.toggle(p, true)}
                                        >
                                            <X />
                                        </button>
                                        <Link href={pageOf(p, selected(p))}>
                                            <Stage src={p.image} alt="" />
                                            <h3>{p.name}</h3>
                                        </Link>
                                        <select
                                            value={selected(p).id}
                                            aria-label={p.name + " option"}
                                            onChange={(e) =>
                                                choose({ ...configs, [p.id]: +e.target.value })
                                            }
                                        >
                                            {p.variants.map((v) => (
                                                <option key={v.id} value={v.id}>
                                                    {v.size}
                                                </option>
                                            ))}
                                        </select>
                                        <div className="between">
                                            <b>{etb(selected(p).price)}</b>
                                            <button
                                                className="bag-btn"
                                                disabled={!selected(p).stock[s.branch]}
                                                onClick={() => s.adjust(selected(p), 1)}
                                                aria-label={"Add " + p.name}
                                            >
                                                <ShoppingBag />
                                            </button>
                                        </div>
                                    </th>
                                ))}
                            </tr>
                        </thead>
                        <tbody>
                            {keys.map((k) => (
                                <tr key={k}>
                                    <th scope="row">{k}</th>
                                    {attributes.map((a, i) => (
                                        <td key={chosen[i].id}>{a[k] || "—"}</td>
                                    ))}
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}
        </div>
    );
}
