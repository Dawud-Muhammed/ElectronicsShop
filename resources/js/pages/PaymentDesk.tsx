import { Head, Link, router } from "@inertiajs/react";
import { useState, type FormEvent } from "react";
import { ArrowLeft, Banknote, Check, Plus } from "lucide-react";
import { etb, useShop } from "../shared";
import "../../css/commerce.css";

export default function PaymentDesk({ accounts, shifts }: any) {
    const { branch, user, can, brand } = useShop();
    const [busy, setBusy] = useState(false);
    const title = shifts ? "Cash shifts" : "Payment destinations";
    const open = shifts?.find((s: any) => s.user_id === user?.id && !s.closed_at);
    function post(e: FormEvent<HTMLFormElement>, action?: string, id?: number) {
        e.preventDefault();
        if (busy) return;
        const data = Object.fromEntries(new FormData(e.currentTarget));
        setBusy(true);
        router.post(
            shifts ? "/desk/shifts" : "/desk/payments",
            { ...data, action, id },
            { preserveState: "errors", onFinish: () => setBusy(false) },
        );
    }
    return (
        <div className="page commerce stack">
            <Head title={title} />
            <Link href="/desk/orders" className="row">
                <ArrowLeft size={16} /> Orders
            </Link>
            <div className="page-head">
                <div>
                    <div className="eyebrow">{branch?.name}</div>
                    <h1>{title}</h1>
                </div>
            </div>
            {accounts && (
                <div className="grid2 commerce-grid">
                    <div className="stack">
                        {accounts.map((a: any) => (
                            <section key={a.id} className="panel stack">
                                <div className="between">
                                    <h2>{a.provider}</h2>
                                    <span className="badge">{a.active ? "Active" : "Retired"}</span>
                                </div>
                                <strong>
                                    {a.holder} · {a.account}
                                </strong>
                                <p>{a.instructions}</p>
                                {a.qr && <img width={130} src={a.qr} alt="Payment QR" />}
                                <form onSubmit={(e) => post(e, undefined, a.id)}>
                                    <button disabled={busy} className="btn secondary">
                                        {a.active ? "Retire destination" : "Reactivate destination"}
                                    </button>
                                </form>
                            </section>
                        ))}
                        {!accounts.length && (
                            <p>Add a destination to start accepting transfers at this branch.</p>
                        )}
                    </div>
                    <form className="panel stack" onSubmit={(e) => post(e)}>
                        <h2>Add a destination</h2>
                        <p className="muted">
                            Choose a provider and verify the details with your branch. To change a
                            destination, retire the original and add a new one. Refresh payment
                            instructions on existing unpaid orders.
                        </p>
                        <label>
                            Provider
                            <input
                                name="provider"
                                list="providers"
                                required
                                maxLength={80}
                                placeholder="Bank or mobile wallet"
                            />
                            <datalist id="providers">
                                <option>Bank transfer</option>
                                <option>Telebirr</option>
                                <option>M-PESA</option>
                            </datalist>
                        </label>
                        <label>
                            Account holder
                            <input name="holder" required maxLength={100} />
                        </label>
                        <label>
                            Phone or account number
                            <input name="account" required maxLength={90} />
                        </label>
                        <label>
                            Instructions, including bank name
                            <textarea name="instructions" maxLength={700} />
                        </label>
                        <label>
                            Optional QR code · 1 MB maximum
                            <input type="file" name="qr" accept="image/jpeg,image/png,image/webp" />
                        </label>
                        <button className="btn" disabled={busy}>
                            <Plus size={16} /> Add destination
                        </button>
                    </form>
                </div>
            )}
            {shifts && (
                <>
                    <section className="panel stack">
                        <h2 className="row">
                            <Banknote size={24} />
                            {open ? "Current shift" : "Start your shift"}
                        </h2>
                        <p>
                            Cash receipts recorded under your login at this branch while a shift is open
                            are included in your count.
                        </p>
                        {open && (
                            <div className="row">
                                <span>Opening cash {etb(open.opening)}</span>
                                <span>Collected {etb(open.collected)}</span>
                                <b>Expected {etb(Number(open.opening) + Number(open.collected))}</b>
                            </div>
                        )}
                        {(!open || can("shifts.close")) && (
                            <form
                                className="stack"
                                onSubmit={(e) => post(e, open ? "close" : "open", open?.id)}
                            >
                                <div className="grid2">
                                    <label>
                                        {open ? "Counted cash" : "Opening cash"} in {brand.currency}
                                        <input
                                            type="number"
                                            name="amount"
                                            min={0}
                                            step=".01"
                                            required
                                        />
                                    </label>
                                    {open && (
                                        <label>
                                            Explanation for any difference
                                            <input name="note" maxLength={600} />
                                        </label>
                                    )}
                                </div>
                                <div>
                                    <button className="btn" disabled={busy}>
                                        {open ? "Close shift" : "Open shift"}
                                    </button>
                                </div>
                            </form>
                        )}
                    </section>
                    <section className="panel stack">
                        <h2>Recent shifts</h2>
                        <div className="table-wrap">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Cashier</th>
                                        <th>Opened · {brand.timezone}</th>
                                        <th>Opening</th>
                                        <th>Collected</th>
                                        <th>Counted</th>
                                        <th>Variance</th>
                                        <th>Review</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {shifts.map((s: any) => (
                                        <tr key={s.id}>
                                            <td>{s.name}</td>
                                            <td>
                                                {new Date(
                                                    s.created_at.replace(" ", "T") + "Z",
                                                ).toLocaleString("en-GB", {
                                                    timeZone: brand.timezone,
                                                })}
                                            </td>
                                            <td>{etb(s.opening)}</td>
                                            <td>{etb(s.collected)}</td>
                                            <td>{s.closed_at ? etb(s.counted) : "Open"}</td>
                                            <td>
                                                {s.closed_at && etb(s.counted - s.expected)}
                                                <small>{s.note}</small>
                                            </td>
                                            <td>
                                                {s.closed_at &&
                                                    (s.reviewer_id ? (
                                                        "Reviewed"
                                                    ) : s.counted === s.expected ? (
                                                        "Balanced"
                                                    ) : s.user_id !== user?.id &&
                                                      can("shifts.approve_difference") ? (
                                                        <form
                                                            onSubmit={(e) => post(e, "approve", s.id)}
                                                        >
                                                            <button
                                                                disabled={busy}
                                                                className="btn secondary sm"
                                                            >
                                                                <Check size={16} /> Approve
                                                            </button>
                                                        </form>
                                                    ) : (
                                                        "Pending"
                                                    ))}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </section>
                </>
            )}
        </div>
    );
}
