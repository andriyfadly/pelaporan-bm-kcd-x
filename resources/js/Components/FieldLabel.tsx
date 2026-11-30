import type { ReactNode } from 'react';

interface FieldLabelProps {
    label: string;
    required?: boolean;
    htmlFor?: string;
    className?: string;
    children: ReactNode;
}

export default function FieldLabel({
    label,
    required = false,
    htmlFor,
    className = 'block text-xs font-semibold text-slate-600',
    children,
}: FieldLabelProps) {
    return (
        <label htmlFor={htmlFor} className={className}>
            {label}
            {required && (
                <span className="text-rose-500" aria-hidden="true">
                    {' *'}
                </span>
            )}
            {children}
        </label>
    );
}

export function WajibNote() {
    return (
        <p className="text-xs text-slate-500">
            <span className="text-rose-500" aria-hidden="true">*</span> wajib diisi
        </p>
    );
}
