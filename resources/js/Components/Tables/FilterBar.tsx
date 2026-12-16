import { useEffect, useState } from 'react';
import type { FormEvent, ReactNode } from 'react';
import AppLink from '@/Components/Navigation/AppLink';
import Icon from '@/Components/Ui/Icon';

export interface FilterTab {
    label: string;
    href: string;
    routeName?: string;
    active: boolean;
    count?: number | null;
}

export interface FilterBarProps {
    search: string;
    placeholder?: string;
    tabs?: FilterTab[];
    onSearchSubmit: (value: string) => void;
    children?: ReactNode;
}

export default function FilterBar({
    search,
    placeholder = 'Cari...',
    tabs = [],
    onSearchSubmit,
    children,
}: FilterBarProps) {
    const [query, setQuery] = useState(search);

    useEffect(() => {
        setQuery(search);
    }, [search]);

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        onSearchSubmit(query);
    };

    return (
        <div className="rounded-card border border-line bg-white p-3.5 shadow-card">
            <div className="flex flex-col gap-3 lg:flex-row lg:items-center">
                <form
                    onSubmit={handleSubmit}
                    role="search"
                    className="relative flex-1"
                >
                    <Icon
                        name="search"
                        className="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"
                    />
                    <input
                        type="search"
                        name="search"
                        value={query}
                        onChange={(event) => setQuery(event.target.value)}
                        placeholder={placeholder}
                        aria-label={placeholder}
                        className="h-10 w-full rounded-lg border border-line bg-slate-50 pl-10 pr-4 text-sm text-ink placeholder:text-muted/70 focus:border-primary focus:bg-white focus:ring-2 focus:ring-primary/20"
                    />
                    <button type="submit" className="sr-only">
                        Cari
                    </button>
                </form>

                {tabs.length > 0 && (
                    <nav
                        className="flex shrink-0 items-center gap-1 rounded-lg border border-line/60 bg-slate-100 p-1"
                        aria-label="Filter status"
                    >
                        {tabs.map((tab) => (
                            <AppLink
                                key={tab.label}
                                href={tab.href}
                                routeName={tab.routeName}
                                preserveState
                                preserveScroll
                                aria-current={tab.active ? 'page' : undefined}
                                className={`whitespace-nowrap rounded-md px-3.5 py-1.5 text-xs font-semibold transition ${
                                    tab.active
                                        ? 'bg-white text-primary shadow-sm'
                                        : 'text-slate-600 hover:text-ink'
                                }`}
                            >
                                {tab.label}
                                {tab.count !== undefined && tab.count !== null
                                    ? ` (${tab.count})`
                                    : ''}
                            </AppLink>
                        ))}
                    </nav>
                )}
            </div>

            {children && <div className="mt-3">{children}</div>}
        </div>
    );
}
