import type { ButtonHTMLAttributes, ReactNode } from 'react';
import AppLink from '@/Components/Navigation/AppLink';

type ButtonVariant = 'primary' | 'secondary' | 'outline' | 'danger';
type ButtonSize = 'sm' | 'md';

const VARIANT_CLASSES: Record<ButtonVariant, string> = {
    primary: 'bg-primary text-white hover:bg-primary-dark',
    secondary: 'border border-primary bg-primary-soft text-primary-dark hover:bg-primary-soft/80',
    outline: 'bg-white/70 backdrop-blur-md text-ink border border-outline hover:bg-surface-low',
    danger: 'border border-danger-text bg-danger-bg text-danger-text hover:bg-danger-text hover:text-white',
};

const SIZE_CLASSES: Record<ButtonSize, string> = {
    sm: 'min-h-8 px-3.5 py-1.5 text-xs',
    md: 'min-h-9 px-4 py-2 text-sm',
};

export interface ButtonProps extends ButtonHTMLAttributes<HTMLButtonElement> {
    variant?: ButtonVariant;
    size?: ButtonSize;
    href?: string;
    routeName?: string | null;
    loading?: boolean;
    loadingText?: string;
    children: ReactNode;
}

export default function Button({
    variant = 'primary',
    size = 'md',
    href,
    routeName,
    type = 'button',
    loading = false,
    loadingText = 'Memproses...',
    disabled = false,
    className = '',
    children,
    ...rest
}: ButtonProps) {
    const classes = [
        'inline-flex items-center justify-center gap-2 rounded-[20px] font-medium transition-colors duration-150 ease-out focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 active:scale-[0.99] disabled:cursor-not-allowed disabled:opacity-60',
        SIZE_CLASSES[size],
        VARIANT_CLASSES[variant],
        loading ? 'cursor-wait opacity-75 pointer-events-none' : '',
        className,
    ]
        .filter(Boolean)
        .join(' ');

    if (href) {
        return (
            <AppLink href={href} routeName={routeName} className={classes}>
                {children}
            </AppLink>
        );
    }

    return (
        <button
            type={type}
            disabled={disabled || loading}
            className={classes}
            {...rest}
        >
            {loading ? (
                <>
                    <svg
                        className="h-4 w-4 shrink-0 animate-spin text-current"
                        xmlns="http://www.w3.org/2000/svg"
                        fill="none"
                        viewBox="0 0 24 24"
                        aria-hidden="true"
                    >
                        <circle
                            className="opacity-25"
                            cx="12"
                            cy="12"
                            r="10"
                            stroke="currentColor"
                            strokeWidth="4"
                        />
                        <path
                            className="opacity-75"
                            fill="currentColor"
                            d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"
                        />
                    </svg>
                    <span>{loadingText}</span>
                </>
            ) : (
                <span className="inline-flex items-center gap-2">{children}</span>
            )}
        </button>
    );
}
