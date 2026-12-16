export interface ErrorSummaryProps {
    errors: Record<string, string | undefined>;
}

export default function ErrorSummary({ errors }: ErrorSummaryProps) {
    const messages = Object.values(errors).filter(
        (msg): msg is string => typeof msg === 'string' && msg.length > 0,
    );

    if (messages.length === 0) {
        return null;
    }

    return (
        <div
            className="rounded-input border border-danger-text/20 bg-danger-bg p-4 text-body text-danger-text"
            role="alert"
        >
            <ul className="list-inside list-disc space-y-1">
                {messages.map((message, index) => (
                    <li key={`${index}-${message}`}>{message}</li>
                ))}
            </ul>
        </div>
    );
}
