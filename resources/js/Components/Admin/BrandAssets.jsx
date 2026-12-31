import React, { useRef } from 'react';
import { router } from '@inertiajs/react';
import { Upload, RotateCcw } from 'lucide-react';
import { TitledCard } from '@/Components/Dashboard/Facts';
import PillButton from '@/Components/Dashboard/PillButton';
import { notify } from '@/Components/Toast';
import { useConfirm } from '@/hooks/useConfirm';

// Preview each logo on the surface it is made for.
const SURFACE = {
    logo_footer_url: 'bg-[#1b1b1b]',
    logo_dark_url: 'bg-[#1b1b1b]',
    favicon_url: 'bg-gray-100',
};

function LogoSlot({ logo }) {
    const { confirm, ConfirmDialogEl } = useConfirm();
    const input = useRef(null);

    const upload = (file) => {
        if (!file) return;
        router.post(route('admin.branding.upload', logo.key), { file }, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => notify.success(`${logo.label} updated`),
            onError: (errors) => notify.error(errors.file || 'Upload failed'),
        });
    };

    const reset = async () => {
        const ok = await confirm({
            title: 'Reset Logo',
            message: `Go back to the default ${logo.label.toLowerCase()}?`,
            confirmLabel: 'Reset',
            variant: 'warning',
        });
        if (!ok) return;
        router.delete(route('admin.branding.reset', logo.key), {
            preserveScroll: true,
            onSuccess: () => notify.success(`${logo.label} reset`),
        });
    };

    return (
        <div className="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-3 gap-y-2 rounded-2xl border border-line p-3">
            <div className={`flex h-14 items-center justify-center rounded-xl p-2.5 ${SURFACE[logo.key] || 'border border-line bg-[#fff]'}`}>
                <img src={logo.url} alt={logo.label} className={logo.key === 'favicon_url' ? 'h-10 w-10 rounded-lg' : 'max-h-full max-w-full object-contain'} />
            </div>
            <div className="col-span-2 min-w-0">
                <p className="text-sm font-bold">{logo.label}</p>
                <p className="text-xs text-soft">{logo.hint}</p>
            </div>
            <div className="col-start-2 row-start-1 flex flex-col gap-2">
                <PillButton variant="ghost" icon={<Upload size={14} />} onClick={() => input.current?.click()}>Upload</PillButton>
                {logo.custom && (
                    <PillButton variant="ghost" icon={<RotateCcw size={14} />} onClick={reset}>Use default</PillButton>
                )}
                <input
                    ref={input}
                    type="file"
                    accept={logo.key === 'logo_url' ? 'image/png,image/jpeg,image/webp' : 'image/*,.ico'}
                    className="hidden"
                    onChange={(e) => { upload(e.target.files?.[0]); e.target.value = ''; }}
                />
            </div>
            {ConfirmDialogEl}
        </div>
    );
}

/** Admin → Settings → Branding: the logos every page and email use (App\Support\Brand). */
export default function BrandAssets({ logos }) {
    return (
        <TitledCard title="Logos" text="Used across the website, dashboards, WiFi pages and emails.">
            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3">
                {logos.map((logo) => <LogoSlot key={logo.key} logo={logo} />)}
            </div>
        </TitledCard>
    );
}
