import type { HTMLAttributes, ReactNode } from 'react';

export type BadgeVariant = 'success' | 'warning' | 'info' | 'danger' | 'neutral';

const VARIANT_STYLES: Record<BadgeVariant, string> = {
    success: 'border border-emerald-200/80 bg-emerald-50 text-emerald-800',
    warning: 'border border-amber-200/80 bg-amber-50 text-amber-800',
    info: 'border border-line bg-surface-low text-mas-green-dark',
    danger: 'border border-red-200/80 bg-red-50 text-red-800',
    neutral: 'border border-line bg-surface-low/80 text-muted',
};

export interface BadgeProps extends HTMLAttributes<HTMLSpanElement> {
    variant?: BadgeVariant;
    children: ReactNode;
}

export default function Badge({
    variant = 'info',
    className = '',
    children,
    ...rest
}: BadgeProps) {
    const isPlainText =
        typeof children === 'string' || typeof children === 'number';
    const classes = [
        isPlainText
            ? 'inline-block rounded-full px-2.5 py-1 text-xs font-medium leading-tight'
            : 'inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-medium leading-tight',
        VARIANT_STYLES[variant],
        className,
    ]
        .filter(Boolean)
        .join(' ');

    return (
        <span className={classes} {...rest}>
            {children}
        </span>
    );
}
