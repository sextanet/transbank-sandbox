<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Sandbox de Transbank</title>
    <style>
        body { font-family: system-ui, sans-serif; background: #f4f4f5; color: #18181b; margin: 0; padding: 2rem 1rem; }
        main { max-width: 26rem; margin: 0 auto; background: #fff; border-radius: .75rem; padding: 1.5rem; box-shadow: 0 1px 3px rgb(0 0 0 / .1); }
        .badge { display: inline-block; font-size: .75rem; background: #fef3c7; color: #92400e; border-radius: 999px; padding: .15rem .6rem; }
        label { display: block; margin: .75rem 0 .25rem; font-size: .875rem; }
        input, select { width: 100%; box-sizing: border-box; padding: .5rem; border: 1px solid #d4d4d8; border-radius: .375rem; font: inherit; }
        button { margin-top: 1rem; width: 100%; padding: .6rem; border: 0; border-radius: .375rem; background: #18181b; color: #fff; font: inherit; cursor: pointer; }
        .secondary { background: transparent; color: #52525b; text-decoration: underline; }
        .error { color: #b91c1c; font-size: .875rem; }
        .amount { font-size: 1.5rem; font-weight: 600; }
    </style>
</head>
<body>
<main>
    <span class="badge">Sandbox de pruebas</span>

    @isset($flow['amount'])
        <p class="amount">${{ number_format($flow['amount'], 0, ',', '.') }}</p>
    @endisset

    @if ($error)
        <p class="error" role="alert">{{ $error }}</p>
    @endif

    <form method="POST" action="{{ route('transbank-sandbox.advance', $flow['token']) }}">
        @yield('step')
    </form>

    <form method="POST" action="{{ route('transbank-sandbox.cancel', $flow['token']) }}">
        <button type="submit" class="secondary">{{ $product->cancelLabel() }}</button>
    </form>
</main>
</body>
</html>
