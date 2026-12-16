import { ScanBarcode } from "lucide-react";

type DeviceLine = {
    variant_id: number;
    quantity: number;
    serialized?: boolean;
    sku: string;
};
export function SerialInputs({
    lines,
    returning = false,
}: {
    lines: DeviceLine[];
    returning?: boolean;
}) {
    const tracked = lines.filter((line) => line.serialized);
    if (!tracked.length) return null;
    return (
        <>
            {tracked.map((line) => (
                <label key={line.variant_id}>
                    <span>
                        <ScanBarcode size={16} aria-hidden /> {line.sku} ·{" "}
                        {returning
                            ? "Return serials"
                            : `${line.quantity} device${line.quantity === 1 ? "" : "s"}`}
                    </span>
                    <textarea
                        name={`serials_${line.variant_id}`}
                        required
                        rows={Math.min(6, Math.max(2, line.quantity || 1))}
                        autoComplete="off"
                        spellCheck={false}
                        placeholder={returning ? "Serial number" : "Serial, IMEI 1, IMEI 2"}
                    />
                    <small>
                        {returning
                            ? "Enter one serial per returned unit, each on a separate line."
                            : "Enter one unit per line. For phones, add up to two IMEIs after the serial, separated by commas."}
                    </small>
                </label>
            ))}
        </>
    );
}
