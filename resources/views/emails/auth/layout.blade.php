<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta http-equiv="x-ua-compatible" content="ie=edge">
    <title>{{ $title ?? 'LeadsYa' }}</title>
</head>
<body style="margin:0;padding:0;background:#f1f0f6;font-family:Arial,Helvetica,sans-serif;color:#202033;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f1f0f6;padding:32px 12px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;">
                    <tr>
                        <td align="center" style="padding:8px 12px 24px;">
                            <span style="display:inline-block;font-size:26px;font-weight:700;letter-spacing:.3px;color:#65327c;">Leads<span style="color:#00a99d;">Ya</span></span>
                        </td>
                    </tr>
                    <tr>
                        <td style="border-radius:18px;background:#ffffff;padding:36px 34px;box-shadow:0 14px 40px rgba(39,23,61,.10);">
                            @yield('content')
                        </td>
                    </tr>
                    <tr>
                        <td align="center" style="padding:22px 12px 6px;font-size:12px;line-height:19px;color:#777486;">
                            Mensaje automático de LeadsYa. Si no solicitaste esta acción, puedes ignorar este correo.<br>
                            &copy; {{ now()->year }} LeadsYa. Todos los derechos reservados.
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
