import React, { type ComponentProps, type ReactNode } from 'react';
import Icon from './Icon';

export function Feedback({ id, children, prominent = false }: { id?: string; children: ReactNode; prominent?: boolean }) {
    if (!children) return null;

    return (
        <p id={id} role="alert" className={`feedback-enter flex items-start gap-2 text-sm font-medium text-danger ${prominent ? 'rounded-lg border border-danger/30 bg-danger/5 px-3 py-2.5' : ''}`}>
            {prominent && <Icon name="alert" className="mt-0.5 size-4" />}
            <span>{children}</span>
        </p>
    );
}

export function InputField({ label, error, className = '', ...input }: ComponentProps<'input'> & { label: string; error?: string }) {
    const errorId = `${input.id}-error`;

    return (
        <div className={`min-w-0 space-y-1.5 ${className}`}>
            <label className="block text-sm font-semibold" htmlFor={input.id}>{label}</label>
            <input {...input} className="field-input" aria-invalid={error ? true : undefined}
                aria-describedby={error ? errorId : undefined} />
            <Feedback id={errorId}>{error}</Feedback>
        </div>
    );
}

export function ActionIndicator({ pending, icon }: { pending: boolean; icon: ComponentProps<typeof Icon>['name'] }) {
    return pending
        ? <span aria-hidden="true" className="size-4 shrink-0 rounded-full border-2 border-current border-r-transparent motion-safe:animate-spin" />
        : <Icon name={icon} className="size-4" />;
}
