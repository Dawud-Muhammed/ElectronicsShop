import { router } from "@inertiajs/react";
import { useState } from "react";
import { MapPin, Store } from "lucide-react";
import { useShop, etb } from "../shared";
import "../../css/identity.css";

type Branch = {
    id: number | null;
    name: string;
    code: string;
    address: string;
    phone: string;
    opens_at: string;
    closes_at: string;
    closed_days: number[];
    delivery_fee: number;
    manager_id: number | null;
    active: boolean;
    pickup: boolean;
    delivery: boolean;
    managers: { id: number; name: string }[];
};
const blank: Branch = {
    id: null,
    name: "",
    code: "",
    address: "",
    phone: "",
    opens_at: "09:00",
    closes_at: "18:00",
    closed_days: [7],
    delivery_fee: 0,
    manager_id: null,
    active: true,
    pickup: true,
    delivery: false,
    managers: [],
};
const days = ["Mon", "Tue", "Wed", "Thu", "Fri", "Sat", "Sun"];
export default function Branches({ records, owner }: { records: Branch[]; owner: boolean }) {
    const { can, branch, brand } = useShop();
    const [form, edit] = useState<Branch | null>(null);
    const [fee, setFee] = useState("");
    const [busy, setBusy] = useState(false);
    function open(b: Branch) {
        edit(b);
        setFee(String(b.delivery_fee / 100));
        window.scrollTo({ top: 0 });
    }
    function save() {
        if (!form || busy) return;
        if (form.id && !form.active && !confirm("Close this branch and revoke staff assignments?"))
            return;
        const { managers, ...data } = form;
        setBusy(true);
        router.post(
            "/desk/branches",
            { ...data, delivery_fee: Math.round(Number(fee) * 100) },
            { onSuccess: () => edit(null), onFinish: () => setBusy(false) },
        );
    }
    return (
        <div className="page stack identity-form">
            <header className="page-head">
                <div>
                    <span className="eyebrow">Locations</span>
                    <h1>Branches</h1>
                </div>
                {!form && can("branches.create") && (
                    <button className="btn" onClick={() => open(blank)}>
                        <Store size={18} /> Add branch
                    </button>
                )}
            </header>
            {form && (
                <form
                    className="panel stack"
                    onSubmit={(e) => {
                        e.preventDefault();
                        save();
                    }}
                >
                    <div className="between">
                        <h2>{form.id ? "Edit branch" : "New branch"}</h2>
                        <button type="button" className="identity-action" onClick={() => edit(null)}>
                            Cancel
                        </button>
                    </div>
                    <div className="grid2">
                        {(["name", "code", "address", "phone", "opens_at", "closes_at"] as const).map(
                            (k) => (
                                <label key={k}>
                                    {
                                        {
                                            name: "Branch name",
                                            code: "Short code",
                                            address: "Address",
                                            phone: "Phone",
                                            opens_at: `Opens (${brand.timezone})`,
                                            closes_at: `Closes (${brand.timezone})`,
                                        }[k]
                                    }
                                    <input
                                        required
                                        type={
                                            k.endsWith("_at") ? "time" : k === "phone" ? "tel" : "text"
                                        }
                                        value={form[k]}
                                        onChange={(e) => edit({ ...form, [k]: e.target.value })}
                                    />
                                </label>
                            ),
                        )}
                        {form.id && (
                            <label>
                                Manager
                                <select
                                    value={form.manager_id || ""}
                                    onChange={(e) =>
                                        edit({
                                            ...form,
                                            manager_id: Number(e.target.value) || null,
                                        })
                                    }
                                >
                                    <option value="">Unassigned</option>
                                    {form.managers.map((m) => (
                                        <option key={m.id} value={m.id}>
                                            {m.name}
                                        </option>
                                    ))}
                                </select>
                            </label>
                        )}
                        <label>
                            Delivery fee ({brand.currency})
                            <input
                                required
                                disabled={!can("delivery.configure_fees")}
                                value={fee}
                                type="number"
                                min="0"
                                step=".01"
                                onChange={(e) => setFee(e.target.value)}
                            />
                        </label>
                    </div>
                    <fieldset>
                        <legend>Closed days</legend>
                        <div className="identity-checks">
                            {days.map((day, i) => (
                                <label key={day} className="identity-check">
                                    <input
                                        type="checkbox"
                                        checked={form.closed_days.includes(i + 1)}
                                        onChange={(e) =>
                                            edit({
                                                ...form,
                                                closed_days: e.target.checked
                                                    ? [...form.closed_days, i + 1]
                                                    : form.closed_days.filter((d) => d !== i + 1),
                                            })
                                        }
                                    />
                                    {day}
                                </label>
                            ))}
                        </div>
                    </fieldset>
                    <div className="identity-checks">
                        {(["pickup", "delivery", "active"] as const).map((k) => (
                            <label key={k} className="identity-check">
                                <input
                                    type="checkbox"
                                    disabled={k === "active" && !can("branches.archive")}
                                    checked={form[k]}
                                    onChange={(e) =>
                                        edit({
                                            ...form,
                                            [k]: e.target.checked,
                                        })
                                    }
                                />
                                {
                                    {
                                        pickup: "Pickup available",
                                        delivery: "Local delivery",
                                        active: "Active branch",
                                    }[k]
                                }
                            </label>
                        ))}
                    </div>
                    <div className="row">
                        <button className="btn" disabled={busy}>
                            Save branch
                        </button>
                    </div>
                </form>
            )}
            <div className="grid2">
                {records.map((b) => (
                    <section className="panel stack" key={b.id}>
                        <div className="between">
                            <span className="eyebrow">{b.code}</span>
                            <span className="badge">{b.active ? "Active" : "Closed"}</span>
                        </div>
                        <h2>{b.name}</h2>
                        <div>
                            <div className="row">
                                <MapPin size={16} />
                                {b.address}
                            </div>
                            <div className="identity-note">{b.phone}</div>
                        </div>
                        <div className="identity-stats">
                            {b.opens_at} – {b.closes_at} {brand.timezone} ·
                            {b.closed_days.length
                                ? "Closed " +
                                  days.filter((_, i) => b.closed_days.includes(i + 1)).join(", ")
                                : "Every day"}
                            <br />
                            {b.pickup ? "Pickup available" : "No pickup"} ·
                            {b.delivery ? "Delivery " + etb(b.delivery_fee) : "No delivery"}
                        </div>
                        {can("branches.edit") && (owner || b.id === branch?.id) && (
                            <div className="between">
                                <span className="muted">
                                    {b.managers.find((m) => m.id === b.manager_id)?.name ||
                                        "No manager"}
                                </span>
                                <button className="btn secondary sm" onClick={() => open(b)}>
                                    Edit branch
                                </button>
                            </div>
                        )}
                    </section>
                ))}
            </div>
        </div>
    );
}
