import * as DialogPrimitive from '@radix-ui/react-dialog';
import {
    createContext,
    useContext,
    useEffect,
    useMemo,
    useRef,
    type ComponentPropsWithoutRef,
    type MutableRefObject,
} from 'react';
import { cn } from '@/lib/utils';

interface DialogFocusContextValue {
    returnFocusRef: MutableRefObject<HTMLElement | null>;
    customCloseHandledRef: MutableRefObject<boolean>;
}

const DialogFocusContext = createContext<DialogFocusContextValue | null>(null);

function captureTriggerElement(): HTMLElement | null {
    if (typeof document === 'undefined') {
        return null;
    }

    const active = document.activeElement;
    if (
        !(active instanceof HTMLElement) ||
        active === document.body ||
        active === document.documentElement ||
        active.closest('[role="dialog"], [role="alertdialog"]')
    ) {
        return null;
    }

    return active;
}

function restoreFocusToElement(target: HTMLElement | null): void {
    if (!target || !target.isConnected) {
        return;
    }

    if (
        typeof document !== 'undefined' &&
        document.activeElement &&
        document.activeElement !== document.body &&
        document.activeElement !== document.documentElement
    ) {
        return;
    }

    target.focus();
}

export function Dialog({
    open,
    ...props
}: ComponentPropsWithoutRef<typeof DialogPrimitive.Root>) {
    const returnFocusRef = useRef<HTMLElement | null>(null);
    const customCloseHandledRef = useRef(false);
    const prevOpenRef = useRef<boolean | undefined>(false);

    // Tangkap pemicu fokus secara sinkron saat dialog state-driven terbuka
    // (baik saat mount dengan open=true maupun transisi open: false -> true).
    if (open === true && prevOpenRef.current !== true) {
        returnFocusRef.current = captureTriggerElement();
        customCloseHandledRef.current = false;
    }
    prevOpenRef.current = open;

    // Jika dialog state-driven di-unmount saat ditutup (mis. ConfirmDialog kondisional),
    // Radix onCloseAutoFocus tidak sempat berjalan sehingga fokus dipulihkan di cleanup.
    useEffect(() => {
        if (open !== true) {
            return;
        }

        return () => {
            const target = returnFocusRef.current;
            const customHandled = customCloseHandledRef.current;
            if (!target || customHandled) {
                return;
            }
            window.requestAnimationFrame(() => {
                restoreFocusToElement(target);
            });
        };
    }, [open]);

    const contextValue = useMemo<DialogFocusContextValue>(
        () => ({
            returnFocusRef,
            customCloseHandledRef,
        }),
        [],
    );

    return (
        <DialogFocusContext.Provider value={contextValue}>
            <DialogPrimitive.Root open={open} {...props} />
        </DialogFocusContext.Provider>
    );
}

export const DialogTrigger = DialogPrimitive.Trigger;
export const DialogPortal = DialogPrimitive.Portal;
export const DialogClose = DialogPrimitive.Close;

export function DialogOverlay({
    className,
    ...props
}: ComponentPropsWithoutRef<typeof DialogPrimitive.Overlay>) {
    return (
        <DialogPrimitive.Overlay
            className={cn(
                'fixed inset-0 z-50 overflow-hidden overscroll-contain bg-ink/40 backdrop-blur-sm',
                className,
            )}
            {...props}
        />
    );
}

export function DialogContent({
    className,
    children,
    'aria-modal': ariaModal = true,
    onCloseAutoFocus,
    ...props
}: ComponentPropsWithoutRef<typeof DialogPrimitive.Content>) {
    const focusContext = useContext(DialogFocusContext);

    return (
        <DialogPortal>
            <DialogOverlay />
            <DialogPrimitive.Content
                aria-modal={ariaModal}
                onCloseAutoFocus={(event) => {
                    onCloseAutoFocus?.(event);

                    if (event.defaultPrevented) {
                        if (focusContext) {
                            focusContext.customCloseHandledRef.current = true;
                            focusContext.returnFocusRef.current = null;
                        }
                        return;
                    }

                    const target = focusContext?.returnFocusRef.current ?? null;
                    if (target && target.isConnected) {
                        event.preventDefault();
                        if (focusContext) {
                            focusContext.customCloseHandledRef.current = true;
                            focusContext.returnFocusRef.current = null;
                        }
                        target.focus();
                    }
                }}
                className={cn(
                    'fixed left-1/2 top-1/2 z-50 w-[calc(100%-2rem)] max-w-lg -translate-x-1/2 -translate-y-1/2 overflow-x-hidden max-h-[calc(100dvh-2rem)] overflow-y-auto overscroll-contain rounded-2xl border border-line bg-white p-6 shadow-modal focus:outline-none',
                    className,
                )}
                {...props}
            >
                {children}
            </DialogPrimitive.Content>
        </DialogPortal>
    );
}

export function DialogTitle({
    className,
    ...props
}: ComponentPropsWithoutRef<typeof DialogPrimitive.Title>) {
    return (
        <DialogPrimitive.Title
            className={cn('font-display text-xl font-bold text-ink', className)}
            {...props}
        />
    );
}

export function DialogDescription({
    className,
    ...props
}: ComponentPropsWithoutRef<typeof DialogPrimitive.Description>) {
    return (
        <DialogPrimitive.Description
            className={cn('text-sm leading-relaxed text-muted', className)}
            {...props}
        />
    );
}
