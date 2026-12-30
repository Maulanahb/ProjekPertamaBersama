import type { HTMLAttributes, ReactNode } from 'react';

export interface CardProps extends HTMLAttributes<HTMLDivElement> {
    padding?: boolean;
    children: ReactNode;
}

export default function Card({
    padding = true,
    className = '',
    children,
    ...rest
}: CardProps) {
    const classes = [
        'rounded-card border border-ink/[0.06] bg-surface-bright shadow-card',
        padding ? 'p-6' : '',
        className,
    ]
        .filter(Boolean)
        .join(' ');

    return (
        <div className={classes} {...rest}>
            {children}
        </div>
    );
}
