@extends('emails.auth.layout', ['title' => 'Confirma tu correo | LeadsYa'])

@section('content')
    <p style="margin:0 0 8px;color:#00a99d;font-size:12px;font-weight:700;letter-spacing:1.6px;text-transform:uppercase;">Verificación de cuenta</p>
    <h1 style="margin:0 0 18px;font-size:25px;line-height:1.3;color:#28223a;">Hola {{ $user->name }}, confirma tu correo</h1>
    <p style="margin:0 0 24px;font-size:15px;line-height:1.7;color:#5c5968;">
        Confirma que esta dirección de correo te pertenece para continuar usando tu cuenta de LeadsYa.
    </p>
    <table role="presentation" cellpadding="0" cellspacing="0" style="margin:0 0 24px;">
        <tr>
            <td align="center" style="border-radius:10px;background:#6b35a0;">
                <a href="{{ $verificationUrl }}" style="display:inline-block;padding:14px 24px;border:1px solid #6b35a0;border-radius:10px;color:#ffffff;font-size:15px;font-weight:700;text-decoration:none;">Confirmar correo</a>
            </td>
        </tr>
    </table>
    <p style="margin:0 0 10px;font-size:13px;line-height:1.6;color:#777486;">El enlace vence en {{ $expiresIn }} minutos. Si vence antes de que confirmes tu cuenta, solicita que te enviemos uno nuevo.</p>
    <p style="margin:0;font-size:13px;line-height:1.6;color:#777486;">Si el botón no funciona, copia este enlace en tu navegador:</p>
    <p style="margin:8px 0 0;word-break:break-all;font-size:12px;line-height:1.6;"><a href="{{ $verificationUrl }}" style="color:#65327c;">{{ $verificationUrl }}</a></p>
@endsection
