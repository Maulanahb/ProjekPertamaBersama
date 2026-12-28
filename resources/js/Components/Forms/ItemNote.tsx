interface Props {
    name: string;
    value: string;
    readOnly: boolean;
    onChange: (value: string) => void;
}

export default function ItemNote({ name, value, readOnly, onChange }: Props) {
    if (readOnly && !value) return null;

    return (
        <label className="flex items-start gap-3 rounded-lg bg-slate-50 px-3 py-2 text-xs leading-5">
            <span className="shrink-0 py-1 font-semibold text-muted">Catatan item</span>
            <span className="grid min-w-0 flex-1 grid-cols-1">
                {/* Mirror wrapping so long notes also expand in browsers without field-sizing. */}
                <span aria-hidden="true" className="invisible col-start-1 row-start-1 whitespace-pre-wrap border border-transparent px-2 py-1 [overflow-wrap:anywhere]">
                    {value + ' '}
                </span>
                <textarea
                    rows={1}
                    aria-label={`Catatan item ${name}`}
                    value={value}
                    readOnly={readOnly}
                    onChange={event => onChange(event.target.value)}
                    placeholder="Tambahkan catatan (opsional)"
                    className="col-start-1 row-start-1 min-w-0 resize-none rounded-md border border-outline px-2 py-1 text-xs leading-5 text-ink [overflow-wrap:anywhere] read-only:border-transparent read-only:bg-transparent"
                />
            </span>
        </label>
    );
}
