<!DOCTYPE html>
<html lang="{{ \App\Support\PlayerLanguage::current() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <title>{{ __('Session ended') }}</title>
    <style>
        html, body { margin: 0; height: 100%; background: #04121f; }
        body { display: flex; align-items: center; justify-content: center; padding: 16px;
            color: #e2e8f0; font: 16px/1.5 system-ui, sans-serif; text-align: center; }
    </style>
</head>
<body>
    <p role="alert">{{ __('This game link has expired or was already used. Please open the game again.') }}</p>
</body>
</html>
