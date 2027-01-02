import { forwardRef, useEffect, useLayoutEffect, useRef, useState } from 'react';
import type {
    InputHTMLAttributes,
    ReactNode,
    TextareaHTMLAttributes,
} from 'react';
import Icon from '@/Components/Ui/Icon';
import {
    caretIndexForSignificantCount,
    countSignificantInputChars,
    formatRupiahInputLive,
    normalizeRupiahInputValue,
} from '@/Pages/PricePeriods/priceMath';
import { cn } from '@/lib/utils';

export const FORM_INPUT_CLASS =
    'block w-full rounded-input border border-line bg-white px-3 py-2 text-sm text-ink shadow-card transition-[border-color,box-shadow,background-color] duration-200 hover:border-sage-teal/50 placeholder:text-[#7C8791] focus:border-sage-teal focus:outline-none focus:ring-2 focus:ring-sage-teal/20';

export const FORM_LABEL_CLASS =
    'mb-1.5 block text-xs font-medium text-ink';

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
                {required && (
                    <>
                        <span aria-hidden="true" className="text-danger-text">*</span>
                        <span className="sr-only"> (wajib diisi)</span>
                    </>
                )}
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
    className?: string;
    contextLabel?: string;
    'aria-label'?: string;
    'aria-labelledby'?: string;
}

export interface DateInputProps extends Omit<MonthInputProps, 'contextLabel'> {
    onChange?: (isoDate: string) => void;
    min?: string;
    max?: string;
    readOnly?: boolean;
    autoFocus?: boolean;
    placeholder?: string;
    'aria-describedby'?: string;
    'aria-invalid'?: boolean;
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

export function parseDate(text: string, min?: string, max?: string) {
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
                aria-required={required || undefined}
                disabled={disabled}
                readOnly={readOnly}
                className={cn(FORM_INPUT_CLASS, 'rounded-input py-1.5 text-xs pr-9 [&:user-invalid]:border-danger-text aria-[invalid=true]:border-danger-text aria-[invalid=true]:focus:ring-danger-text/20', className)}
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
                className="absolute right-1 top-1/2 inline-flex min-h-8 min-w-8 -translate-y-1/2 items-center justify-center rounded-md text-muted hover:text-secondary focus-visible:ring-2 focus-visible:ring-secondary/40 disabled:opacity-50"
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
    name, value, defaultValue = '', onChange, required, disabled, className, contextLabel, ...props
}: MonthInputProps) {
    const [field, draft, setDraft] = useCalendarField<HTMLSelectElement>(value, defaultValue);
    const [year, month = ''] = draft.split('-');
    const center = Number(year) || 2027;
    const first = Math.max(1, Math.min(2024, center - 3));
    const last = Math.min(9999, Math.max(2030, center + 3));
    const yearContext = contextLabel?.trim() || props['aria-label']?.trim();
    const yearAriaLabel = yearContext
        ? `Tahun ${yearContext}${required ? ' (wajib diisi)' : ''}`
        : (required ? 'Tahun (wajib diisi)' : 'Tahun');

    function update(nextYear: string, nextMonth: string) {
        const next = `${nextYear}-${nextMonth}`;
        setDraft(next);
        if (nextYear && nextMonth) onChange?.(next);
        else if (!nextYear && !nextMonth) onChange?.('');
    }

    return (
        <span className={cn('flex min-w-0 gap-2', className)}>
            <select
                {...props} ref={field} aria-label={props['aria-label'] ?? (props.id || props['aria-labelledby'] ? undefined : 'Bulan')}
                className={cn(FORM_INPUT_CLASS, 'w-auto min-w-0 flex-auto rounded-full border-line px-4 pr-9')}
                required={required || !!year} aria-required={(required || !!year) || undefined} disabled={disabled} value={month}
                onChange={(event) => update(year, event.target.value)}
            >
                <option value="" disabled={required}>Bulan</option>
                {MONTHS.map((label, index) => (
                    <option key={label} value={String(index + 1).padStart(2, '0')}>{label}</option>
                ))}
            </select>
            <select
                aria-label={yearAriaLabel}
                className={cn(FORM_INPUT_CLASS, 'w-auto rounded-full border-line px-4 pr-9')}
                required={required || !!month} aria-required={(required || !!month) || undefined} disabled={disabled} value={year}
                onChange={(event) => update(event.target.value, month)}
            >
                <option value="" disabled={required}>Tahun</option>
                {Array.from({ length: last - first + 1 }, (_, index) => {
                    const option = String(first + index).padStart(4, '0');
                    return <option key={option}>{option}</option>;
                })}
            </select>
            {name && <input type="hidden" name={name} value={year && month ? draft : ''} disabled={disabled} />}
        </span>
    );
}

export interface RupiahInputProps
    extends Omit<InputHTMLAttributes<HTMLInputElement>, 'value' | 'onChange' | 'type' | 'inputMode'> {
    value: string;
    onValueChange: (rawNumeric: string) => void;
}

export const RupiahInput = forwardRef<HTMLInputElement, RupiahInputProps>(
    function RupiahInput(
        {
            value,
            onValueChange,
            onFocus,
            onBlur,
            className = '',
            autoComplete = 'off',
            ...rest
        },
        ref,
    ) {
        const inputRef = useRef<HTMLInputElement | null>(null);
        const focusedRef = useRef(false);
        const pendingCaretRef = useRef<number | null>(null);
        const lastEmittedRef = useRef(normalizeRupiahInputValue(value));
        const [display, setDisplay] = useState(() => formatRupiahInputLive(value));

        const assignRef = (node: HTMLInputElement | null) => {
            inputRef.current = node;
            if (typeof ref === 'function') {
                ref(node);
            } else if (ref) {
                ref.current = node;
            }
        };

        useLayoutEffect(() => {
            const propNormalized = normalizeRupiahInputValue(value);
            if (!focusedRef.current || propNormalized !== lastEmittedRef.current) {
                lastEmittedRef.current = propNormalized;
                const nextDisplay = formatRupiahInputLive(value);
                setDisplay((prev) => (prev === nextDisplay ? prev : nextDisplay));
            }
        }, [value]);

        useLayoutEffect(() => {
            if (
                pendingCaretRef.current !== null &&
                inputRef.current &&
                document.activeElement === inputRef.current
            ) {
                const pos = Math.min(pendingCaretRef.current, inputRef.current.value.length);
                inputRef.current.setSelectionRange(pos, pos);
                pendingCaretRef.current = null;
            }
        }, [display]);

        return (
            <input
                {...rest}
                ref={assignRef}
                type="text"
                inputMode="decimal"
                autoComplete={autoComplete}
                autoCorrect="off"
                autoCapitalize="none"
                spellCheck={false}
                className={cn(FORM_INPUT_CLASS, className)}
                value={display}
                onFocus={(event) => {
                    focusedRef.current = true;
                    onFocus?.(event);
                }}
                onChange={(event) => {
                    const inputEl = event.currentTarget;
                    const rawValue = inputEl.value;
                    const selectionEnd = inputEl.selectionEnd ?? rawValue.length;
                    const native = event.nativeEvent as InputEvent;
                    const inputType = native?.inputType ?? '';
                    const isDeletion =
                        inputType === 'deleteContentBackward' ||
                        inputType === 'deleteContentForward' ||
                        inputType === 'deleteByCut';
                    const isSingleTyping =
                        inputType === 'insertText' &&
                        typeof native.data === 'string' &&
                        native.data.length === 1 &&
                        native.data !== '.' &&
                        native.data !== ',';
                    const isInteractive = isDeletion || isSingleTyping;
                    const hasComma = rawValue.includes(',');
                    const prepared =
                        isInteractive && !hasComma ? rawValue.replace(/\./g, '') : rawValue;
                    const formatted = formatRupiahInputLive(prepared, {
                        preserveDecimalZeros:
                            isInteractive || (inputType === 'insertText' && native.data === ','),
                    });
                    const significantBefore = countSignificantInputChars(rawValue, selectionEnd);
                    pendingCaretRef.current = caretIndexForSignificantCount(formatted, significantBefore);

                    if (
                        formatted === display &&
                        inputRef.current &&
                        document.activeElement === inputRef.current
                    ) {
                        const pos = Math.min(pendingCaretRef.current, formatted.length);
                        inputRef.current.setSelectionRange(pos, pos);
                        pendingCaretRef.current = null;
                    }

                    const normalized = normalizeRupiahInputValue(formatted);
                    lastEmittedRef.current = normalized;
                    setDisplay(formatted);
                    onValueChange(normalized);
                }}
                onBlur={(event) => {
                    focusedRef.current = false;
                    pendingCaretRef.current = null;
                    const normalized = normalizeRupiahInputValue(display);
                    const formatted = formatRupiahInputLive(display);
                    lastEmittedRef.current = normalized;
                    setDisplay(formatted);
                    if (normalized !== normalizeRupiahInputValue(value)) {
                        onValueChange(normalized);
                    }
                    onBlur?.(event);
                }}
            />
        );
    },
);
