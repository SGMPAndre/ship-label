import React from 'react';
import { Form, Head, Link } from '@inertiajs/react';

export default function Register() {
    return (
        <main className="mx-auto max-w-sm space-y-4 p-6">
            <Head title="Register" />
            <h1 className="text-2xl font-semibold">Create an account</h1>
            <Form action="/register" method="post" resetOnError={['password', 'password_confirmation']} className="space-y-4">
                {({ errors, processing }) => (
                    <>
                        <label className="block">
                            Name
                            <input className="block w-full rounded border p-2" name="name" autoComplete="name" required />
                        </label>
                        {errors.name && <p role="alert">{errors.name}</p>}
                        <label className="block">
                            Email
                            <input className="block w-full rounded border p-2" name="email" type="email" autoComplete="email" required />
                        </label>
                        {errors.email && <p role="alert">{errors.email}</p>}
                        <label className="block">
                            Password
                            <input className="block w-full rounded border p-2" name="password" type="password" autoComplete="new-password" required />
                        </label>
                        <label className="block">
                            Confirm password
                            <input className="block w-full rounded border p-2" name="password_confirmation" type="password" autoComplete="new-password" required />
                        </label>
                        {errors.password && <p role="alert">{errors.password}</p>}
                        <button className="rounded bg-slate-900 px-4 py-2 text-white" disabled={processing}>Register</button>
                    </>
                )}
            </Form>
            <Link className="underline" href="/login">Log in</Link>
        </main>
    );
}
