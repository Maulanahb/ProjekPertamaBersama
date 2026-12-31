import * as PopoverPrimitive from '@radix-ui/react-popover';
import { Command } from 'cmdk';
import { useState } from 'react';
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
    required?: boolean;
    'aria-required'?: boolean;
    'aria-invalid'?: boolean;
    'aria-describedby'?: string;
    value: string;
    options: ComboboxOption[];
    onValueChange: (value: string) => void;
    onSearchChange?: (query: string) => void;
    placeholder?: string;
    searchPlaceholder?: string;
    emptyText?: string;
    loading?: boolean;
    disabled?: boolean;
    shouldFilter?: boolean;
    matchKeywordsOnly?: boolean;
    className?: string;
}

export default function Combobox({
    id,
    required = false,
    'aria-required': ariaRequired,
    'aria-invalid': invalid,
    'aria-describedby': describedBy,
    value,
    options,
    onValueChange,
    onSearchChange,
    placeholder = 'Pilih item...',
    searchPlaceholder = 'Cari...',
    emptyText = 'Data tidak ditemukan.',
    loading = false,
    disabled = false,
    shouldFilter = true,
    matchKeywordsOnly = false,
    className,
}: ComboboxProps) {
    const [open, setOpen] = useState(false);
    const [search, setSearch] = useState('');

    const selected = options.find((option) => option.value === value);

    const query = search.trim().toLowerCase().replace(/\s+/g, ' ');
    const visibleOptions = matchKeywordsOnly && query
        ? options.filter(option => option.keywords?.toLowerCase().replace(/\s+/g, ' ').includes(query))
        : options;

    const changeOpen = (next: boolean) => {
        setOpen(next);
        if (!next && matchKeywordsOnly) setSearch('');
    };

    const handleSearchChange = (next: string) => {
        setSearch(next);
        onSearchChange?.(next);
    };

    return (
        <PopoverPrimitive.Root open={open} onOpenChange={changeOpen}>
            <PopoverPrimitive.Trigger asChild>
                <button
                    id={id}
                    type="button"
                    role="combobox"
                    aria-expanded={open}
                    aria-required={required || ariaRequired ? true : undefined}
                    aria-invalid={invalid}
                    aria-describedby={describedBy}
                    disabled={disabled}
                    className={cn(
                        'flex w-full items-center justify-between gap-2 rounded-full border border-line bg-white px-4 py-2 text-left text-sm text-ink shadow-card transition-colors hover:border-sage-teal/60 focus:border-sage-teal focus:outline-none focus:ring-2 focus:ring-sage-teal/20 disabled:cursor-not-allowed disabled:bg-surface-low disabled:text-muted',
                        className,
                    )}
                >
                    <span
                        className={cn(
                            'truncate',
                            !selected && 'text-muted',
                        )}
                    >
                        {selected ? selected.label : placeholder}
                    </span>
                    <Icon
                        name="chevrons-up-down"
                        className="h-4 w-4 shrink-0 text-muted"
                    />
                </button>
            </PopoverPrimitive.Trigger>

            <PopoverPrimitive.Portal>
                <PopoverPrimitive.Content
                    align="start"
                    sideOffset={4}
                    className="z-50 w-[var(--radix-popover-trigger-width)] min-w-[240px] rounded-2xl border border-line bg-white p-2 shadow-popover"
                >
                    <Command shouldFilter={shouldFilter && !matchKeywordsOnly}>
                        <div className="flex items-center gap-2 border-b border-line px-2.5 pb-2 pt-1">
                            <Icon
                                name="search"
                                className="h-4 w-4 shrink-0 text-muted"
                            />
                            <Command.Input
                                value={search}
                                onValueChange={handleSearchChange}
                                placeholder={searchPlaceholder}
                                className="w-full border-0 bg-transparent p-0 text-sm text-ink placeholder:text-muted focus:outline-none focus:ring-0"
                            />
                            {loading && (
                                <Icon
                                    name="loader"
                                    className="h-4 w-4 shrink-0 animate-spin text-primary"
                                />
                            )}
                        </div>

                        <Command.List className="mt-1 max-h-60 overflow-y-auto overscroll-contain">
                            <Command.Empty className="px-3 py-6 text-center text-small text-muted">
                                {loading ? 'Memuat data...' : emptyText}
                            </Command.Empty>
                            {visibleOptions.map((option) => {
                                const isSelected = option.value === value;
                                return (
                                    <Command.Item
                                        key={option.value}
                                        value={matchKeywordsOnly ? `sku-${option.value}` : `${option.label} ${option.description ?? ''} ${option.keywords ?? ''}`}
                                        onSelect={() => {
                                            onValueChange(option.value);
                                            changeOpen(false);
                                        }}
                                        className={cn(
                                            'flex cursor-pointer items-center justify-between gap-2 rounded-xl px-3 py-2.5 text-sm transition aria-selected:bg-lime-tint aria-selected:text-pine-dark',
                                            isSelected
                                                ? 'bg-lime-tint font-semibold text-pine-dark'
                                                : 'text-ink hover:bg-surface-low',
                                        )}
                                    >
                                        <div className="min-w-0">
                                            <div className="truncate">
                                                {option.label}
                                            </div>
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
                                    </Command.Item>
                                );
                            })}
                        </Command.List>
                    </Command>
                </PopoverPrimitive.Content>
            </PopoverPrimitive.Portal>
        </PopoverPrimitive.Root>
    );
}
