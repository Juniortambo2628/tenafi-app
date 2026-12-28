/** The question before a property is deleted, with what happens to its WiFi devices. */
export function deletePropertyQuestion(property) {
    const devices = property.access_points_count || 0;
    const freed = {
        0: '',
        1: ' Guest WiFi sign-in stops on its WiFi device, which you can then register at another property.',
    }[devices] ?? ` Guest WiFi sign-in stops on its ${devices} WiFi devices, which you can then register at another property.`;

    return {
        title: 'Delete Property',
        message: `Delete “${property.name}”? Its guests and settings go from your dashboard.${freed} This can’t be undone.`,
        confirmLabel: 'Delete',
        variant: 'danger',
    };
}
