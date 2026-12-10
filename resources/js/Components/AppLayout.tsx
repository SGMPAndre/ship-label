import React, { useRef, useState, type ReactNode } from 'react';
import { Form, Head, Link, usePage } from '@inertiajs/react';
import Icon from './Icon';

const navigation = [
    { href: '/dashboard', label: 'Create Shipment', section: 'Shipments/', icon: 'plus' as const },
    { href: '/labels', label: 'Shipping Label History', section: 'Labels/', icon: 'files' as const },
];

function Brand({ onClick }: { onClick?: () => void }) {
    return (
        <Link href="/dashboard" onClick={onClick} className="inline-flex items-center gap-3 rounded-lg">
            <img src="/shiplabel.svg" alt="" className="size-9" />
            <span className="text-lg font-semibold tracking-tight">ShipLabel</span>
        </Link>
    );
}

function Navigation({ onVisit }: { onVisit?: () => void }) {
    const { component } = usePage();

    return (
        <nav aria-label="Main navigation" className="space-y-1">
            {navigation.map(({ href, label, section, icon }) => (
                <Link key={href} href={href} onClick={onVisit}
                    aria-current={component.startsWith(section) ? 'location' : undefined} className="navigation-link">
                    <Icon name={icon} className="size-[18px]" />
                    {label}
                </Link>
            ))}
        </nav>
    );
}

function LogOut() {
    return (
        <Form action="/logout" method="post">
            {({ processing }) => (
                <button className="navigation-link disabled:opacity-55" disabled={processing}>
                    <Icon name="logout" className="size-[18px]" /> Log out
                </button>
            )}
        </Form>
    );
}

export default function AppLayout({ children }: { children: ReactNode }) {
    const { component } = usePage();
    const [menuOpen, setMenuOpen] = useState(false);
    const menuButton = useRef<HTMLButtonElement>(null);
    const closeMenu = () => setMenuOpen(false);

    return (
        <div className="min-h-dvh lg:pl-64 print:min-h-0 print:bg-white print:pl-0 print:text-black">
            <a href="#main-content" className="sr-only z-40 rounded-lg bg-surface p-3 focus:not-sr-only focus:fixed focus:top-2 focus:left-2 print:hidden">
                Skip to content
            </a>
            <aside className="fixed inset-y-0 left-0 hidden w-64 flex-col border-r border-line bg-surface px-4 pb-4 lg:flex print:hidden!">
                <div className="flex h-16 shrink-0 items-center px-2"><Brand /></div>
                <div className="mt-5"><Navigation /></div>
                <div className="mt-auto border-t border-line pt-3"><LogOut /></div>
            </aside>
            <header className="border-b border-line bg-surface print:hidden" onKeyDown={(event) => {
                if (event.key === 'Escape' && menuOpen) {
                    closeMenu();
                    menuButton.current?.focus();
                }
            }}>
                <div className="mx-auto flex h-16 max-w-6xl items-center justify-between px-4 sm:px-7 lg:px-9">
                    <div className="lg:hidden"><Brand onClick={closeMenu} /></div>
                    <span className="hidden text-sm font-medium text-muted lg:block">
                        {component.startsWith('Labels/') ? 'Shipping Labels' : 'Shipments'}
                    </span>
                    <div className="flex items-center gap-3">
                        <span className="inline-flex items-center gap-2 rounded-full bg-accent-soft px-3 py-1 text-xs font-semibold text-accent-text">
                            <span className="size-1.5 rounded-full bg-accent" /> Test mode
                        </span>
                        <button ref={menuButton} type="button" aria-label={menuOpen ? 'Close menu' : 'Open menu'} aria-expanded={menuOpen}
                            aria-controls="mobile-navigation" onClick={() => setMenuOpen(!menuOpen)} className="button-secondary px-2.5 lg:hidden">
                            <Icon name={menuOpen ? 'close' : 'menu'} className="size-4" />
                        </button>
                    </div>
                </div>
                <div id="mobile-navigation" inert={!menuOpen} aria-hidden={!menuOpen}
                    className={`grid overflow-hidden motion-safe:transition-[grid-template-rows,opacity] motion-safe:duration-200 motion-safe:ease-out lg:hidden ${menuOpen ? 'grid-rows-[1fr] opacity-100' : 'grid-rows-[0fr] opacity-0'}`}>
                    <div className="min-h-0">
                        <div className="space-y-2 border-t border-line px-4 py-3">
                            <Navigation onVisit={closeMenu} />
                            <LogOut />
                        </div>
                    </div>
                </div>
            </header>
            <main id="main-content" tabIndex={-1} className="mx-auto max-w-6xl px-4 py-6 outline-none sm:px-7 sm:py-8 lg:px-9 print:m-0 print:max-w-none print:p-0">
                <div key={component} className="page-enter space-y-5 print:space-y-0">
                    {children}
                </div>
            </main>
        </div>
    );
}

export function PageHeading({ title, description }: { title: string; description?: string }) {
    return (
        <header className="space-y-1.5 print:hidden">
            <Head title={title} />
            <h1 className="text-3xl font-semibold tracking-tight sm:text-[2rem]">{title}</h1>
            {description && <p className="text-sm leading-6 text-muted sm:text-base">{description}</p>}
        </header>
    );
}
