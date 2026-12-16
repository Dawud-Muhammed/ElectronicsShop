import { router } from "@inertiajs/react";
import { MailPlus, ShieldCheck } from "lucide-react";
import { useState } from "react";
import { useShop } from "../shared";
import "../../css/identity.css";

type Grants = Record<string, number[]>;
type Member = {
    id: number;
    name: string;
    email: string;
    phone: string;
    active: boolean;
    editable: boolean;
    grants: Grants;
};
type Role = {
    id: number;
    name: string;
    description: string;
    keys: string[];
    assignable: boolean;
};
type TeamProps = {
    staff: Member[];
    roles: Role[];
    teamBranches: { id: number; name: string }[];
    wide: boolean;
    invites: { id: number; name: string; email: string; expires_at: string }[];
};
const blank = { name: "", email: "", phone: "" };
export default function Team({ staff, roles, teamBranches: branches, invites, wide }: TeamProps) {
    const { can, user, brand } = useShop();
    const [query, search] = useState("");
    const [member, edit] = useState<Member | "invite" | null>(null);
    const [person, setPerson] = useState(blank);
    const [grants, setGrants] = useState<Grants>({});
    const [busy, setBusy] = useState(false);
    const filtered = staff.filter((s) =>
        [s.email, s.name, s.phone].join(" ").toLowerCase().includes(query.trim().toLowerCase()),
    );
    function open(m: Member | "invite" | null) {
        setPerson(blank);
        setGrants(m && m !== "invite" ? { ...m.grants } : {});
        edit(m);
        window.scrollTo({ top: 0 });
    }
    function toggle(branch: number, role: number) {
        const next = { ...grants };
        const ids = next[branch] || [];
        next[branch] = ids.includes(role) ? ids.filter((i) => i !== role) : [...ids, role];
        if (!next[branch].length) delete next[branch];
        setGrants(next);
    }
    function save() {
        if (!member || busy) return;
        if (
            member !== "invite" &&
            !Object.keys(grants).length &&
            !confirm("Remove all access shown here?")
        )
            return;
        setBusy(true);
        router.post(
            member === "invite" ? "/desk/team/invite" : "/desk/team/" + member.id + "/access",
            member === "invite" ? { ...person, grants } : { grants },
            { onFinish: () => setBusy(false), onSuccess: () => open(null) },
        );
    }
    function action(path: string, text: string) {
        if (confirm(text)) router.post("/desk/team/" + path, {}, { preserveScroll: true });
    }
    return (
        <div className="page stack identity-form">
            <header className="page-head">
                <div>
                    <span className="eyebrow">{wide ? "All branches" : "Current branch"}</span>
                    <h1>Team</h1>
                </div>
                {!member && can("staff.invite") && (
                    <button className="btn" onClick={() => open("invite")}>
                        <MailPlus size={18} /> Invite staff
                    </button>
                )}
            </header>
            {member && (
                <form
                    className="panel stack"
                    onSubmit={(e) => {
                        e.preventDefault();
                        save();
                    }}
                >
                    <div className="between">
                        <h2>{member === "invite" ? "New invitation" : member.name}</h2>
                        <button type="button" className="identity-action" onClick={() => open(null)}>
                            Cancel
                        </button>
                    </div>
                    {member === "invite" ? (
                        <>
                            <div className="grid3">
                                {(["name", "email", "phone"] as const).map((k) => (
                                    <label key={k}>
                                        {
                                            {
                                                name: "Full name",
                                                email: "Work email",
                                                phone: "Phone",
                                            }[k]
                                        }
                                        <input
                                            type={
                                                k === "phone" ? "tel" : k === "email" ? "email" : "text"
                                            }
                                            required
                                            value={person[k]}
                                            onChange={(e) =>
                                                setPerson({
                                                    ...person,
                                                    [k]: e.target.value,
                                                })
                                            }
                                        />
                                    </label>
                                ))}
                            </div>
                            <div className="identity-note">
                                We’ll email a single-use link to set a password. It expires in 24 hours.
                            </div>
                        </>
                    ) : (
                        <div className="identity-note">
                            Changes end all current sessions. Remove every role at a branch to revoke
                            access there.
                        </div>
                    )}
                    {branches.map((b) => {
                        const chosen = roles.filter((r) => grants[b.id]?.includes(r.id));
                        const rights = Array.from(new Set(chosen.flatMap((r) => r.keys))).sort();
                        return (
                            <fieldset key={b.id} className="stack">
                                <legend>{b.name}</legend>
                                <div className="identity-grants">
                                    {roles
                                        .filter((r) => r.assignable)
                                        .map((r) => (
                                            <label
                                                className="identity-check"
                                                key={r.id}
                                                title={r.description}
                                            >
                                                <input
                                                    type="checkbox"
                                                    checked={grants[b.id]?.includes(r.id) || false}
                                                    onChange={() => toggle(b.id, r.id)}
                                                />
                                                {r.name}
                                            </label>
                                        ))}
                                </div>
                                {rights.length > 0 && (
                                    <details className="identity-stats">
                                        <summary>{rights.length} effective permissions</summary>
                                        {rights.join(" • ")}
                                    </details>
                                )}
                            </fieldset>
                        );
                    })}
                    <div className="row">
                        <button
                            className="btn"
                            disabled={busy || (member === "invite" && !Object.keys(grants).length)}
                        >
                            {member === "invite" ? "Send invitation" : "Save access"}
                        </button>
                    </div>
                </form>
            )}
            {invites.length > 0 && (
                <section className="panel stack">
                    <h2>Invitations</h2>
                    {invites.map((i) => {
                        const expiry = new Date(i.expires_at.replace(" ", "T") + "Z");
                        return (
                            <div className="between" key={i.id}>
                                <div>
                                    <strong>{i.name}</strong> · {i.email}
                                    <div className="identity-note">
                                        {expiry.getTime() < Date.now() ? "Expired" : "Expires"}
                                        {expiry.toLocaleString("en-GB", {
                                            timeZone: brand.timezone,
                                        })}
                                        {brand.timezone}
                                    </div>
                                </div>
                                {can("staff.invite") && (
                                    <div className="row">
                                        <button
                                            className="btn sm secondary"
                                            onClick={() =>
                                                action(
                                                    "invitations/" + i.id + "/resend",
                                                    "Send a new link and invalidate the old one?",
                                                )
                                            }
                                        >
                                            Resend
                                        </button>
                                        <button
                                            className="identity-action"
                                            onClick={() =>
                                                action(
                                                    "invitations/" + i.id + "/cancel",
                                                    "Cancel this invitation?",
                                                )
                                            }
                                        >
                                            Cancel
                                        </button>
                                    </div>
                                )}
                            </div>
                        );
                    })}
                </section>
            )}
            <section className="panel stack">
                <div className="between">
                    <h2>{staff.length} staff</h2>
                    <input
                        aria-label="Find staff"
                        type="search"
                        placeholder="Find by name, phone or email"
                        style={{ maxWidth: 320 }}
                        value={query}
                        onChange={(e) => search(e.target.value)}
                    />
                </div>
                <div className="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>Employee</th>
                                <th>Access</th>
                                <th>Account</th>
                            </tr>
                        </thead>
                        <tbody>
                            {filtered.map((m) => (
                                <tr key={m.id}>
                                    <td>
                                        <strong>{m.name}</strong>
                                        {m.id === user?.id && <span className="badge">You</span>}
                                        <div className="identity-note">
                                            {m.email}
                                            <br />
                                            {m.phone}
                                        </div>
                                    </td>
                                    <td>
                                        {Object.keys(m.grants).length === 0
                                            ? "No assignments"
                                            : branches
                                                  .filter((b) => m.grants[b.id])
                                                  .map((b) => (
                                                      <div key={b.id}>
                                                          <strong>{b.name}</strong> ·
                                                          {roles
                                                              .filter((r) =>
                                                                  m.grants[b.id].includes(r.id),
                                                              )
                                                              .map((r) => r.name)
                                                              .join(", ")}
                                                      </div>
                                                  ))}
                                    </td>
                                    <td>
                                        <span className="badge">
                                            {m.active ? "Active" : "Suspended"}
                                        </span>
                                        {m.id !== user?.id && m.editable && (
                                            <div className="row">
                                                {can("staff.assign_local_role") && (
                                                    <button
                                                        className="btn secondary sm"
                                                        onClick={() => open(m)}
                                                    >
                                                        <ShieldCheck size={15} /> Access
                                                    </button>
                                                )}
                                                {wide &&
                                                    can(
                                                        m.active ? "staff.suspend" : "staff.reactivate",
                                                    ) && (
                                                        <button
                                                            className="identity-action"
                                                            onClick={() =>
                                                                action(
                                                                    m.id +
                                                                        (m.active
                                                                            ? "/suspend"
                                                                            : "/reactivate"),
                                                                    (m.active
                                                                        ? "Suspend "
                                                                        : "Reactivate ") +
                                                                        m.name +
                                                                        " across all branches?",
                                                                )
                                                            }
                                                        >
                                                            {m.active ? "Suspend" : "Reactivate"}
                                                        </button>
                                                    )}
                                                {wide && m.active && can("staff.reset_access") && (
                                                    <button
                                                        className="identity-action"
                                                        onClick={() =>
                                                            action(
                                                                m.id + "/revoke",
                                                                "End all sessions for this member?",
                                                            )
                                                        }
                                                    >
                                                        Sign out
                                                    </button>
                                                )}
                                            </div>
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
                {!filtered.length && <p className="muted">No matching employees.</p>}
            </section>
        </div>
    );
}
