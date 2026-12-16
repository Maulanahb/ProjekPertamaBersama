import type {
    InputHTMLAttributes,
    ReactNode,
    TextareaHTMLAttributes,
} from 'react';

export const FORM_INPUT_CLASS =
    'block w-full rounded-input border border-line bg-white px-3 py-2.5 text-body text-ink placeholder:text-muted focus:border-primary focus:outline-none focus:ring-1 focus:ring-primary';

export const FORM_LABEL_CLASS =
    'mb-1.5 block text-label uppercase text-muted';

export interface FormFieldProps {
    htmlFor: string;
    label: string;
    required?: boolean;
    error?: string;
    children: ReactNode;
}

export function FormField({
    htmlFor,
    label,
    required = false,
    error,
    children,
}: FormFieldProps) {
    return (
        <div>
            <label htmlFor={htmlFor} className={FORM_LABEL_CLASS}>
                {label}{' '}
                {required && <span className="text-danger-text">*</span>}
            </label>
            {children}
            {error && (
                <p className="mt-1 text-small text-danger-text">{error}</p>
            )}
        </div>
    );
}

export function TextInput({
    className = '',
    ...rest
}: InputHTMLAttributes<HTMLInputElement>) {
    return <input className={`${FORM_INPUT_CLASS} ${className}`} {...rest} />;
}

export function TextareaInput({
    className = '',
    ...rest
}: TextareaHTMLAttributes<HTMLTextAreaElement>) {
    return (
        <textarea className={`${FORM_INPUT_CLASS} ${className}`} {...rest} />
    );
}
