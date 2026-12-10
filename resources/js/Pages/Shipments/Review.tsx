import React, { useEffect, useState } from 'react';
import { Form, Link, router } from '@inertiajs/react';
import { PageHeading } from '../../Components/AppLayout';
import { ActionIndicator, Feedback } from '../../Components/Controls';
import Icon from '../../Components/Icon';
import ShipmentDetails, { shippingCost, type ShipmentDetailsData, type ShippingRate } from '../../Components/ShipmentDetails';

const statusMessages: Record<string, string> = {
    expired: 'This quote has expired. Create a new shipment to request another quote.',
    purchasing: 'Confirmation is already in progress. Check Shipping Label History for a saved label.',
    purchased: 'This shipment has already been purchased. Check Shipping Label History for a saved label.',
    failed: 'The purchase was rejected. Create a new shipment to request another quote.',
    unknown: 'The purchase outcome could not be confirmed. This quote cannot be confirmed again.',
};

type ReviewProps = {
    shipment: ShipmentDetailsData & ShippingRate & { quote_revision: number };
    rate_id: string;
    expires_at: string;
    status: string;
    confirm_url: string;
};

function ReviewQuote({ shipment, rate_id, expires_at, status, confirm_url }: ReviewProps) {
    const deadline = Date.parse(expires_at);
    const [now, setNow] = useState(Date.now);

    useEffect(() => {
        if (status !== 'pending') return;

        const timer = window.setInterval(() => setNow(Date.now()), 250);
        return () => window.clearInterval(timer);
    }, [status]);

    const seconds = Math.max(0, Math.ceil((deadline - now) / 1000));
    const expired = status === 'expired' || (status === 'pending' && seconds === 0);
    const canConfirm = status === 'pending' && !expired;
    const countdown = `${Math.floor(seconds / 60)}:${String(seconds % 60).padStart(2, '0')}`;

    return (
        <div className="grid items-start gap-4 lg:grid-cols-[minmax(0,1fr)_21rem]">
            <ShipmentDetails shipment={shipment} />
            <section className="panel space-y-4 p-4 sm:p-5">
                <div className="flex items-center gap-2.5">
                    <span className="rounded-lg bg-accent-soft p-2 text-accent-text"><Icon name="truck" /></span>
                    <h2 className="font-semibold">Selected shipping service</h2>
                </div>
                <div className="rounded-xl border border-line bg-subtle p-3">
                    <p className="font-semibold">{shipment.carrier} {shipment.service}</p>
                    <p className="mt-1 text-xl font-semibold tracking-tight tabular-nums">
                        {shippingCost(shipment)} <span className="text-sm font-medium text-muted">{shipment.currency}</span>
                    </p>
                    {canConfirm && <p className="mt-2 flex items-center gap-2 text-sm text-muted">
                        <Icon name="clock" className="size-4" /> Time left to confirm
                        <span role="timer" className="ml-auto font-semibold text-ink tabular-nums">{countdown}</span>
                    </p>}
                </div>
                <p className="text-sm leading-5 text-muted">Test labels are for demonstration only.</p>
                <Form action={confirm_url} method="post" disableWhileProcessing
                    onBefore={() => canConfirm && Date.now() < deadline}
                    onSuccess={(page) => {
                        if (page.component === 'Labels/Details') router.flash('labelGenerated', true);
                    }}
                    className="space-y-3">
                    {({ errors, processing }) => {
                        const message = expired ? statusMessages.expired
                            : errors.confirmation ?? errors.rate_id ?? errors.quote_revision ?? statusMessages[status];

                        return (
                            <>
                                <input type="hidden" name="rate_id" value={rate_id} />
                                <input type="hidden" name="quote_revision" value={shipment.quote_revision} />
                                <Feedback prominent>{message}</Feedback>
                                <button className="button-primary w-full" disabled={processing || !canConfirm} aria-busy={processing}>
                                    <ActionIndicator pending={processing} icon="check" />
                                    {processing ? 'Generating test label…' : 'Confirm and generate test label'}
                                </button>
                                {!processing && <Link href="/dashboard" className="button-secondary w-full">Start a new shipment</Link>}
                            </>
                        );
                    }}
                </Form>
            </section>
        </div>
    );
}

export default function Review(props: ReviewProps) {
    return (
        <>
            <PageHeading title="Review Shipment" description="Verify the shipment details and confirm your USPS test quote." />
            <ReviewQuote key={`${props.confirm_url}:${props.expires_at}:${props.status}`} {...props} />
        </>
    );
}
