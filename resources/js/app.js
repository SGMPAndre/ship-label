import { createInertiaApp } from '@inertiajs/react';
import { createElement } from 'react';
import { createRoot } from 'react-dom/client';
import AppLayout from './Components/AppLayout';

const pages = import.meta.glob('./Pages/**/*.{jsx,tsx}');

createInertiaApp({
    title: (title) => title ? `${title} · ShipLabel` : 'ShipLabel',
    layout: (name) => name.startsWith('Auth/') ? undefined : AppLayout,
    resolve: (name) => (pages[`./Pages/${name}.tsx`] ?? pages[`./Pages/${name}.jsx`])(),
    setup({ el, App, props }) {
        createRoot(el).render(createElement(App, props));
    },
});
