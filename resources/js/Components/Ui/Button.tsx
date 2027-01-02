import type { ButtonHTMLAttributes, ReactNode } from 'react';
import AppLink from '@/Components/Navigation/AppLink';

type ButtonVariant = 'primary' | 'secondary' | 'outline' | 'danger';
type ButtonSize = 'sm' | 'md';

const VARIANT_CLASSES: Record<ButtonVariant, string> = {
    primary: 'bg-primary text-white shadow-card hover:bg-primary-dark',
    secondary: 'border border-mas-green/25 bg-mas-green-soft/75 text-mas-green-dark hover:bg-mas-green-soft',
    outline: 'border border-outline bg-white text-ink shadow-card hover:border-slate-300 hover:bg-surface-low',
    danger: 'border border-danger-border bg-white text-danger-text hover:bg-danger-bg',
};

const SIZE_CLASSES: Record<ButtonSize, string> = {
    sm: 'min-h-8 px-3 py-1.5 text-xs',
    md: 'min-h-9 px-3.5 py-2 text-sm',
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
        'inline-flex items-center justify-center gap-2 rounded-btn font-medium transition-[background-color,border-color,color,box-shadow,transform] duration-200 ease-[cubic-bezier(0.22,1,0.36,1)] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-secondary/40 focus-visible:ring-offset-1 active:scale-[0.985] disabled:cursor-not-allowed disabled:opacity-60',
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
