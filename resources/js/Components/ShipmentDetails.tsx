import React from 'react';
import Icon from './Icon';

export type Address = {
    name: string;
    street1: string;
    street2?: string | null;
    city: string;
    state: string;
    zip: string;
    country: string;
    phone?: string | null;
};

export type ShipmentDetailsData = {
    from_address: Address;
    to_address: Address;
    weight: string;
    length: string;
    width: string;
    height: string;
};

export type ShippingRate = {
    carrier: string;
    service: string;
    rate_amount: string;
    currency: string;
};

export type LabelSummary = ShippingRate & {
    id: number;
    created_at: string;
    tracking_code: string | null;
    destination: Pick<Address, 'name' | 'city' | 'state' | 'zip'>;
    details_url: string;
};

export function labelDate(value: string) {
    return new Date(value).toLocaleDateString();
}

export function shippingCost({ rate_amount, currency }: ShippingRate) {
    return new Intl.NumberFormat('en-US', { style: 'currency', currency }).format(Number(rate_amount));
}

function AddressBlock({ title, address }: { title: string; address: Address }) {
    return (
        <section>
            <h3 className="mb-2 flex items-center gap-2 font-semibold"><Icon name="pin" className="size-4 text-accent-text" /> {title}</h3>
            <address className="text-sm leading-relaxed break-words text-muted not-italic">
                <span className="block font-semibold text-ink">{address.name}</span>
                <span className="block">{address.street1}</span>
                {address.street2 && <span className="block">{address.street2}</span>}
                <span className="block">{address.city}, {address.state} {address.zip}</span>
                <span className="block">{address.country}</span>
                {address.phone && <span className="block">{address.phone}</span>}
            </address>
        </section>
    );
}

export default function ShipmentDetails({ shipment }: { shipment: ShipmentDetailsData }) {
    return (
        <section className="panel p-4 sm:p-5">
            <h2 className="mb-4 border-b border-line pb-3 text-base font-semibold">Shipment details</h2>
            <div className="grid gap-5 sm:grid-cols-2 xl:grid-cols-3">
                <AddressBlock title="Origin" address={shipment.from_address} />
                <AddressBlock title="Destination" address={shipment.to_address} />
                <section className="min-w-0">
                    <h3 className="mb-2 flex items-center gap-2 font-semibold"><Icon name="package" className="size-4 text-accent-text" /> Package</h3>
                    <div className="text-sm leading-relaxed text-muted">
                        <div>{Number(shipment.weight)} oz</div>
                        <div>{Number(shipment.length)} × {Number(shipment.width)} × {Number(shipment.height)} in</div>
                        <div>Length × width × height</div>
                    </div>
                </section>
            </div>
        </section>
    );
}
