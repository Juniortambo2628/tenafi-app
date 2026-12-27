import React, { useEffect } from 'react';
import { useForm } from '@inertiajs/react';
import TabbedModal from '@/Components/Dashboard/TabbedModal';
import { T } from '@/Components/Dashboard/Terms';

const valuesOf = (amenity, properties) => ({
    property_id: amenity?.property_id ?? properties[0]?.id ?? '',
    name: amenity?.name ?? '',
    description: amenity?.description ?? '',
    price: amenity ? String(Number(amenity.price || 0)) : '',
    is_active: amenity ? !!amenity.is_active : true,
    image: null,
});

/**
 * Add an amenity, or edit the one given. An amenity stays at its property, so
 * the property is only asked for when adding.
 */
export default function AmenityModal({ show, onClose, amenity = null, properties = [] }) {
    const { data, setData, post, transform, processing, errors, clearErrors } = useForm(valuesOf(amenity, properties));

    // Each opening starts from what is saved.
    useEffect(() => {
        if (!show) return;
        setData(valuesOf(amenity, properties));
        clearErrors();
    }, [show, amenity?.id]);

    const submit = () => {
        // Sent as a POST either way: a form with a file can't be sent as a PATCH.
        transform(({ property_id, image, ...values }) => ({
            ...values,
            ...(image ? { image } : {}),
            ...(amenity ? { _method: 'patch' } : { property_id }),
        }));
        post(amenity ? route('host.amenities.update', amenity.id) : route('host.amenities.store'), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: onClose,
        });
    };

    const content = (
        <div className="space-y-6">
            {!amenity && (
                <div>
                    <label htmlFor="f-property" className="form-field__label"><T>Property</T></label>
                    <select id="f-property"
                        className="form-select"
                        value={data.property_id}
                        onChange={e => setData('property_id', e.target.value)}
                    >
                        {properties.map(p => (
                            <option key={p.id} value={p.id}>{p.name}</option>
                        ))}
                    </select>
                    {errors.property_id && <p className="input-error mt-1.5">{errors.property_id}</p>}
                </div>
            )}
            <div>
                <label htmlFor="f-name" className="form-field__label">Name</label>
                <input id="f-name"
                    type="text"
                    className="form-input"
                    value={data.name}
                    onChange={e => setData('name', e.target.value)}
                />
                {errors.name && <p className="input-error mt-1.5">{errors.name}</p>}
            </div>
            <div>
                <label htmlFor="f-description" className="form-field__label">Description</label>
                <textarea id="f-description"
                    rows="2"
                    className="form-input resize-none"
                    value={data.description}
                    onChange={e => setData('description', e.target.value)}
                />
                {errors.description && <p className="input-error mt-1.5">{errors.description}</p>}
            </div>
            <div className="grid grid-cols-2 gap-4">
                <div>
                    <label htmlFor="f-price" className="form-field__label">Price (KES)</label>
                    <input id="f-price"
                        type="number"
                        step="1"
                        min="0"
                        className="form-input"
                        value={data.price}
                        onChange={e => setData('price', e.target.value)}
                    />
                    {errors.price && <p className="input-error mt-1.5">{errors.price}</p>}
                </div>
                <div className="flex items-end">
                    <label className="flex items-center gap-3 cursor-pointer">
                        <input
                            type="checkbox"
                            checked={data.is_active}
                            onChange={e => setData('is_active', e.target.checked)}
                            className="w-5 h-5 rounded-lg border-black/20 text-primary focus:ring-primary"
                        />
                        <span className="text-sm font-bold">Active</span>
                    </label>
                </div>
            </div>
            <div>
                <label htmlFor="f-image" className="form-field__label">{amenity?.image_path ? 'Replace Image' : 'Image'}</label>
                <input id="f-image"
                    type="file"
                    accept="image/*"
                    className="w-full bg-black/5 border-none rounded-2xl px-6 py-4 outline-none font-bold text-sm file:mr-4 file:py-2 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-black file:bg-black file:text-white hover:file:bg-black/80"
                    onChange={e => setData('image', e.target.files[0])}
                />
                {errors.image && <p className="input-error mt-1.5">{errors.image}</p>}
            </div>
        </div>
    );

    return (
        <TabbedModal
            show={show}
            onClose={onClose}
            title={amenity ? 'Edit Amenity' : 'Add Amenity'}
            description={amenity ? 'A new price applies to new orders. Orders already placed keep theirs.' : 'Create an upsell amenity for your property'}
            tabs={[{ label: 'Details', content }]}
            onConfirm={submit}
            confirmLabel={amenity ? 'Save Changes' : 'Add Amenity'}
            processing={processing}
        />
    );
}
