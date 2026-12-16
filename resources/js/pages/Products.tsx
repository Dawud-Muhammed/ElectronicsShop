import { FormEvent, useEffect, useRef, useState } from "react";
import { router, Link, usePage } from "@inertiajs/react";
import {
    Plus,
    ArrowLeft,
    Upload,
    ArrowUp,
    ArrowDown,
    Search,
    Cpu,
    Trash2,
    ExternalLink,
    PencilLine,
    ShieldCheck,
    Tag,
} from "lucide-react";
import { etb, useShop } from "../shared";
import "./merch.css";

type Option = { id: number; kind: string; name: string; active: boolean };
type Item = {
    id: number;
    category: string;
    slug: string;
    name: string;
    price: number;
    serialized: boolean;
    warranty_months: number;
    image: string | null;
    status: string;
    description: string;
    attributes: Record<string, string>;
    updated_at: string;
    media: Asset[];
    variants: Array<Record<string, any>>;
} & Record<string, any>;
type Asset = { url: string; id?: number; alt: string; photo?: File };
type Props = { products: Item[]; terms: Option[] };
const baseAttrs = ["color", "brand", "collection"];
const categoryNames = ["phones", "laptops", "audio", "watches", "tvs", "accessories"];
const reserved = ["Model", "Compatible with"];
const slugify = (s: string) =>
    s
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, "-")
        .replace(/^-+|-+$/g, "");
const submit = (e: FormEvent<HTMLFormElement>) => {
    e.preventDefault();
    return Object.fromEntries(new FormData(e.currentTarget)) as Record<string, string>;
};
function Gallery({ item }: { item: Item }) {
    const [photos, set] = useState(item.media);
    const previews = useRef(new Set<string>());
    useEffect(() => {
        const urls = previews.current;
        return () => {
            urls.forEach((url) => URL.revokeObjectURL(url));
            urls.clear();
        };
    }, []);
    function fileUrl(photo: File) {
        const url = URL.createObjectURL(photo);
        previews.current.add(url);
        return url;
    }
    function releasePreview(asset: Asset) {
        if (previews.current.delete(asset.url)) URL.revokeObjectURL(asset.url);
    }
    const [uploadError, warn] = useState("");
    const [crop, preview] = useState(false);
    const [progress, track] = useState<number | null>(null);
    function add(files: FileList | null) {
        if (!files) return;
        if (files.length + photos.length > 12)
            return warn("Keep up to 12 images. Remove a photo before adding more.");
        warn("");
        set(
            [
                ...photos,
                ...Array.from(files).map((photo) => ({
                    url: fileUrl(photo),
                    photo,
                    alt: item.name,
                })),
            ].slice(0, 12),
        );
    }
    function move(i: number, d: number) {
        const a = photos.slice();
        [a[i], a[i + d]] = [a[i + d], a[i]];
        set(a);
    }
    function edit(i: number, data: Partial<Asset>) {
        if (data.photo) releasePreview(photos[i]);
        set(photos.map((p, j) => (i === j ? { ...p, ...data } : p)));
    }
    function save() {
        router.post(
            "/desk/products/" + item.id + "/media",
            {
                updated_at: item.updated_at,
                gallery: photos.map(({ id, photo, alt }) => ({
                    id: id ?? null,
                    photo: photo ?? null,
                    alt,
                })),
            },
            {
                forceFormData: true,
                preserveScroll: true,
                onStart: () => track(0),
                onProgress: (p) => track(p?.percentage ?? 0),
                onFinish: () => track(null),
                onError: (errors) => warn(String(Object.values(errors)[0] || "Check your images.")),
            },
        );
    }
    return (
        <section className="panel stack">
            <h2>Product photographs</h2>
            <label
                className="merch-upload"
                onDragOver={(e) => e.preventDefault()}
                onDrop={(e) => {
                    e.preventDefault();
                    add(e.dataTransfer.files);
                }}
            >
                <Upload size={20} /> Drop up to 12 images here, or choose files
                <input
                    type="file"
                    accept="image/jpeg,image/png,image/webp"
                    multiple
                    onChange={(e) => {
                        add(e.target.files);
                        e.target.value = "";
                    }}
                />
                <span className="muted">JPEG, PNG or WebP · 180–6000 px · 8 MB each</span>
            </label>
            {uploadError && (
                <span className="merch-alert" role="alert">
                    {uploadError}
                </span>
            )}
            {photos.length > 0 && (
                <details>
                    <summary>Preview cover</summary>
                    <img
                        src={photos[0].url}
                        className="merch-cover"
                        style={{ objectFit: crop ? "cover" : "contain" }}
                        alt={photos[0].alt}
                    />
                    <label className="row">
                        <input
                            type="checkbox"
                            checked={crop}
                            onChange={(e) => preview(e.target.checked)}
                        />{" "}
                        Preview cropped card
                    </label>
                </details>
            )}
            {photos.map((p, i) => (
                <div key={p.url + i} className="row">
                    <img alt={p.alt} src={p.url} className="merch-small" />
                    <label style={{ flex: "1 1 175px" }}>
                        {i ? "Gallery " + (i + 1) : "Cover"} · alternative text
                        <input value={p.alt} onChange={(e) => edit(i, { alt: e.target.value })} />
                    </label>
                    <div className="row">
                        <button
                            className="btn secondary sm"
                            disabled={!i}
                            aria-label="Move earlier"
                            onClick={() => move(i, -1)}
                        >
                            <ArrowUp size={16} />
                        </button>
                        <button
                            className="btn secondary sm"
                            disabled={i === photos.length - 1}
                            aria-label="Move later"
                            onClick={() => move(i, 1)}
                        >
                            <ArrowDown size={16} />
                        </button>
                        <label className="btn secondary sm">
                            Replace
                            <input
                                hidden
                                type="file"
                                accept="image/jpeg,image/png,image/webp"
                                onChange={(e) => {
                                    const photo = e.target.files?.[0];
                                    if (photo) edit(i, { photo, url: fileUrl(photo) });
                                }}
                            />
                        </label>
                        <button
                            className="btn secondary sm"
                            onClick={() => {
                                releasePreview(p);
                                set(photos.filter((q) => q !== p));
                                warn("");
                            }}
                        >
                            Remove
                        </button>
                    </div>
                </div>
            ))}
            <div className="row">
                <button className="btn" disabled={!photos.length || progress !== null} onClick={save}>
                    {progress === null ? "Save gallery" : progress + "%"}
                </button>
                <span className="muted">The first image appears in the collection.</span>
            </div>
        </section>
    );
}

function Editor({ product: p, terms, products }: Props & { product?: Item }) {
    const { can, brand } = useShop();
    const [slug, setSlug] = useState(p?.slug ?? "");
    const [manualSlug, custom] = useState(!!p);
    const [busy, setBusy] = useState(false);
    const [problem, setProblem] = useState("");
    const [link, setLink] = useState(p?.attributes["Compatible with"] || "");
    const [specs, setSpecs] = useState(
        Object.entries(p?.attributes ?? {})
            .filter(([label]) => !reserved.includes(label))
            .map(([label, value]) => ({ key: label, label, value })),
    );
    const choices = products.filter(
        (v) => v.id !== p?.id && v.status !== "archived" && v.attributes.Model,
    );
    const matches = link.split(",").map((value) => value.trim().toUpperCase());
    const categories = Array.from(
        new Set([
            ...categoryNames,
            ...products.map((v) => v.category),
            ...terms.filter((t) => t.kind === "category" && t.active).map((t) => slugify(t.name)),
        ]),
    );
    const fields = Array.from(
        new Set([
            ...products.flatMap((v) => Object.keys(v.attributes)),
            ...terms.filter((t) => t.active).map((t) => t.kind),
        ]),
    ).filter((v) => ![...baseAttrs, "category", ...reserved].includes(v));
    const [variants, set] = useState(p?.variants ?? []);
    const [name, title] = useState(p?.name ?? "");
    const [price, amount] = useState(p ? String(p.price / 100) : "");
    const allowed =
        can(p ? "catalog.edit" : "catalog.create") &&
        (p?.status !== "published" || can("catalog.publish"));
    function save(e: FormEvent<HTMLFormElement>) {
        const result = submit(e);
        const attributes: Record<string, string> = {
            Model: result.model.trim().toUpperCase(),
        };
        if (link.trim()) attributes["Compatible with"] = link;
        const used = new Set(reserved.map((f) => f.toLowerCase()));
        for (const { label, value } of specs) {
            const key = label.trim();
            if (used.has(key.toLowerCase()))
                return setProblem("Enter each specification only once. Check " + key + ".");
            attributes[key] = value.trim();
            used.add(key.toLowerCase());
        }
        setProblem("");
        const options = variants.map((v, i) => ({
            id: v.id ?? null,
            sku: result["sku" + i],
            size: result["size" + i],
            price: Math.round(+result["price" + i] * 100),
            active: !!result["active" + i],
            barcode: result["barcode" + i] || null,
            ...(can("stock.see_cost") ? { cost: Math.round((+result["cost" + i] || 0) * 100) } : {}),
        }));
        router.post(
            "/desk/products/save",
            {
                ...result,
                attributes,
                category: slugify(result.category),
                serialized: !!result.serialized,
                warranty_months: Number(result.warranty_months),
                variants: options,
                id: p?.id ?? null,
                updated_at: p?.updated_at ?? null,
                price: Math.round(+price * 100),
            },
            {
                preserveScroll: true,
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
                onError: (messages) =>
                    setProblem(String(Object.values(messages)[0] || "Check the form.")),
            },
        );
    }
    function state(status: string) {
        if (confirm("Change this saved listing to " + status + "? Unsaved edits will be discarded."))
            router.post("/desk/products/" + p?.id + "/state", {
                status,
                updated_at: p?.updated_at,
            });
    }
    return (
        <div className="stack">
            <div className="between">
                <Link href="/desk/products" className="row">
                    <ArrowLeft size={16} /> All products
                </Link>
                {p && (
                    <div className="row">
                        <span className="badge">{p.status}</span>
                        {p.status === "published" && (
                            <Link className="btn secondary sm" href={"/product/" + p.slug}>
                                View listing <ExternalLink size={15} />
                            </Link>
                        )}
                        {can("catalog.publish") && p.status !== "published" && (
                            <button className="btn sm" onClick={() => state("published")}>
                                Publish
                            </button>
                        )}
                        {can("catalog.archive") && p.status !== "archived" && (
                            <button className="btn secondary sm" onClick={() => state("archived")}>
                                Archive
                            </button>
                        )}
                        {can("catalog.archive") && p.status === "archived" && (
                            <button className="btn secondary sm" onClick={() => state("draft")}>
                                Restore as draft
                            </button>
                        )}
                    </div>
                )}
            </div>
            <div className="merch-editor">
                <form className="panel stack" onSubmit={save}>
                    <h2>{p ? "Product details" : "Create draft"}</h2>
                    <fieldset disabled={!allowed} className="stack">
                        <div className="grid2">
                            <label>
                                Name
                                <input
                                    name="name"
                                    value={name}
                                    required
                                    onChange={(e) => {
                                        title(e.target.value);
                                        if (!manualSlug) setSlug(slugify(e.target.value));
                                    }}
                                />
                            </label>
                            <label>
                                Category
                                <input
                                    required
                                    name="category"
                                    list="categories"
                                    maxLength={60}
                                    placeholder="Choose or enter a category"
                                    defaultValue={p?.category}
                                />
                                <datalist id="categories">
                                    {categories.map((category) => (
                                        <option key={category}>{category}</option>
                                    ))}
                                </datalist>
                            </label>
                            <label>
                                URL slug
                                <input
                                    name="slug"
                                    value={slug}
                                    onChange={(e) => {
                                        custom(true);
                                        setSlug(e.target.value);
                                    }}
                                    required
                                    maxLength={150}
                                    pattern="[a-z0-9_\-]+"
                                    placeholder="pulse-watch"
                                />
                            </label>
                            <label>
                                Base price · {brand.currency}
                                <input
                                    type="number"
                                    required
                                    value={price}
                                    min={0.01}
                                    step="0.01"
                                    onChange={(e) => amount(e.target.value)}
                                />
                            </label>
                            <label>
                                Model code
                                <input
                                    required
                                    name="model"
                                    placeholder="NX-PRO"
                                    maxLength={80}
                                    defaultValue={p?.attributes.Model}
                                />
                            </label>
                            {baseAttrs.map((a) => (
                                <label key={a} className="merch-attr">
                                    {a}
                                    <input
                                        name={a}
                                        list={"term" + a}
                                        defaultValue={p?.[a] ?? ""}
                                        placeholder={a === "collection" ? "Deals" : undefined}
                                    />
                                    <datalist id={"term" + a}>
                                        {terms
                                            .filter((t) => t.kind === a && t.active)
                                            .map((t) => (
                                                <option key={t.id}>{t.name}</option>
                                            ))}
                                    </datalist>
                                </label>
                            ))}
                        </div>
                        <p className="muted">
                            Choose Deals as the collection to include the product on the deals page.
                        </p>
                        <label>
                            Description
                            <textarea
                                rows={3}
                                required
                                name="description"
                                defaultValue={p?.description}
                            />
                        </label>
                        <label>
                            In the box
                            <input name="included" defaultValue={p?.included ?? ""} />
                        </label>
                        <label>
                            Setup and care
                            <textarea name="care" rows={2} defaultValue={p?.care ?? ""} />
                        </label>
                        <h2 className="row">
                            <ShieldCheck size={20} /> Warranty and service
                        </h2>
                        <div className="grid2">
                            <label>
                                Warranty in months
                                <input
                                    type="number"
                                    name="warranty_months"
                                    min="0"
                                    max="120"
                                    defaultValue={p?.warranty_months ?? 0}
                                    required
                                />
                            </label>
                            <label className="row">
                                <input
                                    name="serialized"
                                    type="checkbox"
                                    defaultChecked={p?.serialized ?? false}
                                />
                                Record serial at handover
                            </label>
                        </div>
                        <p className="muted">
                            Enter zero for no warranty. Model code and serial tracking lock after the
                            first order.
                        </p>
                        <h2 className="row">
                            <Cpu size={20} /> Specifications
                        </h2>
                        <datalist id="common-specs">
                            {fields.map((f) => (
                                <option key={f}>{f}</option>
                            ))}
                        </datalist>
                        {specs.map((entry, i) => (
                            <div className="merch-spec" key={entry.key}>
                                <label>
                                    Field
                                    <input
                                        required
                                        list="common-specs"
                                        maxLength={45}
                                        placeholder="Display"
                                        value={entry.label}
                                        onChange={(e) =>
                                            setSpecs(
                                                specs.map((row) =>
                                                    row === entry
                                                        ? {
                                                              ...row,
                                                              label: e.target.value,
                                                          }
                                                        : row,
                                                ),
                                            )
                                        }
                                    />
                                </label>
                                <label>
                                    Value
                                    <input
                                        required
                                        maxLength={500}
                                        placeholder="14 in OLED"
                                        list={"spec" + i}
                                        value={entry.value}
                                        onChange={(e) =>
                                            setSpecs(
                                                specs.map((row) =>
                                                    row === entry
                                                        ? {
                                                              ...row,
                                                              value: e.target.value,
                                                          }
                                                        : row,
                                                ),
                                            )
                                        }
                                    />
                                    <datalist id={"spec" + i}>
                                        {terms
                                            .filter((t) => t.kind === entry.label && t.active)
                                            .map((t) => (
                                                <option key={t.id}>{t.name}</option>
                                            ))}
                                    </datalist>
                                </label>
                                <button
                                    aria-label={"Remove specification " + (i + 1)}
                                    type="button"
                                    className="btn secondary sm"
                                    onClick={() => setSpecs(specs.filter((s) => s !== entry))}
                                >
                                    <Trash2 size={16} />
                                </button>
                            </div>
                        ))}
                        <div>
                            <button
                                disabled={specs.length >= 28}
                                type="button"
                                className="btn secondary sm"
                                onClick={() =>
                                    setSpecs([
                                        ...specs,
                                        {
                                            key: crypto.randomUUID(),
                                            label: "",
                                            value: "",
                                        },
                                    ])
                                }
                            >
                                {" "}
                                <Plus size={16} /> Add specification
                            </button>
                        </div>
                        <label>
                            Compatible with
                            <input
                                name="compatible"
                                maxLength={500}
                                placeholder="NX-PRO, AB14"
                                value={link}
                                onChange={(e) => setLink(e.target.value)}
                            />
                        </label>
                        <p className="muted">
                            List verified model codes separated by commas. Only exact matches link
                            products.
                        </p>
                        <label>
                            Add a verified match
                            <select
                                value=""
                                onChange={(e) =>
                                    e.target.value &&
                                    setLink([...matches.filter(Boolean), e.target.value].join(", "))
                                }
                            >
                                <option value="">Select another device</option>
                                {choices
                                    .filter((v) => !matches.includes(v.attributes.Model))
                                    .map((v) => (
                                        <option key={v.id} value={v.attributes.Model}>
                                            {v.name} · {v.attributes.Model}
                                        </option>
                                    ))}
                            </select>
                        </label>
                        <div className="row">
                            {matches.filter(Boolean).map((code, index) => (
                                <span className="badge" key={index}>
                                    {choices.find((v) => v.attributes.Model === code)?.name ??
                                        code + " · Unlisted"}
                                </span>
                            ))}
                        </div>
                        <h2 className="row">
                            <Tag size={20} /> Variants and prices
                        </h2>
                        <p className="muted">
                            Use one SKU per configuration. The lowest active price replaces the base
                            price. Turn off sales to retire a stocked option.
                        </p>
                        {variants.map((v, i) => (
                            <div className="merch-size grid3" key={v.id ?? v.temp}>
                                <label>
                                    Configuration
                                    <input
                                        name={"size" + i}
                                        placeholder="256 GB · Graphite"
                                        maxLength={40}
                                        required
                                        defaultValue={v.size}
                                    />
                                </label>
                                <label>
                                    SKU
                                    <input name={"sku" + i} required defaultValue={v.sku} />
                                </label>
                                <label>
                                    Barcode
                                    <input name={"barcode" + i} defaultValue={v.barcode} />
                                </label>
                                <label>
                                    Price · {brand.currency}
                                    <input
                                        name={"price" + i}
                                        type="number"
                                        min="0.01"
                                        step="0.01"
                                        required
                                        defaultValue={v.id ? v.price / 100 : price}
                                    />
                                </label>
                                {can("stock.see_cost") && (
                                    <label>
                                        Cost · {brand.currency}
                                        <input
                                            name={"cost" + i}
                                            type="number"
                                            min="0"
                                            step="0.01"
                                            defaultValue={(v.cost ?? 0) / 100}
                                        />
                                    </label>
                                )}
                                <label className="row">
                                    <input
                                        type="checkbox"
                                        name={"active" + i}
                                        defaultChecked={v.active ?? true}
                                    />{" "}
                                    On sale
                                </label>
                                {!v.id && (
                                    <button
                                        type="button"
                                        className="btn sm secondary"
                                        onClick={() => set(variants.filter((x) => x !== v))}
                                    >
                                        Remove
                                    </button>
                                )}
                            </div>
                        ))}
                        <div>
                            <button
                                type="button"
                                className="btn secondary sm"
                                onClick={() => set([...variants, { temp: crypto.randomUUID() }])}
                            >
                                <Plus size={16} /> Add variant
                            </button>
                        </div>
                        {problem && (
                            <p role="alert" className="merch-alert">
                                {problem}
                            </p>
                        )}
                        {allowed && (
                            <button disabled={busy} className="btn">
                                {p ? "Save details" : "Create draft and add photographs"}
                            </button>
                        )}
                    </fieldset>
                </form>
                <aside className="stack">
                    <div className="panel stack">
                        <span className="eyebrow">Collection preview</span>
                        {p?.image ? (
                            <img className="merch-cover" src={p.image} alt={name} />
                        ) : (
                            <p className="muted">
                                Create the draft first, then upload a cover photograph.
                            </p>
                        )}
                        <h2>{name || "New product"}</h2>
                        <span>{price ? etb(Math.round(+price * 100)) : ""}</span>
                    </div>
                    {p && can("stock.view") && p.variants.length > 0 && (
                        <Link className="btn secondary" href={"/desk/stock?product=" + p.id}>
                            Manage branch inventory <ExternalLink size={16} />
                        </Link>
                    )}
                    {p &&
                        can("catalog.media") &&
                        (p.status !== "published" || can("catalog.publish")) && (
                            <Gallery key={JSON.stringify(p.media)} item={p} />
                        )}
                </aside>
            </div>
        </div>
    );
}

function Options({ terms }: { terms: Option[] }) {
    const [item, set] = useState<Option>();
    return (
        <section className="panel stack">
            <h2>Product options</h2>
            <p className="muted">
                Use an existing field or create a new attribute such as display type. Retiring an option
                preserves previously saved details.
            </p>
            <form
                key={item?.id ?? 0}
                onSubmit={(e) => {
                    const o = submit(e);
                    router.post(
                        "/desk/products/term",
                        { ...o, id: item?.id ?? null, active: !!o.active },
                        { onSuccess: () => set(undefined) },
                    );
                }}
                className="row"
            >
                <label>
                    Field
                    <input required name="kind" list="opts" defaultValue={item?.kind} />
                    <datalist id="opts">
                        {Array.from(new Set([...baseAttrs, ...terms.map((t) => t.kind)])).map((t) => (
                            <option key={t}>{t}</option>
                        ))}
                    </datalist>
                </label>
                <label>
                    Option
                    <input required name="name" defaultValue={item?.name} />
                </label>
                <label className="row">
                    <input type="checkbox" name="active" defaultChecked={item?.active ?? true} /> Active
                </label>
                <button className="btn">{item ? "Save" : "Add option"}</button>
                {item && (
                    <button type="button" className="btn secondary" onClick={() => set(undefined)}>
                        Cancel
                    </button>
                )}
            </form>
            <div className="row">
                {terms.map((t) => (
                    <button key={t.id} className="btn secondary sm" onClick={() => set(t)}>
                        {t.kind} · {t.name}
                        {!t.active ? " (retired)" : ""}
                    </button>
                ))}
            </div>
        </section>
    );
}

export default function Products({ products, terms }: Props) {
    const { can } = useShop();
    const [status, setStatus] = useState("all");
    const [tab, set] = useState("catalog"),
        [q, search] = useState("");
    const page = usePage();
    const chosen = new URLSearchParams(page.url.split("?")[1]).get("item");
    const item = products.find((p) => p.id === Number(chosen));
    const filtered = products.filter(
        (p) =>
            (status === "all" || status === p.status) &&
            [
                p.name,
                p.category,
                p.color,
                p.status,
                p.brand,
                p.attributes.Model,
                ...p.variants.flatMap((v) => [v.sku, v.barcode]),
            ]
                .join(" ")
                .toLowerCase()
                .includes(q.toLowerCase()),
    );
    useEffect(() => set("catalog"), [chosen]);
    return (
        <div className="page stack merch">
            <div className="page-head">
                <div>
                    <span className="eyebrow">Merchandising</span>
                    <h1>Catalog</h1>
                </div>
                {!chosen && can("catalog.create") && (
                    <Link href="/desk/products?item=new" className="btn">
                        <Plus size={16} /> New product
                    </Link>
                )}
            </div>
            {chosen ? (
                <Editor
                    key={String(chosen) + item?.status + JSON.stringify(item?.variants)}
                    product={item}
                    products={products}
                    terms={terms}
                />
            ) : (
                <>
                    <div className="row">
                        {["catalog", ...(can("catalog.edit") ? ["options"] : [])].map((t) => (
                            <button
                                key={t}
                                className={"btn sm merch-attr " + (tab === t ? "" : "secondary")}
                                onClick={() => set(t)}
                            >
                                {t}
                            </button>
                        ))}
                    </div>
                    {tab === "options" ? (
                        <Options terms={terms} />
                    ) : (
                        <>
                            <div className="between">
                                <label className="merch-search">
                                    <Search size={17} />{" "}
                                    <input
                                        aria-label="Find a product"
                                        placeholder="Search by name, model, barcode or SKU"
                                        value={q}
                                        onChange={(e) => search(e.target.value)}
                                    />
                                </label>
                                <label>
                                    <select
                                        aria-label="Publication status"
                                        value={status}
                                        onChange={(e) => setStatus(e.target.value)}
                                    >
                                        <option value="all">All listings</option>
                                        <option value="published">Published</option>
                                        <option value="draft">Drafts</option>
                                        <option value="archived">Archived</option>
                                    </select>
                                </label>
                            </div>
                            <div className="grid3">
                                {filtered.map((p) => (
                                    <Link
                                        className="panel stack merch-card"
                                        key={p.id}
                                        href={"/desk/products?item=" + p.id}
                                    >
                                        <div className="merch-platform">
                                            {p.image ? (
                                                <img
                                                    className="merch-cover"
                                                    loading="lazy"
                                                    src={p.image}
                                                    alt={p.name}
                                                />
                                            ) : (
                                                <div className="merch-empty">Awaiting photography</div>
                                            )}
                                        </div>
                                        <div className="between">
                                            <span className="eyebrow">{p.category}</span>
                                            <span className="badge">{p.status}</span>
                                        </div>
                                        <h2 className="between">
                                            {p.name} <PencilLine size={16} />
                                        </h2>
                                        <div className="between muted">
                                            <span>
                                                {p.attributes.Model} · {p.variants.length}{" "}
                                                {p.variants.length === 1 ? "variant" : "variants"}
                                            </span>
                                            <span>{etb(p.price)}</span>
                                        </div>
                                    </Link>
                                ))}
                            </div>
                            {!filtered.length && <p className="panel">No matching listings.</p>}
                        </>
                    )}
                </>
            )}
        </div>
    );
}
