import React from 'react';
import { Form, Link } from '@inertiajs/react';
import AuthLayout from '../../Components/AuthLayout';
import { ActionIndicator, InputField } from '../../Components/Controls';

export default function Login() {
    return (
        <AuthLayout title="Log in" footer={<>New to ShipLabel? <Link className="text-link" href="/register">Create an account</Link></>}>
            <Form action="/login" method="post" resetOnError={['password']} className="space-y-4">
                {({ errors, processing }) => (
                    <>
                        <InputField label="Email" id="email" name="email" type="email" autoComplete="email" required error={errors.email} />
                        <InputField label="Password" id="password" name="password" type="password" autoComplete="current-password" required error={errors.password} />
                        <button className="button-primary w-full" disabled={processing} aria-busy={processing}>
                            {processing ? 'Logging in…' : 'Log in'}
                            <ActionIndicator pending={processing} icon="arrow" />
                        </button>
                    </>
                )}
            </Form>
        </AuthLayout>
    );
}
