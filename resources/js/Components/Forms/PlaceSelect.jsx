import { FormField, Select } from '@/Components/Forms/FormPrimitives';

/** Which property a member of staff works at: places = [{ id, name, owner }]. */
export default function PlaceSelect({ places, value, onChange, error, required = true, empty = 'Choose a property' }) {
    return (
        <FormField label="Works at" error={error} required={required} hint="They see this property’s guests and orders, and join its host’s team.">
            <Select value={value} onChange={(e) => onChange(e.target.value)}>
                <option value="">{empty}</option>
                {places.map((p) => <option key={p.id} value={p.id}>{p.owner ? `${p.name} (${p.owner})` : p.name}</option>)}
            </Select>
        </FormField>
    );
}
