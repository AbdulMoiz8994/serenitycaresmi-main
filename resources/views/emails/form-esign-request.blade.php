<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Please sign: {{ $formName }} — {{ config('app.agency_name') }}</title>
</head>
<body style="margin:0;padding:0;background-color:#EEF3F0;font-family:Arial,Helvetica,sans-serif;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#EEF3F0;padding:32px 16px;">
    <tr>
        <td align="center">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:560px;background-color:#ffffff;border-radius:12px;overflow:hidden;border:1px solid #E3EAE6;">
                <tr>
                    <td style="background-color:#C94A9A;padding:20px 28px;">
                        <table role="presentation" cellpadding="0" cellspacing="0" border="0">
                            <tr>
                                <td style="width:36px;height:36px;background-color:#C94A9A;border-radius:10px;text-align:center;vertical-align:middle;color:#ffffff;font-weight:700;font-size:16px;font-family:Arial,Helvetica,sans-serif;">
                                    S
                                </td>
                                <td style="padding-left:12px;color:#FBF3E3;font-size:20px;font-weight:700;letter-spacing:-0.02em;font-family:Arial,Helvetica,sans-serif;">
                                    {{ config('app.agency_name') }}
                                </td>
                            </tr>
                        </table>
                    </td>
                </tr>
                <tr>
                    <td style="padding:28px 28px 8px;color:#122420;font-size:16px;line-height:1.5;">
                        <p style="margin:0 0 16px;">Hello {{ $signerName }},</p>
                        <p style="margin:0 0 16px;">Please review and electronically sign <strong>{{ $formName }}</strong>.</p>
                        <p style="margin:0 0 24px;">
                            <a href="{{ $signingUrl }}"
                               style="display:inline-block;background-color:#C94A9A;color:#ffffff;text-decoration:none;font-weight:700;font-size:14px;padding:12px 22px;border-radius:10px;">
                                Open &amp; sign form
                            </a>
                        </p>
                        <p style="margin:0 0 8px;color:#54655F;font-size:13px;">This secure link expires in 14 days.</p>
                        <p style="margin:0;color:#849790;font-size:12px;word-break:break-all;">
                            Or paste this link into your browser:<br>
                            <a href="{{ $signingUrl }}" style="color:#E569B6;">{{ $signingUrl }}</a>
                        </p>
                    </td>
                </tr>
                <tr>
                    <td style="padding:20px 28px 24px;border-top:1px solid #E3EAE6;color:#849790;font-size:12px;text-align:center;">
                        Sent via {{ config('app.agency_name') }}
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
