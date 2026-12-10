import React, { type ReactNode } from 'react';
import { Head } from '@inertiajs/react';

export default function AuthLayout({ title, children, footer }: { title: string; children: ReactNode; footer: ReactNode }) {
    return (
        <main className="grid min-h-dvh place-items-center px-4 py-10">
            <Head title={title} />
            <div className="page-enter w-full max-w-md space-y-6">
                <a href="/" className="mx-auto flex w-fit items-center gap-3 rounded-lg">
                    <img src="/shiplabel.svg" alt="" className="size-10" />
                    <span className="text-xl font-semibold tracking-tight">ShipLabel</span>
                </a>
                <section className="panel space-y-5 p-6 sm:p-8">
                    <h1 className="text-2xl font-semibold tracking-tight">{title}</h1>
                    {children}
                    <p className="border-t border-line pt-4 text-sm text-muted">{footer}</p>
                </section>
            </div>
        </main>
    );
}
