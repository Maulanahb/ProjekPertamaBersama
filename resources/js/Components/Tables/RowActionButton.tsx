import type { MouseEventHandler } from 'react';
import AppLink from '@/Components/Navigation/AppLink';
import Icon from '@/Components/Ui/Icon';
import { cn } from '@/lib/utils';

export type RowActionTone =
    | 'neutral'
    | 'primary'
    | 'success'
    | 'danger'
    | 'warning';

export interface RowActionButtonProps {
    icon: string;
    label: string;
    text?: string;
    tone?: RowActionTone;
    href?: string;
    routeName?: string | null;
    onClick?: MouseEventHandler<HTMLButtonElement>;
    className?: string;
}

const TONE_CLASSES: Record<RowActionTone, string> = {
    neutral:
        'border-line bg-white text-muted hover:border-outline hover:bg-surface-low hover:text-ink',
    primary:
        'border-primary/25 bg-primary-soft/60 text-primary hover:border-primary/40 hover:bg-primary-soft',
    success:
        'border-success-border bg-success-bg/70 text-success-text hover:bg-success-bg',
    danger: 'border-danger-border bg-white text-danger-text hover:bg-danger-bg',
    warning:
        'border-warning-border bg-warning-bg/70 text-warning-text hover:bg-warning-bg',
};

export default function RowActionButton({
    icon,
    label,
    text,
    tone = 'neutral',
    href,
    routeName,
    onClick,
    className,
}: RowActionButtonProps) {
    const classes = cn(
        'relative inline-flex items-center justify-center rounded-btn border transition-colors duration-150 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-secondary/40 focus-visible:ring-offset-1',
        text
            ? 'min-h-8 gap-1 px-2.5 py-1 text-xs font-semibold [@media(pointer:coarse)]:min-h-11'
            : 'h-8 w-8 [@media(pointer:coarse)]:h-11 [@media(pointer:coarse)]:w-11',
        TONE_CLASSES[tone],
        className,
    );

    const content = (
        <>
            <Icon name={icon} className="h-4 w-4" />
            {text ?? <span className="sr-only">{label}</span>}
        </>
    );

    if (href) {
        return (
            <AppLink
                href={href}
                routeName={routeName}
                title={label}
                aria-label={label}
                className={classes}
            >
                {content}
            </AppLink>
        );
    }

    return (
        <button
            type="button"
            onClick={onClick}
            title={label}
            aria-label={label}
            className={classes}
        >
            {content}
        </button>
    );
}
