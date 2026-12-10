import React from 'react';
import { Form, Link } from '@inertiajs/react';
import AuthLayout from '../../Components/AuthLayout';
import { ActionIndicator, InputField } from '../../Components/Controls';

export default function Register() {
    return (
        <AuthLayout title="Create an account" footer={<>Already have an account? <Link className="text-link" href="/login">Log in</Link></>}>
            <Form action="/register" method="post" resetOnError={['password', 'password_confirmation']} className="space-y-4">
                {({ errors, processing }) => (
                    <>
                        <InputField label="Name" id="name" name="name" autoComplete="name" required error={errors.name} />
                        <InputField label="Email" id="email" name="email" type="email" autoComplete="email" required error={errors.email} />
                        <InputField label="Password" id="password" name="password" type="password" autoComplete="new-password" required error={errors.password} />
                        <InputField label="Confirm password" id="password_confirmation" name="password_confirmation"
                            type="password" autoComplete="new-password" required error={errors.password_confirmation} />
                        <button className="button-primary w-full" disabled={processing} aria-busy={processing}>
                            {processing ? 'Creating account…' : 'Register'}
                            <ActionIndicator pending={processing} icon="arrow" />
                        </button>
                    </>
                )}
            </Form>
        </AuthLayout>
    );
}
