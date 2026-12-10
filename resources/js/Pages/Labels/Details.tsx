import React, { useState } from 'react';
import { usePage } from '@inertiajs/react';
import { PageHeading } from '../../Components/AppLayout';
import { Feedback } from '../../Components/Controls';
import Icon from '../../Components/Icon';
import ShipmentDetails, { labelDate, shippingCost, type LabelSummary, type ShipmentDetailsData } from '../../Components/ShipmentDetails';

type Label = LabelSummary & {
    shipment: ShipmentDetailsData;
    file_url: string;
    download_url: string;
};

function LabelPreview({ label }: { label: Label }) {
    const [preview, setPreview] = useState<'loading' | 'ready' | 'unavailable'>('loading');

    return (
        <section className="panel order-first min-w-0 space-y-4 lg:order-none p-4 sm:p-5 print:space-y-0 print:rounded-none print:border-0 print:bg-white print:p-0 print:shadow-none">
            <h2 className="flex items-center gap-2.5 font-semibold print:hidden">
                <Icon name="files" className="size-[18px] text-accent-text" /> Label preview
            </h2>
            <div className="relative grid h-72 place-items-center sm:h-96 rounded-xl border border-line bg-subtle p-4 print:block print:h-auto print:rounded-none print:border-0 print:bg-white print:p-0">
                {preview === 'loading' && (
                    <div role="status" className="absolute inset-0 grid place-items-center print:hidden">
                        <span className="sr-only">Loading label preview…</span>
                        <div aria-hidden="true" className="aspect-[2/3] w-20 space-y-2 rounded-md border border-line bg-surface p-3 motion-safe:animate-pulse">
                            <div className="h-5 rounded bg-accent-soft" />
                            <div className="h-2 rounded bg-line" />
                            <div className="h-2 w-2/3 rounded bg-line" />
                            <div className="mt-4 h-5 rounded bg-line" />
                        </div>
                    </div>
                )}
                {preview === 'unavailable' && <div className="print:hidden"><Feedback prominent>The label preview is unavailable.</Feedback></div>}
                {preview !== 'unavailable' && (
                    <img
                        className={`block h-auto min-h-0 max-h-full max-w-full bg-white object-contain print:max-h-[6in] print:max-w-[4in] ${preview === 'loading' ? 'invisible' : ''}`}
                        src={label.file_url}
                        alt="USPS test shipping label"
                        onLoad={() => setPreview('ready')}
                        onError={() => setPreview('unavailable')}
                    />
                )}
            </div>
            <div className="flex flex-wrap items-center gap-2 print:hidden">
                <button type="button" className="button-primary" onClick={() => window.print()} disabled={preview !== 'ready'}>
                    <Icon name="print" className="size-4" /> Print label
                </button>
                <a href={label.download_url} className="button-secondary">
                    <Icon name="download" className="size-4" /> Download label
                </a>
            </div>
        </section>
    );
}

export default function Details({ label }: { label: Label }) {
    const { flash } = usePage();

    return (
        <>
            <PageHeading title="Shipping Label" description="View the label and shipment details, or print a copy." />
            {flash?.labelGenerated === true && (
                <div role="status" className="feedback-enter flex items-center gap-3 rounded-xl border border-accent/25 bg-accent-soft p-3 text-sm font-semibold text-accent-text print:hidden">
                    <span className="success-enter rounded-full bg-accent p-1 text-white"><Icon name="check" className="size-4" /></span>
                    Your USPS test shipping label was generated.
                </div>
            )}
            <div className="grid items-start gap-4 lg:grid-cols-[minmax(0,1fr)_minmax(0,0.8fr)] print:block">
                <div className="space-y-4 print:hidden">
                    <section className="panel p-4 sm:p-5">
                        <h2 className="mb-4 border-b border-line pb-3 font-semibold">Label information</h2>
                        <dl className="grid grid-cols-2 gap-4 text-sm">
                            <div><dt className="text-muted">Created</dt><dd className="font-semibold">{labelDate(label.created_at)}</dd></div>
                            <div><dt className="text-muted">Service</dt><dd className="font-semibold">{label.carrier} {label.service}</dd></div>
                            <div><dt className="text-muted">Cost</dt><dd className="font-semibold">{shippingCost(label)} {label.currency}</dd></div>
                            <div><dt className="text-muted">Tracking code</dt><dd className="font-semibold break-all">{label.tracking_code ?? 'Unavailable'}</dd></div>
                        </dl>
                    </section>
                    <ShipmentDetails shipment={label.shipment} />
                </div>
                <LabelPreview key={label.file_url} label={label} />
            </div>
        </>
    );
}
