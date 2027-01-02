import * as PopoverPrimitive from '@radix-ui/react-popover';
import { useEffect, useId, useMemo, useRef, useState, type KeyboardEvent } from 'react';
import Icon from '@/Components/Ui/Icon';
import { cn } from '@/lib/utils';

export interface ComboboxOption {
    value: string;
    label: string;
    description?: string;
    keywords?: string;
}

export interface ComboboxProps {
    id?: string;
    name?: string;
    value: string;
    options: ComboboxOption[];
    onValueChange: (value: string) => void;
    onSearchChange?: (query: string) => void;
    placeholder?: string;
    searchPlaceholder?: string;
    emptyText?: string;
    loading?: boolean;
    disabled?: boolean;
    required?: boolean;
    clearable?: boolean;
    hideSearchIcon?: boolean;
    shouldFilter?: boolean;
    matchKeywordsOnly?: boolean;
    className?: string;
    'aria-label'?: string;
    'aria-labelledby'?: string;
    'aria-invalid'?: boolean;
    'aria-describedby'?: string;
}

export default function Combobox({
    id,
    name,
    value,
    options,
    onValueChange,
    onSearchChange,
    placeholder = 'Ketik untuk mencari...',
    searchPlaceholder,
    emptyText = 'Data tidak ditemukan.',
    loading = false,
    disabled = false,
    required = false,
    clearable = false,
    hideSearchIcon = false,
    shouldFilter = true,
    matchKeywordsOnly = false,
    className,
    'aria-label': ariaLabel,
    'aria-labelledby': ariaLabelledBy,
    'aria-invalid': ariaInvalid,
    'aria-describedby': ariaDescribedBy,
}: ComboboxProps) {
    const listboxId = useId();
    const wrapperRef = useRef<HTMLDivElement>(null);
    const inputRef = useRef<HTMLInputElement>(null);
    const listRef = useRef<HTMLDivElement>(null);

    const [open, setOpen] = useState(false);
    const [isTyping, setIsTyping] = useState(false);
    const [search, setSearch] = useState('');
    const [activeIndex, setActiveIndex] = useState(0);
    const [insideDialog, setInsideDialog] = useState(false);

    const selected = useMemo(
        () =>
            value === ''
                ? null
                : (options.find((option) => option.value === value) ?? null),
        [options, value],
    );

    const normalizedQuery = search.trim().toLowerCase().replace(/\s+/g, ' ');

    const visibleOptions = useMemo(() => {
        if (!isTyping || !normalizedQuery || (!shouldFilter && !matchKeywordsOnly)) {
            return options;
        }
        const tokens = normalizedQuery.split(' ').filter(Boolean);
        return options.filter((option) => {
            const haystack = matchKeywordsOnly
                ? (option.keywords ?? '').toLowerCase().replace(/\s+/g, ' ')
                : `${option.label} ${option.description ?? ''} ${option.keywords ?? ''}`
                      .toLowerCase()
                      .replace(/\s+/g, ' ');
            return tokens.every((token) => haystack.includes(token));
        });
    }, [options, isTyping, normalizedQuery, shouldFilter, matchKeywordsOnly]);

    useEffect(() => {
        if (visibleOptions.length === 0) {
            setActiveIndex(-1);
            return;
        }
        const selectedIdx = visibleOptions.findIndex((o) => o.value === value);
        setActiveIndex((prev) => {
            if (isTyping) {
                return 0;
            }
            if (selectedIdx >= 0) {
                return selectedIdx;
            }
            return prev >= 0 && prev < visibleOptions.length ? prev : 0;
        });
    }, [visibleOptions, value, isTyping]);

    useEffect(() => {
        if (!open || activeIndex < 0 || !listRef.current) {
            return;
        }
        const activeEl = listRef.current.querySelector<HTMLElement>(
            `[data-option-index="${activeIndex}"]`,
        );
        activeEl?.scrollIntoView({ block: 'nearest' });
    }, [open, activeIndex]);

    const openDropdown = () => {
        if (disabled) {
            return;
        }
        setInsideDialog(Boolean(wrapperRef.current?.closest('[role="dialog"]')));
        setOpen(true);
    };

    const closeDropdown = () => {
        setOpen(false);
        setIsTyping(false);
        setSearch('');
        if (onSearchChange && search !== '') {
            onSearchChange('');
        }
    };

    const selectOption = (option: ComboboxOption) => {
        onValueChange(option.value);
        setOpen(false);
        setIsTyping(false);
        setSearch('');
        if (onSearchChange) {
            onSearchChange('');
        }
    };

    const handleInputChange = (next: string) => {
        if (!open) {
            openDropdown();
        }
        setIsTyping(true);
        setSearch(next);
        setActiveIndex(0);
        onSearchChange?.(next);
    };

    const handleKeyDown = (event: KeyboardEvent<HTMLInputElement>) => {
        if (disabled) {
            return;
        }
        if (event.key === 'ArrowDown') {
            event.preventDefault();
            if (!open) {
                openDropdown();
                return;
            }
            if (visibleOptions.length > 0) {
                setActiveIndex((prev) => (prev + 1) % visibleOptions.length);
            }
            return;
        }
        if (event.key === 'ArrowUp') {
            event.preventDefault();
            if (!open) {
                openDropdown();
                return;
            }
            if (visibleOptions.length > 0) {
                setActiveIndex(
                    (prev) => (prev - 1 + visibleOptions.length) % visibleOptions.length,
                );
            }
            return;
        }
        if (event.key === 'Enter' && open) {
            if (activeIndex >= 0 && visibleOptions[activeIndex]) {
                event.preventDefault();
                selectOption(visibleOptions[activeIndex]);
            }
            return;
        }
        if (event.key === 'Escape' && open) {
            event.preventDefault();
            event.stopPropagation();
            closeDropdown();
            return;
        }
        if (event.key === 'Tab' && open) {
            closeDropdown();
        }
    };

    const displayValue = isTyping ? search : (selected?.label ?? '');
    const effectivePlaceholder = selected ? (searchPlaceholder ?? placeholder) : placeholder;
    const activeOptionId =
        open && activeIndex >= 0 && visibleOptions[activeIndex]
            ? `${listboxId}-opt-${activeIndex}`
            : undefined;

    const dropdownContent = (
        <PopoverPrimitive.Content
            align="start"
            sideOffset={4}
            onOpenAutoFocus={(event) => event.preventDefault()}
            onCloseAutoFocus={(event) => event.preventDefault()}
            onInteractOutside={(event) => {
                if (wrapperRef.current?.contains(event.target as Node)) {
                    event.preventDefault();
                }
            }}
            className="z-[60] w-[var(--radix-popover-trigger-width)] min-w-[220px] rounded-xl border border-line bg-white p-1.5 shadow-popover"
        >
            <div
                ref={listRef}
                id={listboxId}
                role="listbox"
                className="max-h-60 overflow-y-auto overscroll-contain"
            >
                {loading && visibleOptions.length === 0 ? (
                    <div className="flex items-center justify-center gap-2 px-3 py-5 text-center text-small text-muted">
                        <Icon name="loader" className="h-4 w-4 animate-spin text-primary" />
                        <span>Memuat data...</span>
                    </div>
                ) : visibleOptions.length === 0 ? (
                    <div className="px-3 py-5 text-center text-small text-muted">
                        {emptyText}
                    </div>
                ) : (
                    visibleOptions.map((option, index) => {
                        const isSelected = option.value === value;
                        const isActive = index === activeIndex;
                        return (
                            <button
                                key={option.value}
                                id={`${listboxId}-opt-${index}`}
                                type="button"
                                role="option"
                                aria-selected={isSelected}
                                data-option-index={index}
                                onMouseDown={(event) => {
                                    event.preventDefault();
                                }}
                                onMouseEnter={() => setActiveIndex(index)}
                                onClick={() => selectOption(option)}
                                className={cn(
                                    'flex w-full cursor-pointer items-center justify-between gap-2 rounded-lg px-2.5 py-2 text-left text-sm text-ink transition',
                                    isActive && 'bg-primary/10 text-primary',
                                    !isActive && 'hover:bg-surface-low',
                                )}
                            >
                                <div className="min-w-0">
                                    <div className="truncate font-medium">{option.label}</div>
                                    {option.description && (
                                        <div className="truncate text-xs text-muted">
                                            {option.description}
                                        </div>
                                    )}
                                </div>
                                {isSelected && (
                                    <Icon
                                        name="check-plain"
                                        className="h-4 w-4 shrink-0 text-primary"
                                    />
                                )}
                            </button>
                        );
                    })
                )}
            </div>
        </PopoverPrimitive.Content>
    );

    return (
        <PopoverPrimitive.Root
            open={open}
            onOpenChange={(next) => {
                if (next) {
                    openDropdown();
                } else {
                    closeDropdown();
                }
            }}
        >
            <PopoverPrimitive.Anchor asChild>
                <div ref={wrapperRef} className="relative w-full">
                    {!hideSearchIcon && (
                        <Icon
                            name="search"
                            className="pointer-events-none absolute left-3 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-muted"
                        />
                    )}
                    <input
                        ref={inputRef}
                        id={id}
                        type="text"
                        role="combobox"
                        autoComplete="off"
                        spellCheck={false}
                        disabled={disabled}
                        required={required && !value}
                        aria-expanded={open}
                        aria-autocomplete="list"
                        aria-controls={open ? listboxId : undefined}
                        aria-activedescendant={activeOptionId}
                        aria-label={ariaLabel}
                        aria-labelledby={ariaLabelledBy}
                        aria-invalid={ariaInvalid}
                        aria-describedby={ariaDescribedBy}
                        value={displayValue}
                        placeholder={effectivePlaceholder}
                        onFocus={(event) => {
                            openDropdown();
                            if (!isTyping && event.currentTarget.value) {
                                event.currentTarget.select();
                            }
                        }}
                        onClick={() => {
                            if (!open) {
                                openDropdown();
                            }
                        }}
                        onChange={(event) => handleInputChange(event.target.value)}
                        onKeyDown={handleKeyDown}
                        className={cn(
                            'flex w-full rounded-input border border-line bg-white py-2 pr-8 text-left text-body text-ink shadow-sm transition placeholder:text-muted hover:border-primary/40 focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20 disabled:cursor-not-allowed disabled:bg-slate-50 disabled:text-muted aria-[invalid=true]:border-danger-text',
                            hideSearchIcon ? 'pl-3' : 'pl-8',
                            className,
                        )}
                    />
                    {name && (
                        <input
                            type="hidden"
                            name={name}
                            value={value}
                            disabled={disabled}
                        />
                    )}
                    <div className="absolute right-1.5 top-1/2 flex -translate-y-1/2 items-center gap-0.5">
                        {loading ? (
                            <Icon
                                name="loader"
                                className="mr-1 h-3.5 w-3.5 animate-spin text-primary"
                            />
                        ) : (isTyping && search !== '') || (clearable && value !== '' && !disabled) ? (
                            <button
                                type="button"
                                tabIndex={-1}
                                aria-label="Bersihkan pilihan"
                                onMouseDown={(event) => event.preventDefault()}
                                onClick={() => {
                                    setSearch('');
                                    setIsTyping(false);
                                    onSearchChange?.('');
                                    if (clearable && value !== '') {
                                        onValueChange('');
                                    }
                                    inputRef.current?.focus();
                                }}
                                className="inline-flex h-6 w-6 items-center justify-center rounded text-muted hover:bg-surface-low hover:text-ink"
                            >
                                <Icon name="close" className="h-3.5 w-3.5" />
                            </button>
                        ) : (
                            <button
                                type="button"
                                tabIndex={-1}
                                disabled={disabled}
                                aria-label={open ? 'Tutup daftar pilihan' : 'Buka daftar pilihan'}
                                onMouseDown={(event) => event.preventDefault()}
                                onClick={() => {
                                    if (open) {
                                        closeDropdown();
                                    } else {
                                        openDropdown();
                                        inputRef.current?.focus();
                                    }
                                }}
                                className="inline-flex h-6 w-6 items-center justify-center rounded text-muted hover:bg-surface-low hover:text-ink disabled:pointer-events-none"
                            >
                                <Icon name="chevrons-up-down" className="h-3.5 w-3.5" />
                            </button>
                        )}
                    </div>
                </div>
            </PopoverPrimitive.Anchor>

            {open &&
                (insideDialog ? (
                    dropdownContent
                ) : (
                    <PopoverPrimitive.Portal>{dropdownContent}</PopoverPrimitive.Portal>
                ))}
        </PopoverPrimitive.Root>
    );
}
