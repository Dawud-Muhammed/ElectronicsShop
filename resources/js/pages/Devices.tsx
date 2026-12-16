import { Head, Link, router } from "@inertiajs/react";
import {
    ArrowUpRight,
    CircleCheck,
    MapPin,
    Search,
    ShieldCheck,
    Wrench,
    ScanBarcode,
    ChevronRight,
    PackageCheck,
} from "lucide-react";
import { useState, type ReactNode } from "react";
import { etb, useShop } from "../shared";
import "./devices.css";

type Ticket = {
    id: number;
    reference: string;
    status: "requested" | "received" | "approved" | "quoted" | "ready" | "collected" | "withdrawn";
    eligible: boolean;
    fault: string;
    quote: number | null;
    currency: string | null;
    closed_at: string | null;
    invoice: string | null;
    payment: string | null;
    pending_cancel: boolean;
    service_order_id: number | null;
    timeline: { message: string; created_at: string; status: string }[];
};
type Unit = {
    id: number;
    serial: string;
    serialized: boolean;
    imeis: string[];
    name: string;
    sku: string;
    image?: string;
    size: string;
    number: string;
    order_id: number;
    warranty_until?: string;
    issued_at: string;
    returned_at?: string;
    disposition?: "held" | "restore" | "discard";
    covered: boolean;
    warranty_months: number;
    active: boolean;
    branch: string;
    address: string;
    branch_phone: string;
    buyer?: string;
    contact?: string;
    counter: boolean;
    tickets: Ticket[];
};
type Props = {
    staff: boolean;
    units: {
        data: Unit[];
        total: number;
        current_page: number;
        last_page: number;
        prev_page_url?: string;
        next_page_url?: string;
    };
    open: boolean;
    q: string;
};
const statusLabel: Record<Ticket["status"], string> = {
    requested: "Awaiting intake",
    received: "In diagnostics",
    quoted: "Estimate ready",
    approved: "Approved",
    ready: "Ready for pickup",
    collected: "Collected",
    withdrawn: "Withdrawn",
};

function LocalDate({ value, time = false }: { value: string; time?: boolean }) {
    const { brand } = useShop();
    const stamp = new Date(value.replace(" ", "T") + "Z");
    return (
        <time dateTime={stamp.toISOString()}>
            {stamp.toLocaleString("en-GB", {
                dateStyle: "medium",
                timeStyle: time ? "short" : undefined,
                timeZone: brand.timezone || "UTC",
            })}
        </time>
    );
}

function RepairForm({
    url,
    action,
    label,
    children,
    secondary = false,
}: {
    url: string;
    action?: string;
    label: string;
    children?: ReactNode;
    secondary?: boolean;
}) {
    const [busy, setBusy] = useState(false);
    return (
        <form
            key={action || "request"}
            className="service-task"
            onSubmit={(event) => {
                event.preventDefault();
                if (busy) return;
                const form = event.currentTarget;
                const data = new FormData(form);
                if (action) data.set("action", action);
                setBusy(true);
                router.post(url, data, {
                    preserveScroll: true,
                    onSuccess: () => form.reset(),
                    onFinish: () => setBusy(false),
                });
            }}
        >
            {children}
            <button className={secondary ? "btn secondary sm" : "btn sm"} disabled={busy}>
                {busy ? "Saving…" : label}
            </button>
        </form>
    );
}

function Notes({ label }: { label: string }) {
    return (
        <label>
            {label}
            <textarea name="note" required minLength={3} maxLength={800} rows={2} />
        </label>
    );
}

function Verify({ children }: { children: ReactNode }) {
    return (
        <label className="service-verify">
            <input required name="verified" value="1" type="checkbox" />
            {children}
        </label>
    );
}

function RepairActions({ staff, unit, ticket }: { staff: boolean; unit: Unit; ticket: Ticket }) {
    const { can, brand } = useShop();
    const base = staff ? "/desk" : "";
    const url = base + "/devices/" + unit.id + "/repairs/" + ticket.id;
    if (ticket.closed_at || !unit.active || (staff && !can("devices.manage"))) return null;
    if (ticket.pending_cancel)
        return <p>Resolve the cancellation request on the payment order before continuing.</p>;
    const cancelled = ticket.payment === "cancelled";
    switch (ticket.status) {
        case "requested":
            return (
                <>
                    {staff && (
                        <RepairForm url={url} action="receive" label="Check in device">
                            <Notes label="Condition and accessories received" />
                            <Verify>I matched this device to the sale.</Verify>
                        </RepairForm>
                    )}
                    <RepairForm action="withdraw" url={url} secondary label="Withdraw request" />
                </>
            );
        case "received":
            if (!staff) return <p>The branch is inspecting your device.</p>;
            return (
                <>
                    {ticket.eligible && (
                        <RepairForm url={url} action="warranty" label="Approve warranty repair">
                            <Notes label="Diagnosis and reason for warranty coverage" />
                        </RepairForm>
                    )}
                    <details>
                        <summary>Offer a paid repair</summary>
                        <RepairForm url={url} action="quote" label="Send estimate">
                            <Notes label="Diagnosis and proposed work" />
                            <label>
                                Full repair cost ({brand.currency})
                                <input required name="amount" type="number" min="0.01" step="0.01" />
                            </label>
                        </RepairForm>
                    </details>
                    <details>
                        <summary>Return without repair</summary>
                        <RepairForm url={url} action="release" label="Prepare return" secondary>
                            <Notes label="Why no work will be done" />
                        </RepairForm>
                    </details>
                </>
            );
        case "quoted":
            if (staff && !unit.counter)
                return <p>Waiting for the buyer to approve or decline the estimate.</p>;
            return (
                <>
                    <p>Payment is due after approval. Decline to collect the device without repair.</p>
                    <RepairForm
                        url={url}
                        action="accept"
                        label={"Approve " + etb(ticket.quote!, ticket.currency)}
                    >
                        <input type="hidden" name="approved_quote" value={ticket.quote!} />
                        {staff && <Verify>The buyer accepted in person.</Verify>}
                    </RepairForm>
                    <RepairForm action="decline" url={url} secondary label="Decline estimate">
                        {staff && <Verify>The buyer declined in person.</Verify>}
                    </RepairForm>
                </>
            );
        case "approved":
            if (cancelled)
                return staff ? (
                    <RepairForm action="release" url={url} secondary label="Prepare return">
                        <Notes label="Why the repair was cancelled" />
                    </RepairForm>
                ) : (
                    <p>Contact your branch to arrange collection.</p>
                );
            if (ticket.invoice && ticket.payment !== "confirmed")
                return <p>Payment must be verified before the repair begins.</p>;
            if (!staff)
                return <p>Repair authorized. The branch will notify you when your device is ready.</p>;
            return (
                <>
                    <RepairForm url={url} action="finish" label="Mark ready for pickup">
                        <Notes label="Work performed, parts used and final test result" />
                    </RepairForm>
                    {!ticket.invoice && (
                        <details>
                            <summary>Unable to complete the repair</summary>
                            <RepairForm action="release" url={url} secondary label="Prepare return">
                                <Notes label="Reason for returning the device" />
                            </RepairForm>
                        </details>
                    )}
                </>
            );
        case "ready":
            if (!staff) return <p>Bring your service reference and receipt to {unit.branch}.</p>;
            return (
                <RepairForm url={url} action="collect" label="Complete handover">
                    <Notes label="Handover notes and accessories returned" />
                    <Verify>I verified the buyer, matched the unit and handed everything back.</Verify>
                </RepairForm>
            );
    }
    return null;
}

function TicketCard({ ticket, unit, staff }: { ticket: Ticket; unit: Unit; staff: boolean }) {
    const { can } = useShop();
    const base = staff ? "/desk" : "";
    return (
        <details className="service-ticket" open={!ticket.closed_at}>
            <summary>
                <Wrench size={16} />
                {ticket.reference} · {statusLabel[ticket.status]}
            </summary>
            <div className="service-body">
                <div>
                    <strong>{ticket.fault}</strong>
                    <ol className="service-events">
                        {ticket.timeline.map((event, i) => (
                            <li key={i}>
                                <small>
                                    <LocalDate time value={event.created_at} />
                                </small>
                                <p>{event.message}</p>
                            </li>
                        ))}
                    </ol>
                </div>
                <div className="service-actions">
                    {!!ticket.invoice && (!staff || can("orders.view")) && (
                        <Link
                            className="btn secondary sm"
                            href={base + "/orders/" + ticket.service_order_id}
                        >
                            {ticket.invoice} · {ticket.payment}
                            <ArrowUpRight size={16} />
                        </Link>
                    )}
                    <RepairActions ticket={ticket} unit={unit} staff={staff} />
                </div>
            </div>
        </details>
    );
}
function DeviceCard({ unit, staff }: { unit: Unit; staff: boolean }) {
    const { can } = useShop();
    const base = staff ? "/desk" : "";
    const openTicket = unit.tickets.find((ticket) => !ticket.closed_at);
    return (
        <article className="service-card panel">
            <div className="service-info">
                <div className="service-photo">
                    {unit.image ? <img alt="" src={unit.image} /> : <PackageCheck size={48} />}
                </div>
                <div>
                    <small>
                        {unit.sku} · {unit.size}
                    </small>
                    <h2>{unit.name}</h2>
                    <div className="service-serial">
                        <ScanBarcode size={16} />
                        {unit.serialized ? "S/N" : "Unit"} {unit.serial}
                    </div>
                    {unit.imeis.length > 0 && <small>IMEI {unit.imeis.join(" / ")}</small>}
                </div>
                <div>
                    <strong className="service-coverage">
                        <ShieldCheck size={18} />
                        {unit.returned_at
                            ? "Returned"
                            : unit.covered
                              ? "Warranty active"
                              : unit.warranty_until
                                ? "Warranty ended"
                                : "No warranty"}
                    </strong>
                    {unit.returned_at ? (
                        <small>
                            <LocalDate value={unit.returned_at} />
                            {unit.disposition &&
                                " · " +
                                    {
                                        held: "In quarantine",
                                        restore: "Released",
                                        discard: "Written off",
                                    }[unit.disposition]}
                        </small>
                    ) : (
                        unit.warranty_until && (
                            <small>
                                {unit.warranty_months} months · Ends{" "}
                                <LocalDate value={unit.warranty_until} time />
                            </small>
                        )
                    )}
                    <small>
                        Issued <LocalDate value={unit.issued_at} />
                    </small>
                </div>
                <div>
                    {staff ? (
                        <>
                            <strong>{unit.buyer}</strong>
                            <small>{unit.contact || "Counter sale"}</small>
                        </>
                    ) : (
                        <>
                            <strong>
                                <MapPin size={15} /> {unit.branch}
                            </strong>
                            <small>
                                {unit.address} · {unit.branch_phone}
                            </small>
                        </>
                    )}
                    {(!staff || can("orders.view")) && (
                        <Link href={base + "/orders/" + unit.order_id} className="service-order">
                            {unit.number}
                            <ArrowUpRight size={15} />
                        </Link>
                    )}
                </div>
            </div>
            {!unit.active && <p>This branch is closed. Contact the store for assistance.</p>}
            {unit.active && !openTicket && !unit.returned_at && (!staff || can("devices.manage")) && (
                <details className="service-ticket">
                    <summary>
                        <Wrench size={16} />
                        Request a repair
                    </summary>
                    <RepairForm url={base + "/devices/" + unit.id + "/requests"} label="Submit request">
                        <label>
                            What's wrong?
                            <textarea
                                name="fault"
                                placeholder="Describe the problem and when it started."
                                required
                                minLength={4}
                                maxLength={800}
                                rows={3}
                            />
                        </label>
                        <small>
                            Leave out passwords and PINs. The branch will inspect the device and confirm
                            coverage before any work begins.
                        </small>
                    </RepairForm>
                </details>
            )}
            {unit.tickets.map((ticket) => (
                <TicketCard key={ticket.id} ticket={ticket} staff={staff} unit={unit} />
            ))}
        </article>
    );
}

export default function Devices({ staff, units, q, open }: Props) {
    const { branch } = useShop();
    const base = staff ? "/desk/devices" : "/devices";
    const title = staff ? "Service desk" : "Warranty & repairs";
    return (
        <div className="page stack device-page">
            <Head title={title} />
            <div className="page-head">
                <div>
                    <div className="eyebrow">{staff ? branch?.name : "My devices"}</div>
                    <h1>
                        {title}
                        <span>.</span>
                    </h1>
                </div>
                <Link className="btn secondary" href={base + (open ? "" : "?open=1")}>
                    <CircleCheck size={17} />
                    {open ? "All devices" : "Open tickets"}
                </Link>
            </div>
            <form
                key={q}
                className="service-search"
                onSubmit={(event) => {
                    event.preventDefault();
                    const text = String(new FormData(event.currentTarget).get("q") || "").trim();
                    router.get(base, { q: text, open: open ? 1 : 0 });
                }}
            >
                <input
                    aria-label="Search registered devices"
                    maxLength={120}
                    name="q"
                    defaultValue={q}
                    placeholder={
                        staff
                            ? "Serial, IMEI, order, customer or ticket"
                            : "Product, serial, order or ticket"
                    }
                />
                <button className="btn">
                    <Search size={18} />
                    Search
                </button>
            </form>
            {units.total > 0 && (
                <small>
                    {units.total} {open ? "open ticket" : "device"}
                    {units.total > 1 ? "s" : ""}
                    {q ? " matching your search" : ""}
                </small>
            )}
            {!units.total && (
                <section className="panel service-empty">
                    <ShieldCheck size={42} />
                    <h2>
                        {q
                            ? "No matching devices"
                            : open
                              ? "No open tickets"
                              : "No registered devices yet"}
                    </h2>
                    <p>
                        {q
                            ? "Check the complete serial or try another order number."
                            : open
                              ? "New repair requests will appear here."
                              : "Serialized devices and warranty purchases appear here after handover."}
                    </p>
                    <Link
                        className="btn secondary"
                        href={q || open ? base : staff ? "/desk" : "/collection"}
                    >
                        {q || open ? "Show all devices" : staff ? "Dashboard" : "Explore products"}
                        <ChevronRight size={16} />
                    </Link>
                </section>
            )}
            {units.data.map((unit) => (
                <DeviceCard key={unit.id} unit={unit} staff={staff} />
            ))}
            {units.last_page > 1 && (
                <nav className="row" aria-label="Device pages">
                    {units.prev_page_url && (
                        <Link className="btn secondary" href={units.prev_page_url}>
                            Previous
                        </Link>
                    )}
                    <span>
                        {units.current_page} / {units.last_page}
                    </span>
                    {units.next_page_url && (
                        <Link className="btn secondary" href={units.next_page_url}>
                            Next
                        </Link>
                    )}
                </nav>
            )}
        </div>
    );
}
