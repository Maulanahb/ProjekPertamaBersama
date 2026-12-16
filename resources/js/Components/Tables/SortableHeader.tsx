import Icon from '@/Components/Ui/Icon';
import { cn } from '@/lib/utils';

export type SortDirection = 'asc' | 'desc';

export interface SortableHeaderProps {
    label: string;
    column: string;
    currentSort: string;
    currentDir: SortDirection;
    onSort: (column: string, nextDir: SortDirection) => void;
    align?: 'left' | 'right';
    defaultDir?: SortDirection;
    className?: string;
}

export default function SortableHeader({
    label,
    column,
    currentSort,
    currentDir,
    onSort,
    align = 'left',
    defaultDir,
    className,
}: SortableHeaderProps) {
    const isActive = currentSort === column;
    const initialDir: SortDirection =
        defaultDir ?? (column === 'created_at' ? 'desc' : 'asc');
    const nextDir: SortDirection = isActive
        ? currentDir === 'asc'
            ? 'desc'
            : 'asc'
        : initialDir;

    const iconName = isActive
        ? currentDir === 'asc'
            ? 'arrow-up'
            : 'arrow-down'
        : 'arrow-up-down';

    return (
        <th
            scope="col"
            aria-sort={
                isActive
                    ? currentDir === 'asc'
                        ? 'ascending'
                        : 'descending'
                    : undefined
            }
            className={cn(
                'whitespace-nowrap text-label uppercase text-muted',
                align === 'right' ? 'text-right' : 'text-left',
                className,
            )}
        >
            <button
                type="button"
                onClick={() => onSort(column, nextDir)}
                className={cn(
                    'group inline-flex items-center gap-1.5 rounded-md py-0.5 text-label uppercase transition hover:text-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary/30',
                    align === 'right' && 'flex-row-reverse',
                    isActive ? 'text-primary' : 'text-muted',
                )}
                title={`Urutkan ${label} (${nextDir === 'asc' ? 'naik' : 'turun'})`}
            >
                <span>{label}</span>
                <Icon
                    name={iconName}
                    className={cn(
                        'h-3.5 w-3.5 shrink-0 transition',
                        isActive
                            ? 'text-primary'
                            : 'text-muted/60 group-hover:text-primary',
                    )}
                />
            </button>
        </th>
    );
}
