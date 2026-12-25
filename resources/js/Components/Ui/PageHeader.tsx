import type { ReactNode } from 'react';
import AdminFlowTabs from '@/Components/Navigation/AdminFlowTabs';

export interface PageHeaderProps {
    eyebrow?: string;
    title: string;
    subtitle?: string;
    actions?: ReactNode;
}

export default function PageHeader({
    eyebrow,
    title,
    subtitle,
    actions,
}: PageHeaderProps) {
    return (
        <>
            <div className="mb-6 flex flex-wrap items-end justify-between gap-4">
                <div className="min-w-0">
                    {eyebrow && (
                        <div className="text-label uppercase text-primary">
                            {eyebrow}
                        </div>
                    )}
                    <h1 className="text-h1 text-ink">{title}</h1>
                    {subtitle && (
                        <p className="mt-1 max-w-2xl text-body text-muted">
                            {subtitle}
                        </p>
                    )}
                </div>
                {actions && <div className="flex flex-wrap items-center gap-2 sm:gap-3">{actions}</div>}
            </div>
            <AdminFlowTabs autoPlaced="after-header" />
        </>
    );
}
