import React from 'react';
import { Link } from '@inertiajs/react';
import { PageHeading } from '../../Components/AppLayout';
import Icon from '../../Components/Icon';
import { labelDate, shippingCost, type LabelSummary } from '../../Components/ShipmentDetails';

function ViewLabel({ label }: { label: LabelSummary }) {
    return (
        <Link href={label.details_url} aria-label={`View label for ${label.destination.name}`}
            className="text-link inline-flex min-h-9 items-center gap-1.5 whitespace-nowrap">
            View label <Icon name="arrow" className="size-3.5" />
        </Link>
    );
}

function Destination({ label }: { label: LabelSummary }) {
    const { city, state, zip } = label.destination;
    return <>{city}, {state} {zip}</>;
}

function CreatedDate({ label }: { label: LabelSummary }) {
    return <time dateTime={label.created_at} className="whitespace-nowrap">{labelDate(label.created_at)}</time>;
}

function LabelCard({ label }: { label: LabelSummary }) {
    return (
        <li className="panel p-4 hover:border-accent/40 hover:shadow-sm motion-safe:transition motion-safe:duration-150">
            <h2 className="font-semibold break-words">{label.destination.name}</h2>
            <p className="text-sm break-words text-muted"><Destination label={label} /></p>
            <dl className="mt-3 grid grid-cols-2 gap-3 border-y border-line py-3 text-sm">
                <div><dt className="text-muted">Created</dt><dd><CreatedDate label={label} /></dd></div>
                <div><dt className="text-muted">Cost</dt><dd>{shippingCost(label)} {label.currency}</dd></div>
                <div><dt className="text-muted">Service</dt><dd>{label.carrier} {label.service}</dd></div>
                <div><dt className="text-muted">Tracking</dt><dd className="break-all">{label.tracking_code ?? 'Unavailable'}</dd></div>
            </dl>
            <div className="mt-2"><ViewLabel label={label} /></div>
        </li>
    );
}

export default function Index({ labels }: { labels: LabelSummary[] }) {
    return (
        <>
            <PageHeading title="Shipping Label History" description="View, download, or print the USPS labels you’ve generated." />
            {labels.length === 0 ? (
                <div className="panel flex flex-col items-center px-5 py-12 text-center sm:py-16">
                    <span className="mb-4 rounded-xl bg-accent-soft p-3 text-accent-text"><Icon name="files" className="size-6" /></span>
                    <h2 className="mb-1 text-lg font-semibold">No shipping labels yet</h2>
                    <p className="text-sm text-muted">You haven’t generated any shipping labels yet.</p>
                    <Link href="/dashboard" className="button-primary mt-5">
                        <Icon name="plus" className="size-4" /> Create a shipment
                    </Link>
                </div>
            ) : (
                <>
                    <ul className="grid gap-3 sm:grid-cols-2 xl:hidden">
                        {labels.map((label) => <LabelCard key={label.id} label={label} />)}
                    </ul>
                    <div className="panel hidden overflow-x-auto xl:block">
                        <table className="w-full text-left text-sm">
                            <thead className="bg-subtle text-muted">
                                <tr>
                                    {['Created', 'Recipient', 'Destination', 'Service', 'Cost (USD)', 'Tracking', 'Label'].map((column) => (
                                        <th key={column} scope="col" className="px-4 py-3 font-semibold">{column}</th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody>
                                {labels.map((label) => (
                                    <tr key={label.id} className="border-t border-line hover:bg-subtle focus-within:bg-subtle motion-safe:transition-colors motion-safe:duration-150">
                                        <td className="px-4 py-2.5 text-muted"><CreatedDate label={label} /></td>
                                        <td className="px-4 py-2.5 font-semibold break-words">{label.destination.name}</td>
                                        <td className="px-4 py-2.5 break-words text-muted"><Destination label={label} /></td>
                                        <td className="px-4 py-2.5">{label.carrier} {label.service}</td>
                                        <td className="px-4 py-2.5 tabular-nums">{shippingCost(label)}</td>
                                        <td className="px-4 py-2.5 break-all text-muted">{label.tracking_code ?? 'Unavailable'}</td>
                                        <td className="px-4 py-2.5"><ViewLabel label={label} /></td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </>
            )}
        </>
    );
}
