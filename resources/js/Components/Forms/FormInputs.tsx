import { forwardRef, useEffect, useLayoutEffect, useRef, useState } from 'react';
import type {
    InputHTMLAttributes,
    ReactNode,
    TextareaHTMLAttributes,
} from 'react';
import Combobox from '@/Components/Ui/Combobox';
import Icon from '@/Components/Ui/Icon';
import {
    applyRupiahInputChange,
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
    clearable?: boolean;
    fallbackYear?: string;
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
    id, name, value, defaultValue = '', onChange, required, disabled, clearable = false, fallbackYear, className, contextLabel,
    'aria-label': ariaLabel, 'aria-labelledby': ariaLabelledBy,
}: MonthInputProps) {
    const [, draft, setDraft] = useCalendarField<HTMLInputElement>(value, defaultValue);
    const [year, month = ''] = draft.split('-');
    const center = Number(year || fallbackYear) || 2027;
    const first = Math.max(1, Math.min(2024, center - 3));
    const last = Math.min(9999, Math.max(2030, center + 3));
    const yearContext = contextLabel?.trim() || ariaLabel?.trim();
    const yearAriaLabel = yearContext
        ? `Tahun ${yearContext}${required ? ' (wajib diisi)' : ''}`
        : (required ? 'Tahun (wajib diisi)' : 'Tahun');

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
                    aria-label={yearAriaLabel}
                    className="h-9 rounded-[20px] py-1 text-xs leading-tight tabular-nums"
                />
            </span>
            {name && <input type="hidden" name={name} value={year && month ? draft : ''} disabled={disabled} />}
        </span>
    );
}

export interface RupiahInputProps
    extends Omit<InputHTMLAttributes<HTMLInputElement>, 'value' | 'defaultValue' | 'onChange' | 'type' | 'inputMode'> {
    value: string | number | null | undefined;
    onValueChange: (rawNumeric: string, formattedDisplay?: string) => void;
    allowDecimal?: boolean;
    allowNegative?: boolean;
    maxDecimals?: number;
}

function normalizeSignedRupiah(raw: string | number | null | undefined, allowNegative: boolean): string {
    const str = String(raw ?? '').trim();
    if (!str) {
        return '';
    }
    const isNeg = allowNegative && str.startsWith('-');
    const body = normalizeRupiahInputValue(isNeg ? str.slice(1) : str);
    if (!body) {
        return isNeg ? '-' : '';
    }
    return isNeg ? `-${body}` : body;
}

function formatSignedRupiahLive(raw: string | number | null | undefined, allowNegative: boolean): string {
    const str = String(raw ?? '').trim();
    if (!str) {
        return '';
    }
    const isNeg = allowNegative && str.startsWith('-');
    const body = formatRupiahInputLive(isNeg ? str.slice(1) : str);
    if (!body) {
        return isNeg ? '-' : '';
    }
    return isNeg ? `-${body}` : body;
}

export const RupiahInput = forwardRef<HTMLInputElement, RupiahInputProps>(
    function RupiahInput(
        {
            value,
            onValueChange,
            allowDecimal = true,
            allowNegative = false,
            name,
            disabled,
            onFocus,
            onBlur,
            onBeforeInput,
            onPaste,
            className = '',
            autoComplete = 'off',
            ...rest
        },
        ref,
    ) {
        const inputRef = useRef<HTMLInputElement | null>(null);
        const focusedRef = useRef(false);
        const pendingCaretRef = useRef<number | null>(null);
        const preEditRangeRef = useRef<{ start: number; end: number } | null>(null);
        const stringValue = value === null || value === undefined ? '' : String(value);
        const lastEmittedRef = useRef(normalizeSignedRupiah(stringValue, allowNegative));
        const [display, setDisplay] = useState(() => formatSignedRupiahLive(stringValue, allowNegative));

        const capturePreEditRange = (el: HTMLInputElement) => {
            if (el.selectionStart !== null && el.selectionEnd !== null) {
                preEditRangeRef.current = { start: el.selectionStart, end: el.selectionEnd };
            }
        };

        const assignRef = (node: HTMLInputElement | null) => {
            inputRef.current = node;
            if (typeof ref === 'function') {
                ref(node);
            } else if (ref) {
                ref.current = node;
            }
        };

        useLayoutEffect(() => {
            const propNormalized = normalizeSignedRupiah(stringValue, allowNegative);
            if (!focusedRef.current || propNormalized !== lastEmittedRef.current) {
                lastEmittedRef.current = propNormalized;
                const nextDisplay = formatSignedRupiahLive(stringValue, allowNegative);
                setDisplay((prev) => (prev === nextDisplay ? prev : nextDisplay));
            }
        }, [stringValue, allowNegative]);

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

        const hiddenValue = normalizeSignedRupiah(display, allowNegative);

        return (
            <>
                <input
                    {...rest}
                    ref={assignRef}
                    type="text"
                    inputMode={allowDecimal ? 'decimal' : 'numeric'}
                    autoComplete={autoComplete}
                    autoCorrect="off"
                    autoCapitalize="none"
                    spellCheck={false}
                    disabled={disabled}
                    className={cn(FORM_INPUT_CLASS, 'tabular-nums', className)}
                    value={display}
                    onFocus={(event) => {
                        focusedRef.current = true;
                        onFocus?.(event);
                    }}
                    onBeforeInput={(event) => {
                        capturePreEditRange(event.currentTarget);
                        onBeforeInput?.(event);
                    }}
                    onPaste={(event) => {
                        capturePreEditRange(event.currentTarget);
                        onPaste?.(event);
                    }}
                    onChange={(event) => {
                        const inputEl = event.currentTarget;
                        const rawValue = inputEl.value;
                        const selectionEnd = inputEl.selectionEnd ?? rawValue.length;
                        const native = event.nativeEvent as InputEvent;
                        const preEditRange = preEditRangeRef.current;
                        preEditRangeRef.current = null;

                        const isNegative = allowNegative && rawValue.trimStart().startsWith('-');
                        const prevHadMinus = allowNegative && display.startsWith('-');
                        const cleanPrev = prevHadMinus ? display.slice(1) : display;
                        const cleanRaw = isNegative ? rawValue.replace(/^\s*-/, '') : rawValue;
                        const minusShift = isNegative ? rawValue.indexOf('-') + 1 : 0;
                        const adjustedSelectionEnd = Math.max(0, selectionEnd - minusShift);
                        const adjustedPreRange =
                            preEditRange && prevHadMinus
                                ? {
                                      start: Math.max(0, preEditRange.start - 1),
                                      end: Math.max(0, preEditRange.end - 1),
                                  }
                                : preEditRange;

                        const { display: coreFormatted, normalized: coreNormalized, caret: coreCaret } =
                            applyRupiahInputChange(
                                cleanPrev,
                                cleanRaw,
                                adjustedSelectionEnd,
                                native?.inputType ?? '',
                                typeof native?.data === 'string' ? native.data : null,
                                adjustedPreRange,
                            );

                        const formatted = isNegative
                            ? coreFormatted ? `-${coreFormatted}` : '-'
                            : coreFormatted;
                        const normalized = isNegative
                            ? coreNormalized ? `-${coreNormalized}` : ''
                            : coreNormalized;
                        const caret = isNegative ? coreCaret + 1 : coreCaret;

                        pendingCaretRef.current = caret;

                        if (
                            formatted === display &&
                            inputRef.current &&
                            document.activeElement === inputRef.current
                        ) {
                            const pos = Math.min(caret, formatted.length);
                            inputRef.current.setSelectionRange(pos, pos);
                            pendingCaretRef.current = null;
                        }

                        lastEmittedRef.current = normalized;
                        setDisplay(formatted);
                        onValueChange(normalized, formatted);
                    }}
                    onBlur={(event) => {
                        focusedRef.current = false;
                        pendingCaretRef.current = null;
                        preEditRangeRef.current = null;
                        const normalized = normalizeSignedRupiah(display, allowNegative);
                        const finalNormalized = normalized === '-' ? '' : normalized;
                        const formatted = formatSignedRupiahLive(finalNormalized, allowNegative);
                        lastEmittedRef.current = finalNormalized;
                        setDisplay(formatted);
                        if (finalNormalized !== normalizeSignedRupiah(stringValue, allowNegative)) {
                            onValueChange(finalNormalized, formatted);
                        }
                        onBlur?.(event);
                    }}
                />
                {name && (
                    <input
                        type="hidden"
                        name={name}
                        value={hiddenValue === '-' ? '' : hiddenValue}
                        disabled={disabled}
                    />
                )}
            </>
        );
    },
);
