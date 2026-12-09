import React from 'react';
import { Form, Head } from '@inertiajs/react';

export default function Dashboard() {
    return (
        <main className="mx-auto max-w-3xl space-y-4 p-6">
            <Head title="Dashboard" />
            <h1 className="text-2xl font-semibold">Shipping labels</h1>
            <Form action="/logout" method="post">
                {({ processing }) => (
                    <button className="rounded border px-4 py-2" disabled={processing}>Log out</button>
                )}
            </Form>
        </main>
    );
}
