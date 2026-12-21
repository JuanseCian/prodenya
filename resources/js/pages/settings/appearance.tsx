import { Head } from '@inertiajs/react';
import AppearanceTabs from '@/components/appearance-tabs';
import SettingsSection from '@/components/settings-section';
import { edit as editAppearance } from '@/routes/appearance';

export default function Appearance() {
    return (
        <>
            <Head title="Preferencias" />

            <div className="space-y-6 sm:space-y-8">
                <SettingsSection title="Apariencia">
                    <AppearanceTabs />
                </SettingsSection>
            </div>
        </>
    );
}

Appearance.layout = {
    breadcrumbs: [
        {
            title: 'Preferencias',
            href: editAppearance(),
        },
    ],
};
