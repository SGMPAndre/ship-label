import React from 'react';
import { Form, Head, Link } from '@inertiajs/react';

export default function Login() {
    return (
        <main className="mx-auto max-w-sm space-y-4 p-6">
            <Head title="Log in" />
            <h1 className="text-2xl font-semibold">Log in</h1>
            <Form action="/login" method="post" resetOnError={['password']} className="space-y-4">
                {({ errors, processing }) => (
                    <>
                        <label className="block">
                            Email
                            <input className="block w-full rounded border p-2" name="email" type="email" autoComplete="email" required />
                        </label>
                        {errors.email && <p role="alert">{errors.email}</p>}
                        <label className="block">
                            Password
                            <input className="block w-full rounded border p-2" name="password" type="password" autoComplete="current-password" required />
                        </label>
                        {errors.password && <p role="alert">{errors.password}</p>}
                        <button className="rounded bg-slate-900 px-4 py-2 text-white" disabled={processing}>Log in</button>
                    </>
                )}
            </Form>
            <Link className="underline" href="/register">Create an account</Link>
        </main>
    );
}
