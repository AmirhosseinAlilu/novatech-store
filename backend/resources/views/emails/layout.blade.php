<!DOCTYPE html>
<html lang="en" dir="ltr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ?? config('app.name', 'NovaTech Store') }}</title>
</head>
<body style="margin:0;padding:0;background:#f5f5f5;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;direction:ltr;text-align:left;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f5f5f5;padding:24px 0;">
    <tr>
        <td align="center">
            <table role="presentation" width="560" cellpadding="0" cellspacing="0" style="max-width:560px;width:100%;background:#ffffff;border-radius:8px;overflow:hidden;box-shadow:0 1px 3px rgba(0,0,0,0.08);">
                <tr>
                    <td style="background:#1a56db;color:#ffffff;padding:20px 28px;font-size:18px;font-weight:bold;">
                        {{ config('app.name', 'NovaTech Store') }}
                    </td>
                </tr>
                <tr>
                    <td style="padding:28px;">
                        @yield('content')
                    </td>
                </tr>
                <tr>
                    <td style="padding:16px 28px;border-top:1px solid #e5e7eb;font-size:12px;color:#6b7280;">
                        {{ config('app.name', 'NovaTech Store') }} — This email was sent due to recent activity on your account.
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
