import type { HTMLAttributes, ReactNode } from 'react';

export type BadgeVariant = 'success' | 'warning' | 'info' | 'danger' | 'neutral';

const VARIANT_STYLES: Record<BadgeVariant, string> = {
    success: 'bg-success-bg text-success-text',
    warning: 'bg-warning-bg text-warning-text',
    info: 'bg-info-bg text-info-text',
    danger: 'bg-danger-bg text-danger-text',
    neutral: 'bg-surface-low text-muted',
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
            ? 'inline-block rounded-full px-2.5 py-0.5 text-[11px] font-semibold tracking-wide'
            : 'inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-[11px] font-semibold tracking-wide',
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
