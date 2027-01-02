import { useEffect, useLayoutEffect, useRef, useState } from 'react';
import type {
    InputHTMLAttributes,
    ReactNode,
    TextareaHTMLAttributes,
} from 'react';
import Icon from '@/Components/Ui/Icon';
import Combobox from '@/Components/Ui/Combobox';
import { cn } from '@/lib/utils';

export const FORM_INPUT_CLASS =
    'block w-full rounded-[20px] border border-line bg-white px-3.5 py-2 text-body text-ink placeholder:text-muted focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary';

export const FORM_LABEL_CLASS =
    'mb-1.5 block text-label uppercase text-muted';

export interface FormFieldProps {
    htmlFor: string;
    label: string;
    required?: boolean;
    error?: string;
    children: ReactNode;
}

export function FormField({
    htmlFor,
    label,
    required = false,
    error,
    children,
}: FormFieldProps) {
    return (
        <div>
            <label htmlFor={htmlFor} className={FORM_LABEL_CLASS}>
                {label}{' '}
                {required && <span className="text-danger-text">*</span>}
            </label>
            {children}
            {error && (
                <p className="mt-1 text-small text-danger-text">{error}</p>
            )}
        </div>
    );
}

export function RequiredFieldsLegend() {
    return (
        <p className="text-xs text-muted">
            Kolom bertanda{' '}
            <span aria-hidden="true" className="font-semibold text-danger-text">*</span>{' '}
            wajib diisi.
        </p>
    );
}

export function TextInput({
    className = '',
    ...rest
}: InputHTMLAttributes<HTMLInputElement>) {
    return <input className={`${FORM_INPUT_CLASS} ${className}`} {...rest} />;
}

export function TextareaInput({
    className = '',
    ...rest
}: TextareaHTMLAttributes<HTMLTextAreaElement>) {
    return (
        <textarea className={`${FORM_INPUT_CLASS} ${className}`} {...rest} />
    );
}

export interface MonthInputProps {
    id?: string;
    name?: string;
    value?: string;
    defaultValue?: string;
    onChange?: (isoMonth: string) => void;
    required?: boolean;
    disabled?: boolean;
    clearable?: boolean;
    fallbackYear?: string;
    className?: string;
    'aria-label'?: string;
    'aria-labelledby'?: string;
}

export interface DateInputProps extends MonthInputProps {
    onChange?: (isoDate: string) => void;
    min?: string;
    max?: string;
    readOnly?: boolean;
    autoFocus?: boolean;
    placeholder?: string;
    'aria-describedby'?: string;
}

function useCalendarField<T extends HTMLInputElement | HTMLSelectElement>(
    value: string | undefined,
    defaultValue: string,
) {
    const ref = useRef<T>(null);
    const [{ draft }, setField] = useState({ draft: value ?? defaultValue });

    useLayoutEffect(() => {
        if (value !== undefined) setField(current => current.draft === value ? current : { draft: value });
    }, [value]);

    useEffect(() => {
        const form = ref.current?.form;
        if (!form) return;
        const reset = () => {
            ref.current?.setCustomValidity('');
            // Reapply both selects even if the native reset did not change the stored month.
            setField({ draft: value ?? defaultValue });
        };
        form.addEventListener('reset', reset);
        return () => form.removeEventListener('reset', reset);
    }, [value, defaultValue]);

    return [ref, draft, (next: string) => setField({ draft: next })] as const;
}

function displayDate(iso: string) {
    return iso.replace(/^(\d{4})-(\d{2})-(\d{2})$/, '$3/$2/$1');
}

function parseDate(text: string, min?: string, max?: string) {
    if (!text) return { iso: '', error: '' };
    const match = /^(\d{2})\/(\d{2})\/(\d{4})$/.exec(text);
    if (!match) return { iso: '', error: 'Lengkapi tanggal dengan format hh/bb/tttt.' };
    const [, day, month, year] = match;
    const y = Number(year);
    const leap = y % 4 === 0 && (y % 100 !== 0 || y % 400 === 0);
    const days = [31, leap ? 29 : 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31];
    if (!y || !Number(day) || Number(day) > (days[Number(month) - 1] ?? 0)) {
        return { iso: '', error: 'Masukkan tanggal yang ada di kalender.' };
    }
    const iso = `${year}-${month}-${day}`;
    if (min && iso < min) return { iso: '', error: `Tanggal paling awal ${displayDate(min)}.` };
    if (max && iso > max) return { iso: '', error: `Tanggal paling akhir ${displayDate(max)}.` };
    return { iso, error: '' };
}

export function DateInput({
    name, value, defaultValue = '', onChange, min, max, required, disabled, readOnly,
    placeholder = 'hh/bb/tttt', className, ...props
}: DateInputProps) {
    const [field, text, setText] = useCalendarField<HTMLInputElement>(
        value === undefined ? undefined : displayDate(value), displayDate(defaultValue),
    );
    const picker = useRef<HTMLInputElement>(null);
    const { iso, error } = parseDate(text, min, max);
    const message = required && !text ? 'Tanggal wajib diisi.' : error;

    useLayoutEffect(() => {
        field.current?.setCustomValidity('');
    }, [field, text, message]);

    function update(next: string) {
        field.current?.setCustomValidity('');
        setText(next);
        const parsed = parseDate(next, min, max);
        if (!parsed.error) onChange?.(parsed.iso);
    }

    function openCalendar() {
        const input = picker.current;
        if (!input) return;
        try {
            input.showPicker();
        } catch {
            input.focus();
            input.click();
        }
    }

    return (
        <span className="relative block min-w-0">
            <input
                {...props}
                ref={field}
                type="text"
                inputMode="numeric"
                placeholder={placeholder}
                value={text}
                // An empty pattern rejects non-empty invalid dates on Enter before blur.
                pattern={error ? '' : undefined}
                required={required}
                disabled={disabled}
                readOnly={readOnly}
                className={cn(FORM_INPUT_CLASS, 'rounded-[20px] py-1.5 text-xs pr-9 [&:user-invalid]:border-danger-text', className)}
                onChange={(event) => {
                    const raw = event.target.value;
                    update(raw.replace(/^(\d{2})\/?(\d{2})\/?(\d{1,4})$/, '$1/$2/$3')
                        .replace(/^(\d{2})(\d{1,2})$/, '$1/$2'));
                }}
                onBlur={(event) => event.currentTarget.setCustomValidity(message)}
                onInvalid={(event) => event.currentTarget.setCustomValidity(message)}
            />
            {name && <input type="hidden" name={name} value={iso} disabled={disabled} />}
            <button
                type="button"
                aria-label="Pilih tanggal dari kalender"
                className="absolute right-1 top-1/2 inline-flex min-h-8 min-w-8 -translate-y-1/2 items-center justify-center rounded-md text-muted hover:text-primary focus-visible:ring-2 focus-visible:ring-primary disabled:opacity-50"
                disabled={disabled || readOnly}
                onClick={openCalendar}
            >
                <Icon name="calendar" className="h-4 w-4" />
            </button>
            <input
                ref={picker} type="date" tabIndex={-1} aria-hidden="true" className="pointer-events-none absolute right-1 top-1/2 h-0 w-0 opacity-0"
                min={min} max={max} disabled={disabled || readOnly} value={iso}
                onChange={(event) => update(displayDate(event.target.value))}
            />
        </span>
    );
}

const MONTHS = [
    'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
    'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
];

export function MonthInput({
    id, name, value, defaultValue = '', onChange, required, disabled, clearable = false, fallbackYear, className,
    'aria-label': ariaLabel, 'aria-labelledby': ariaLabelledBy,
}: MonthInputProps) {
    const [, draft, setDraft] = useCalendarField<HTMLInputElement>(value, defaultValue);
    const [year, month = ''] = draft.split('-');
    const center = Number(year || fallbackYear) || 2027;
    const first = Math.max(1, Math.min(2024, center - 3));
    const last = Math.min(9999, Math.max(2030, center + 3));

    const monthOptions = MONTHS.map((label, index) => {
        const val = String(index + 1).padStart(2, '0');
        return { value: val, label, keywords: `${label} ${val} ${index + 1}` };
    });

    const yearOptions = Array.from({ length: last - first + 1 }, (_, index) => {
        const option = String(first + index).padStart(4, '0');
        return { value: option, label: option, keywords: option };
    });

    function update(nextYear: string, nextMonth: string) {
        if (!nextYear && !nextMonth) {
            setDraft('');
            onChange?.('');
            return;
        }
        const next = `${nextYear}-${nextMonth}`;
        setDraft(next);
        if (nextYear && nextMonth) onChange?.(next);
    }

    return (
        <span className={cn('flex min-w-0 items-center gap-2', className)}>
            <span className="w-36 min-w-0 sm:w-40">
                <Combobox
                    id={id}
                    value={month}
                    options={monthOptions}
                    clearable={clearable}
                    onValueChange={(nextMonth) => {
                        if (!nextMonth) {
                            update(clearable ? '' : year, '');
                        } else {
                            update(year || String(center), nextMonth);
                        }
                    }}
                    placeholder="Cari bulan..."
                    emptyText="Bulan tidak ditemukan."
                    disabled={disabled}
                    required={required || !!year}
                    aria-label={ariaLabel ?? (id ? undefined : 'Bulan')}
                    aria-labelledby={ariaLabelledBy}
                    className="h-9 rounded-[20px] py-1 text-xs leading-tight"
                />
            </span>
            <span className="w-28 shrink-0 sm:w-32">
                <Combobox
                    value={year}
                    options={yearOptions}
                    clearable={clearable}
                    hideSearchIcon
                    onValueChange={(nextYear) => {
                        if (!nextYear) {
                            update('', clearable ? '' : month);
                        } else {
                            update(nextYear, month);
                        }
                    }}
                    placeholder="Tahun..."
                    emptyText="Tahun tidak ditemukan."
                    disabled={disabled}
                    required={required || !!month}
                    aria-label={ariaLabel ? `Tahun ${ariaLabel}` : 'Tahun'}
                    className="h-9 rounded-[20px] py-1 text-xs leading-tight tabular-nums"
                />
            </span>
            {name && <input type="hidden" name={name} value={year && month ? draft : ''} disabled={disabled} />}
        </span>
    );
}
