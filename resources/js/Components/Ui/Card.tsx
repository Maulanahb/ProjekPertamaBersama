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
        'rounded-card border border-line bg-surface-bright shadow-card',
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
