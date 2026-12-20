import type { CacheForOption, LinkPrefetchOption } from '@inertiajs/core';
import { Link, usePage } from '@inertiajs/react';
import type { AriaAttributes, MouseEvent, ReactNode } from 'react';
import {
    isSameInFlightGet,
    shouldUseInertiaNavigation,
} from '@/lib/navigation';

export interface AppLinkProps extends AriaAttributes {
    href: string;
    routeName?: string | null;
    forceFullReload?: boolean;
    preserveScroll?: boolean;
    preserveState?: boolean;
    replace?: boolean;
    prefetch?: boolean | LinkPrefetchOption | LinkPrefetchOption[];
    cacheFor?: CacheForOption | CacheForOption[];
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
    prefetch,
    cacheFor,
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

    const handleInertiaClick = (event: MouseEvent<Element>) => {
        if (isSameInFlightGet(href)) {
            event.preventDefault();
            return;
        }

        onClick?.(event);
    };

    if (useInertia) {
        return (
            <Link
                href={href}
                preserveScroll={preserveScroll}
                preserveState={preserveState}
                replace={replace}
                prefetch={prefetch}
                cacheFor={cacheFor}
                className={className}
                title={title}
                onClick={handleInertiaClick}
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
