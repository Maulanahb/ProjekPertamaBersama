import { Link, usePage } from '@inertiajs/react';
import type { AriaAttributes, MouseEvent, ReactNode } from 'react';
import { shouldUseInertiaNavigation } from '@/lib/navigation';

export interface AppLinkProps extends AriaAttributes {
    href: string;
    routeName?: string | null;
    forceFullReload?: boolean;
    preserveScroll?: boolean;
    preserveState?: boolean;
    replace?: boolean;
    className?: string;
    title?: string;
    target?: string;
    rel?: string;
    download?: boolean | string;
    onClick?: (event: MouseEvent<Element>) => void;
    children: ReactNode;
}

export default function AppLink({
    href,
    routeName,
    forceFullReload = false,
    preserveScroll = false,
    preserveState = false,
    replace = false,
    className,
    title,
    target,
    rel,
    download,
    onClick,
    children,
    ...ariaProps
}: AppLinkProps) {
    const { migratedRoutes } = usePage().props;

    const mustFullReload =
        forceFullReload ||
        Boolean(download) ||
        (Boolean(target) && target !== '_self');

    const useInertia =
        !mustFullReload &&
        shouldUseInertiaNavigation(migratedRoutes, routeName, href);

    if (useInertia) {
        return (
            <Link
                href={href}
                preserveScroll={preserveScroll}
                preserveState={preserveState}
                replace={replace}
                className={className}
                title={title}
                onClick={onClick}
                {...ariaProps}
            >
                {children}
            </Link>
        );
    }

    return (
        <a
            href={href}
            className={className}
            title={title}
            target={target}
            rel={rel}
            download={download}
            onClick={onClick}
            {...ariaProps}
        >
            {children}
        </a>
    );
}
