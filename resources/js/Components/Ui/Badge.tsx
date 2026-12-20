import type { HTMLAttributes, ReactNode } from 'react';

export type BadgeVariant = 'success' | 'warning' | 'info' | 'danger' | 'neutral';

const VARIANT_STYLES: Record<BadgeVariant, string> = {
    success: 'bg-success-bg text-success-text border border-success-text/20',
    warning: 'bg-warning-bg text-warning-text border border-warning-text/20',
    info: 'bg-info-bg text-info-text border border-info-text/20',
    danger: 'bg-danger-bg text-danger-text border border-danger-text/20',
    neutral: 'bg-white text-muted border border-line',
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
            ? 'inline-block rounded-md px-2.5 py-0.5 text-[11px] font-semibold tracking-wide uppercase'
            : 'inline-flex items-center gap-1.5 rounded-md px-2.5 py-0.5 text-[11px] font-semibold tracking-wide uppercase',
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
