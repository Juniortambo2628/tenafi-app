import React from 'react';
import { FormField, TextInput } from '@/Components/Forms/FormPrimitives';

const day = (value) => new Date(`${value.slice(0, 10)}T00:00`).toLocaleDateString('en-KE', { day: 'numeric', month: 'short', year: 'numeric' });

/** "3 Jan 2027 to 6 Jan 2027", or null without dates. */
export const stayText = ({ check_in: from, check_out: to }) => (from ? [day(from), to && day(to)].filter(Boolean).join(' to ') : null);

/** A stay's dates, typed in by a host who has no booking system connected. */
export default function StayDates({ data, setData, errors }) {
    return (
        <div>
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <FormField label="Check-in (optional)" error={errors.check_in}>
                    <TextInput type="date" value={data.check_in} onChange={(e) => setData('check_in', e.target.value)} />
                </FormField>
                <FormField label="Check-out (optional)" error={errors.check_out}>
                    <TextInput type="date" value={data.check_out} onChange={(e) => setData('check_out', e.target.value)} />
                </FormField>
            </div>
            <p className="mt-2 text-xs font-bold text-soft">Used for your before-arrival and check-out messages, review requests and occupancy.</p>
        </div>
    );
}
