@php
    $primaryColor = \App\Models\Setting::getValue('email_primary_color', '#000000');
    $accentColor = \App\Models\Setting::getValue('email_accent_color', '#FFD300');
    $headerBgColor = \App\Support\Brand::YELLOW;
    $businessName = \App\Support\Brand::name();
    $businessAddress = \App\Models\Setting::getValue('business_address', 'Nairobi, Kenya');
    $logoUrl = \App\Support\Brand::emailLogoUrl();
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Your Password</title>
    <!--[if mso]>
    <style>table,td,p,a,span{font-family:Arial,sans-serif !important;}</style>
    <![endif]-->
    <style>
        p, td, div, li { word-wrap:break-word; overflow-wrap:break-word; word-break:normal; }
    </style>
</head>
<body style="margin:0;padding:0;background-color:{{ $primaryColor }};font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;">
    <table width="100%" cellpadding="0" cellspacing="0" style="background-color:{{ $primaryColor }};padding:40px 20px;">
        <tr><td align="center">
            <table width="100%" cellpadding="0" cellspacing="0" style="max-width:700px;background-color:#fff;border-radius:16px;overflow:hidden;">
                @if($logoUrl)
                <tr><td align="center" style="padding:32px 40px;background-color:{{ $headerBgColor }}"><img src="{{ $logoUrl }}" alt="{{ $businessName }}" height="48" /></td></tr>
                @endif
                <tr><td style="padding:32px 40px 16px"><h1 style="margin:0;font-size:22px;font-weight:700;color:{{ $primaryColor }}">{{ $heading ?: 'Reset Your Password' }}</h1></td></tr>
                <tr><td style="padding:0 40px 32px;font-size:15px;line-height:1.7;color:#333;max-width:600px">
                    <div style="word-wrap:break-word;overflow-wrap:break-word;word-break:normal;white-space:normal;mso-word-wrap:break-word;max-width:100%;">
                    <p style="margin:0 0 16px">Hello {{ $name ?: 'there' }},</p>
                    @if(filled(trim(strip_tags($body))))
                        <div style="margin:0 0 24px">{!! $body !!}</div>
                    @else
                        <p style="margin:0 0 24px">Someone asked to reset the password on your {{ $businessName }} account. If it was you, choose a new one below.</p>
                    @endif
                    <p style="margin:0 0 24px"><a href="{{ $url }}" style="display:inline-block;padding:14px 32px;background-color:{{ $accentColor }};color:#000;font-weight:700;font-size:14px;text-decoration:none;border-radius:10px">Choose a New Password</a></p>
                    <p style="margin:0 0 8px;font-size:14px;color:#666">The link works for {{ $minutes }} minutes. If you didn't ask for it, ignore this email and your password stays as it is.</p>
                    <p style="margin:0;font-size:12px;color:#666;word-break:break-all">If the button doesn't open, copy this into your browser: {{ $url }}</p>
                    </div>
                </td></tr>
            </table>
            <table width="100%" cellpadding="0" cellspacing="0" style="max-width:700px"><tr><td align="center" style="padding:24px 20px 0"><p style="margin:0;font-size:11px;color:#aaa">{{ $businessName }} &middot; {{ $businessAddress }}</p></td></tr></table>
        </td></tr>
    </table>
</body>
</html>
