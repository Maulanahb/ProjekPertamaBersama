import type { HTMLAttributes, ReactNode } from 'react';

export type BadgeVariant = 'success' | 'warning' | 'info' | 'danger' | 'neutral';

const VARIANT_STYLES: Record<BadgeVariant, string> = {
    success: 'border border-success-border/70 bg-success-bg text-success-text',
    warning: 'border border-warning-border/80 bg-warning-bg text-warning-text',
    info: 'border border-line bg-surface-low text-mas-green-dark',
    danger: 'border border-danger-border/80 bg-danger-bg text-danger-text',
    neutral: 'border border-line/80 bg-surface-low/80 text-muted',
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
            ? 'inline-block rounded-full px-2.5 py-0.5 text-xs font-medium'
            : 'inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-medium',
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
