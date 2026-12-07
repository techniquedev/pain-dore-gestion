export function FormError({ children }: { children?: string }) {
    return children ? (
        <p role="alert" className="bg-pd-danger-soft text-pd-danger rounded-[10px] px-4 py-2.5 text-sm font-medium">
            {children}
        </p>
    ) : null;
}
