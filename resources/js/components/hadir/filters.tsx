import InputError from '@/components/input-error';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { cn } from '@/lib/utils';
import { FormEvent, ReactNode } from 'react';

export function FilterBar({
    children,
    onSubmit,
    onReset,
    className,
    actions,
}: {
    children: ReactNode;
    onSubmit: (event: FormEvent<HTMLFormElement>) => void;
    onReset?: () => void;
    className?: string;
    actions?: ReactNode;
}) {
    return (
        <form onSubmit={onSubmit} className={cn('surface flex flex-col gap-3 p-4 sm:flex-row sm:flex-wrap sm:items-end', className)} role="search">
            {children}
            <div className="flex items-center gap-2 sm:ml-auto">
                {onReset && (
                    <button
                        type="button"
                        onClick={onReset}
                        className="text-muted-foreground hover:bg-accent hover:text-accent-foreground h-9 rounded-lg px-3 text-[13px] font-medium transition-colors"
                    >
                        Atur ulang
                    </button>
                )}
                {actions ?? (
                    <button
                        type="submit"
                        className="border-primary/20 bg-primary text-primary-foreground h-9 rounded-lg border px-3.5 text-[13px] font-semibold transition-opacity hover:opacity-90"
                    >
                        Terapkan
                    </button>
                )}
            </div>
        </form>
    );
}

export function FilterField({ label, htmlFor, children, className }: { label: string; htmlFor?: string; children: ReactNode; className?: string }) {
    return (
        <div className={cn('grid min-w-[140px] flex-1 gap-1.5 sm:max-w-[220px]', className)}>
            <label htmlFor={htmlFor} className="text-muted-foreground text-[10px] font-semibold tracking-[0.16em] uppercase">
                {label}
            </label>
            {children}
        </div>
    );
}

export function Field({
    label,
    htmlFor,
    error,
    hint,
    required,
    children,
    className,
    description,
}: {
    label: string;
    htmlFor?: string;
    error?: string;
    hint?: string;
    required?: boolean;
    children: ReactNode;
    className?: string;
    description?: string;
}) {
    return (
        <div className={cn('grid gap-1.5', className)}>
            <Label htmlFor={htmlFor} className="text-[13px] font-medium">
                {label}
                {required && <span className="text-danger ml-0.5">*</span>}
            </Label>
            {description && <p className="text-muted-foreground text-[11px]">{description}</p>}
            {children}
            {hint && !error && <p className="text-muted-foreground text-[11px]">{hint}</p>}
            <InputError message={error} />
        </div>
    );
}

export function TextInput({ className, ...props }: React.ComponentProps<typeof Input>) {
    return <Input className={cn('bg-card h-9 rounded-lg text-sm', className)} {...props} />;
}

export function Textarea({ className, ...props }: React.ComponentProps<'textarea'>) {
    return (
        <textarea
            className={cn(
                'border-input bg-card ring-offset-background placeholder:text-muted-foreground focus-visible:ring-ring flex min-h-[90px] w-full rounded-lg border px-3 py-2 text-sm focus-visible:ring-2 focus-visible:ring-offset-2 focus-visible:outline-hidden disabled:cursor-not-allowed disabled:opacity-50',
                className,
            )}
            {...props}
        />
    );
}

export function NativeSelect({ className, children, ...props }: React.ComponentProps<'select'>) {
    return (
        <select
            className={cn(
                'border-input bg-card focus-visible:ring-ring h-9 w-full rounded-lg border px-2.5 text-sm shadow-xs transition-colors focus-visible:ring-2 focus-visible:outline-hidden disabled:cursor-not-allowed disabled:opacity-50',
                className,
            )}
            {...props}
        >
            {children}
        </select>
    );
}

export function CheckboxField({
    id,
    label,
    description,
    checked,
    onChange,
    disabled,
}: {
    id: string;
    label: string;
    description?: string;
    checked: boolean;
    onChange: (value: boolean) => void;
    disabled?: boolean;
}) {
    return (
        <label
            htmlFor={id}
            className={cn('bg-card flex cursor-pointer items-start gap-2.5 rounded-lg border p-3', disabled && 'cursor-not-allowed opacity-60')}
        >
            <input
                id={id}
                type="checkbox"
                checked={checked}
                disabled={disabled}
                onChange={(event) => onChange(event.target.checked)}
                className="border-input accent-primary mt-0.5 size-4 rounded"
            />
            <span>
                <span className="block text-[13px] font-medium">{label}</span>
                {description && <span className="text-muted-foreground mt-0.5 block text-[11px] leading-relaxed">{description}</span>}
            </span>
        </label>
    );
}

export function FormActions({ children, className }: { children: ReactNode; className?: string }) {
    return <div className={cn('flex flex-wrap items-center gap-2 border-t pt-4', className)}>{children}</div>;
}

export function InlineAlert({
    tone = 'info',
    title,
    children,
}: {
    tone?: 'info' | 'warning' | 'danger' | 'success';
    title?: string;
    children: ReactNode;
}) {
    const classes = {
        info: 'border-info/25 bg-info-soft text-info',
        warning: 'border-warning/30 bg-warning-soft text-warning',
        danger: 'border-danger/25 bg-danger-soft text-danger',
        success: 'border-success/25 bg-success-soft text-success',
    }[tone];

    return (
        <div className={cn('rounded-xl border px-3.5 py-3 text-[12px] leading-relaxed', classes)}>
            {title && <p className="mb-0.5 font-semibold">{title}</p>}
            {children}
        </div>
    );
}
