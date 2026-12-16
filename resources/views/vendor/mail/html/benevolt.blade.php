<!doctype html>
<html lang="fr">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <title>{{ $subject }}</title>
    <style>
        @media only screen and (max-width: 600px) {
            .bv-page { padding: 16px 10px !important; }
            .bv-card { padding: 24px 20px !important; }
            .bv-title { font-size: 24px !important; line-height: 30px !important; }
            .bv-button { display: block !important; padding: 14px 12px !important; }
            .bv-brand { font-size: 28px !important; }
        }
    </style>
</head>
<body class="bv-body">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" bgcolor="#f6f6f8">
    <tr><td class="bv-page" align="center">
        <!--[if mso]><table role="presentation" width="580" align="center"><tr><td><![endif]-->
        <table class="bv-wrap" role="presentation" width="100%" cellpadding="0" cellspacing="0" align="center">
            <tr><td class="bv-brand" align="center">benevolt</td></tr>
            <tr><td class="bv-card" bgcolor="#ffffff">
                <h1 class="bv-title">{{ preg_replace('/\s+[—–-]\s+Benevolt$/u', '', $subject ?: 'Votre compte Benevolt') }}</h1>
                <p class="bv-greeting">{{ $greeting ?: 'Bonjour,' }}</p>
                @foreach ($introLines as $line)
                    @if (\Illuminate\Support\Str::startsWith((string) $line, ['« ', 'Votre message :', 'Adresse IP :']))
                        <p class="bv-excerpt">{{ $line }}</p>
                    @else
                        <p>{{ $line }}</p>
                    @endif
                @endforeach
                @if ($actionText && $actionUrl)
                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
                        <tr><td class="bv-action" align="center">
                            <a class="bv-button" href="{{ $actionUrl }}" target="_blank" rel="noopener">{{ $actionText }}</a>
                        </td></tr>
                    </table>
                @endif
                @foreach ($outroLines as $line)
                    <p class="bv-note">{{ $line }}</p>
                @endforeach
                <p class="bv-signature">{{ $salutation ?: 'L’équipe Benevolt' }}</p>
                @if ($actionText && $actionUrl)
                    <p class="bv-help">Si le bouton ne fonctionne pas, copiez ce lien dans votre navigateur.<br>
                        <a class="bv-link" href="{{ $actionUrl }}">{{ $displayableActionUrl }}</a>
                    </p>
                @endif
            </td></tr>
            <tr><td class="bv-footer" align="center">© {{ date('Y') }} Benevolt</td></tr>
        </table>
        <!--[if mso]></td></tr></table><![endif]-->
    </td></tr>
</table>
</body>
</html>
