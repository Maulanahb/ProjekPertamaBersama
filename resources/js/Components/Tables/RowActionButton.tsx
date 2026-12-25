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
        'border-outline bg-white text-slate-600 hover:border-primary hover:bg-primary/5 hover:text-primary',
    primary:
        'border-primary bg-primary/5 text-primary hover:border-primary-dark hover:bg-primary/15',
    success:
        'border-success-text bg-success-bg/60 text-success-text hover:bg-success-bg',
    danger: 'border-danger-text bg-danger-bg/60 text-danger-text hover:bg-danger-bg',
    warning:
        'border-amber-700 bg-amber-50 text-amber-800 hover:bg-amber-100',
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
        'relative inline-flex items-center justify-center rounded-lg border shadow-sm transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2',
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
