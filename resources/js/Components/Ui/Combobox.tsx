import * as PopoverPrimitive from '@radix-ui/react-popover';
import {
    useEffect,
    useId,
    useMemo,
    useRef,
    useState,
    type KeyboardEvent,
} from 'react';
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
    'aria-required'?: boolean;
    'aria-invalid'?: boolean;
    'aria-describedby'?: string;
}

function normalizeSearchText(text: string): string {
    return text.trim().toLowerCase().replace(/\s+/g, ' ');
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
    'aria-required': ariaRequired,
    'aria-invalid': ariaInvalid,
    'aria-describedby': ariaDescribedBy,
}: ComboboxProps) {
    const reactId = useId();
    const listId = `${reactId}-listbox`;
    const wrapperRef = useRef<HTMLDivElement>(null);
    const inputRef = useRef<HTMLInputElement>(null);
    const listRef = useRef<HTMLUListElement>(null);

    const [open, setOpen] = useState(false);
    const [isTyping, setIsTyping] = useState(false);
    const [query, setQuery] = useState('');
    const [activeIndex, setActiveIndex] = useState(0);
    const [insideDialog, setInsideDialog] = useState(false);

    const selected = useMemo(
        () =>
            value === ''
                ? null
                : (options.find((option) => option.value === value) ?? null),
        [options, value],
    );

    const visibleOptions = useMemo(() => {
        const normalizedQuery = isTyping ? normalizeSearchText(query) : '';
        if (!normalizedQuery || (!shouldFilter && !matchKeywordsOnly)) {
            return options;
        }
        const tokens = normalizedQuery.split(' ').filter(Boolean);
        return options.filter((option) => {
            const haystack = matchKeywordsOnly
                ? normalizeSearchText(option.keywords ?? '')
                : normalizeSearchText(
                      `${option.label} ${option.description ?? ''} ${option.keywords ?? ''}`,
                  );
            return tokens.every((token) => haystack.includes(token));
        });
    }, [isTyping, matchKeywordsOnly, options, query, shouldFilter]);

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

    const openMenu = () => {
        if (disabled) {
            return;
        }
        setInsideDialog(Boolean(wrapperRef.current?.closest('[role="dialog"]')));
        const selectedIndex = visibleOptions.findIndex((o) => o.value === value);
        setActiveIndex(selectedIndex >= 0 ? selectedIndex : visibleOptions.length > 0 ? 0 : -1);
        setOpen(true);
    };

    const closeMenu = () => {
        setOpen(false);
        setIsTyping(false);
        setQuery('');
        if (onSearchChange && query !== '') {
            onSearchChange('');
        }
    };

    const selectOption = (option: ComboboxOption) => {
        onValueChange(option.value);
        setOpen(false);
        setIsTyping(false);
        setQuery('');
        if (onSearchChange) {
            onSearchChange('');
        }
        inputRef.current?.focus({ preventScroll: true });
    };

    const handleInputChange = (next: string) => {
        if (!open) {
            openMenu();
        }
        setIsTyping(true);
        setQuery(next);
        setActiveIndex(0);
        onSearchChange?.(next);
    };

    const handleKeyDown = (event: KeyboardEvent<HTMLInputElement>) => {
        if (disabled || event.nativeEvent.isComposing) {
            return;
        }
        if (event.key === 'ArrowDown') {
            event.preventDefault();
            if (!open) {
                openMenu();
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
                openMenu();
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
            event.preventDefault();
            if (activeIndex >= 0 && visibleOptions[activeIndex]) {
                selectOption(visibleOptions[activeIndex]);
            }
            return;
        }
        if (event.key === 'Escape' && open) {
            event.preventDefault();
            event.stopPropagation();
            closeMenu();
            return;
        }
        if (event.key === 'Tab' && open) {
            closeMenu();
        }
    };

    const inputValue = isTyping ? query : (selected?.label ?? '');
    const activeOptionId =
        open && activeIndex >= 0 && visibleOptions[activeIndex]
            ? `${listId}-option-${activeIndex}`
            : undefined;
    const effectivePlaceholder = open && isTyping
        ? (searchPlaceholder ?? placeholder)
        : placeholder;
    const showClear =
        !disabled && ((isTyping && query !== '') || ((clearable || !required) && value !== ''));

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
            className="z-[60] w-[var(--radix-popover-trigger-width)] min-w-[220px] rounded-2xl border border-line bg-white p-1.5 shadow-popover"
        >
            <ul
                ref={listRef}
                id={listId}
                role="listbox"
                className="max-h-60 overflow-y-auto overscroll-contain"
            >
                {loading && visibleOptions.length === 0 ? (
                    <li
                        role="presentation"
                        className="flex items-center justify-center gap-2 px-3 py-5 text-center text-small text-muted"
                    >
                        <Icon name="loader" className="h-4 w-4 animate-spin text-primary" />
                        <span>Memuat data...</span>
                    </li>
                ) : visibleOptions.length === 0 ? (
                    <li
                        role="presentation"
                        className="px-3 py-5 text-center text-small text-muted"
                    >
                        {emptyText}
                    </li>
                ) : (
                    visibleOptions.map((option, index) => {
                        const isSelected = option.value === value;
                        const isActive = index === activeIndex;
                        return (
                            <li
                                key={`${option.value}-${index}`}
                                id={`${listId}-option-${index}`}
                                data-option-index={index}
                                role="option"
                                aria-selected={isSelected}
                                onMouseEnter={() => setActiveIndex(index)}
                                onMouseDown={(event) => {
                                    event.preventDefault();
                                    selectOption(option);
                                }}
                                className={cn(
                                    'flex cursor-pointer items-center justify-between gap-2 rounded-xl px-3 py-2 text-sm transition',
                                    isActive
                                        ? 'bg-lime-tint text-pine-dark'
                                        : isSelected
                                          ? 'bg-lime-tint/70 font-semibold text-pine-dark'
                                          : 'text-ink hover:bg-surface-low',
                                    isSelected && 'font-semibold',
                                )}
                            >
                                <div className="min-w-0">
                                    <div className="truncate">{option.label}</div>
                                    {option.description && (
                                        <div className="truncate text-xs text-muted">
                                            {option.description}
                                        </div>
                                    )}
                                </div>
                                {isSelected && (
                                    <Icon
                                        name="check-plain"
                                        className="h-4 w-4 shrink-0 text-pine-dark"
                                    />
                                )}
                            </li>
                        );
                    })
                )}
            </ul>
        </PopoverPrimitive.Content>
    );

    return (
        <PopoverPrimitive.Root
            open={open}
            onOpenChange={(next) => {
                if (next) {
                    openMenu();
                } else {
                    closeMenu();
                }
            }}
        >
            <PopoverPrimitive.Anchor asChild>
                <div
                    ref={wrapperRef}
                    className={cn(
                        'relative flex w-full items-center gap-1.5 rounded-full border bg-white px-3.5 py-2 text-sm text-ink shadow-card transition-colors',
                        ariaInvalid
                            ? 'border-danger-text focus-within:border-danger-text focus-within:ring-2 focus-within:ring-danger-text/20'
                            : 'border-line hover:border-sage-teal/60 focus-within:border-sage-teal focus-within:ring-2 focus-within:ring-sage-teal/20',
                        disabled && 'cursor-not-allowed bg-surface-low text-muted hover:border-line',
                        className,
                    )}
                >
                    {!hideSearchIcon && (
                        <Icon
                            name="search"
                            className="h-3.5 w-3.5 shrink-0 text-muted"
                        />
                    )}
                    <input
                        ref={inputRef}
                        id={id}
                        type="text"
                        role="combobox"
                        aria-autocomplete="list"
                        aria-expanded={open}
                        aria-controls={open ? listId : undefined}
                        aria-activedescendant={activeOptionId}
                        aria-label={ariaLabel}
                        aria-labelledby={ariaLabelledBy}
                        aria-required={required || ariaRequired ? true : undefined}
                        aria-invalid={ariaInvalid}
                        aria-describedby={ariaDescribedBy}
                        autoComplete="off"
                        autoCorrect="off"
                        autoCapitalize="none"
                        spellCheck={false}
                        disabled={disabled}
                        required={required && !value}
                        value={inputValue}
                        placeholder={effectivePlaceholder}
                        onFocus={(event) => {
                            if (!isTyping && selected) {
                                event.currentTarget.select();
                            }
                        }}
                        onClick={() => {
                            if (!open) {
                                openMenu();
                            }
                        }}
                        onChange={(event) => handleInputChange(event.target.value)}
                        onKeyDown={handleKeyDown}
                        onBlur={() => {
                            if (open) {
                                closeMenu();
                            } else if (isTyping) {
                                setIsTyping(false);
                                setQuery('');
                            }
                        }}
                        className="w-full min-w-0 border-0 bg-transparent p-0 text-inherit placeholder:text-muted focus:outline-none focus:ring-0 disabled:cursor-not-allowed"
                    />
                    {name && (
                        <input
                            type="hidden"
                            name={name}
                            value={value}
                            disabled={disabled}
                        />
                    )}
                    {loading && (
                        <Icon
                            name="loader"
                            className="h-4 w-4 shrink-0 animate-spin text-primary"
                        />
                    )}
                    {showClear && (
                        <button
                            type="button"
                            tabIndex={-1}
                            aria-label="Hapus pilihan"
                            onMouseDown={(event) => event.preventDefault()}
                            onClick={() => {
                                setQuery('');
                                setIsTyping(false);
                                onSearchChange?.('');
                                if ((clearable || !required) && value !== '') {
                                    onValueChange('');
                                }
                                closeMenu();
                                inputRef.current?.focus({ preventScroll: true });
                            }}
                            className="inline-flex h-5 w-5 shrink-0 items-center justify-center rounded-full text-muted transition-colors hover:bg-surface-low hover:text-ink"
                        >
                            <Icon name="close" className="h-3.5 w-3.5" />
                        </button>
                    )}
                    <button
                        type="button"
                        tabIndex={-1}
                        disabled={disabled}
                        aria-label={open ? 'Tutup daftar pilihan' : 'Tampilkan daftar pilihan'}
                        onMouseDown={(event) => event.preventDefault()}
                        onClick={() => {
                            if (open) {
                                closeMenu();
                            } else {
                                inputRef.current?.focus({ preventScroll: true });
                                openMenu();
                            }
                        }}
                        className="inline-flex h-5 w-5 shrink-0 items-center justify-center rounded-full text-muted transition-colors hover:text-ink disabled:pointer-events-none"
                    >
                        <Icon name="chevrons-up-down" className="h-4 w-4" />
                    </button>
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
