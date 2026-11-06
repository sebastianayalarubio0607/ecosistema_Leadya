@extends('emails.auth.layout', ['title' => 'Restablece tu contraseña | LeadsYa'])

@section('content')
    <p style="margin:0 0 8px;color:#00a99d;font-size:12px;font-weight:700;letter-spacing:1.6px;text-transform:uppercase;">Seguridad de cuenta</p>
    <h1 style="margin:0 0 18px;font-size:25px;line-height:1.3;color:#28223a;">Hola {{ $user->name }}, define tu contraseña</h1>
    <p style="margin:0 0 24px;font-size:15px;line-height:1.7;color:#5c5968;">
        Recibimos una solicitud para definir o restablecer la contraseña de tu cuenta de LeadsYa.
    </p>
    <table role="presentation" cellpadding="0" cellspacing="0" style="margin:0 0 24px;">
        <tr>
            <td align="center" style="border-radius:10px;background:#6b35a0;">
                <a href="{{ $resetUrl }}" style="display:inline-block;padding:14px 24px;border:1px solid #6b35a0;border-radius:10px;color:#ffffff;font-size:15px;font-weight:700;text-decoration:none;">Definir contraseña</a>
            </td>
        </tr>
    </table>
    <p style="margin:0 0 10px;font-size:13px;line-height:1.6;color:#777486;">El enlace vence en {{ $expiresIn }} minutos. Después deberás solicitar uno nuevo.</p>
    <p style="margin:0;font-size:13px;line-height:1.6;color:#777486;">Si no solicitaste este cambio, ignora el mensaje; tu contraseña actual seguirá activa.</p>
    <p style="margin:16px 0 0;font-size:13px;line-height:1.6;color:#777486;">Si el botón no funciona, copia este enlace en tu navegador:</p>
    <p style="margin:8px 0 0;word-break:break-all;font-size:12px;line-height:1.6;"><a href="{{ $resetUrl }}" style="color:#65327c;">{{ $resetUrl }}</a></p>
@endsection
