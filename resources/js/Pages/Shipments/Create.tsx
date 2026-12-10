import React from 'react';
import { Form } from '@inertiajs/react';
import { PageHeading } from '../../Components/AppLayout';
import { ActionIndicator, Feedback, InputField } from '../../Components/Controls';
import Icon from '../../Components/Icon';

const addressFields = [
    { key: 'name', label: 'Full name', required: true, autoComplete: 'name', className: 'col-span-full' },
    { key: 'street1', label: 'Street address', required: true, autoComplete: 'address-line1', className: 'col-span-full' },
    { key: 'street2', label: 'Apartment, suite, etc. (optional)', required: false, autoComplete: 'address-line2', className: 'col-span-full' },
    { key: 'city', label: 'City', required: true, autoComplete: 'address-level2' },
    { key: 'state', label: 'State', required: true, autoComplete: 'address-level1', placeholder: '2 letters' },
    { key: 'zip', label: 'ZIP code', required: true, autoComplete: 'postal-code' },
    { key: 'phone', label: 'Phone (optional)', required: false, autoComplete: 'tel', type: 'tel', className: 'col-span-full' },
];

const parcelFields = [
    { name: 'weight', label: 'Weight (oz)' },
    { name: 'length', label: 'Length (in)' },
    { name: 'width', label: 'Width (in)' },
    { name: 'height', label: 'Height (in)' },
];

type Errors = Record<string, string>;

function AddressFields({ title, prefix, errors }: { title: string; prefix: string; errors: Errors }) {
    const headingId = `${prefix}-heading`;

    return (
        <fieldset aria-labelledby={headingId} className="panel min-w-0 space-y-4 p-4 sm:p-5">
            <div className="flex flex-wrap items-center justify-between gap-2 border-b border-line pb-3">
                <h2 id={headingId} className="flex items-center gap-2.5 text-base font-semibold">
                    <Icon name="pin" className="size-[18px] text-accent-text" /> {title}
                </h2>
                <span className="rounded-md bg-subtle px-2 py-1 text-xs font-medium text-muted">United States</span>
            </div>
            <input type="hidden" name={`${prefix}[country]`} value="US" />
            <Feedback id={`${prefix}-error`}>{errors[prefix]}</Feedback>
            <div className="grid grid-cols-[minmax(0,1.35fr)_minmax(0,1fr)_minmax(0,1fr)] gap-3">
                {addressFields.map(({ key, autoComplete, ...field }) => (
                    <InputField key={key} {...field} autoComplete={`section-${prefix} ${autoComplete}`}
                        id={`${prefix}-${key}`} name={`${prefix}[${key}]`} error={errors[`${prefix}.${key}`]} />
                ))}
            </div>
            <Feedback id={`${prefix}-country-error`}>{errors[`${prefix}.country`]}</Feedback>
        </fieldset>
    );
}

export default function Create() {
    return (
        <>
            <PageHeading title="Create Shipment" description="Get a USPS test quote for a package shipping within the United States." />
            <Form action="/shipments" method="post" disableWhileProcessing className="space-y-4">
                {({ errors, processing }) => (
                    <>
                        <Feedback id="shipment-error" prominent>{errors.shipment}</Feedback>
                        <div className="grid gap-4 md:grid-cols-2">
                            <AddressFields title="Origin address" prefix="from_address" errors={errors} />
                            <AddressFields title="Destination address" prefix="to_address" errors={errors} />
                        </div>
                        <fieldset aria-labelledby="package-heading" className="panel space-y-3 p-4 sm:p-5">
                            <h2 id="package-heading" className="flex items-center gap-2.5 border-b border-line pb-3 font-semibold">
                                <Icon name="package" className="size-[18px] text-accent-text" /> Package details
                            </h2>
                            <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                                {parcelFields.map(({ name, label }) => (
                                    <InputField key={name} id={name} name={name} label={label} type="number"
                                        inputMode="decimal" step="any" required error={errors[name]} />
                                ))}
                            </div>
                        </fieldset>
                        <div className="flex flex-wrap items-center justify-between gap-3 pt-1">
                            <p className="text-sm text-muted">All fields are required unless marked optional.</p>
                            <button className="button-primary w-full sm:w-auto" disabled={processing} aria-busy={processing}>
                                {processing ? 'Getting USPS quote…' : 'Get USPS quote'}
                                <ActionIndicator pending={processing} icon="arrow" />
                            </button>
                        </div>
                    </>
                )}
            </Form>
        </>
    );
}
