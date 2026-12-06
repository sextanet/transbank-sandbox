<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Banco de pruebas</title>
    <style>
        body { font-family: system-ui, sans-serif; background: #f4f4f5; color: #18181b; margin: 0; padding: 2rem 1rem; }
        main { max-width: 34rem; margin: 0 auto; }
        header { display: flex; justify-content: space-between; align-items: baseline; margin-bottom: 1rem; }
        h1 { font-size: 1.25rem; margin: 0; }
        .badge { font-size: .75rem; background: #fef3c7; color: #92400e; border-radius: 999px; padding: .15rem .6rem; }
        .amount { font-size: 1.5rem; font-weight: 600; margin: 0 0 1rem; }
        .error { color: #b91c1c; font-size: .875rem; }
        .cards { display: grid; gap: .75rem; }
        .card { display: flex; justify-content: space-between; align-items: center; gap: 1rem; background: #fff; border-radius: .75rem; padding: 1rem; box-shadow: 0 1px 3px rgb(0 0 0 / .1); }
        .card strong { display: block; }
        .card small { color: #52525b; }
        .approves { color: #15803d; }
        .rejects { color: #b91c1c; }
        .actions { display: flex; gap: .5rem; }
        button { padding: .5rem .75rem; border: 0; border-radius: .375rem; background: #18181b; color: #fff; font: inherit; cursor: pointer; }
        button.secondary { background: #e4e4e7; color: #18181b; }
        .cancel { margin-top: 1.5rem; text-align: center; }
        .cancel button { background: transparent; color: #52525b; text-decoration: underline; }
    </style>
</head>
<body>
<main>
    <header>
        <h1>Banco de pruebas</h1>
        <span class="badge">Sandbox de Transbank</span>
    </header>

    @isset($flow['amount'])
        <p class="amount">${{ number_format($flow['amount'], 0, ',', '.') }}</p>
    @else
        <p>Inscripción de tarjeta para {{ $flow['email'] }}</p>
    @endisset

    @if ($error)
        <p class="error" role="alert">{{ $error }}</p>
    @endif

    <div class="cards">
        @foreach ($cards as $card)
            <form class="card" method="POST" action="{{ route('transbank-sandbox.choose', $flow['token']) }}" data-card="{{ $card->name }}">
                <input type="hidden" name="card" value="{{ $card->name }}">
                <div>
                    <strong>{{ $card->type() }} terminada en {{ $card->lastDigits() }}</strong>
                    @if ($card->outcome() === \SextaNet\TransbankSandbox\Outcome::Approved)
                        <small class="approves">Aprueba</small>
                    @else
                        <small class="rejects">Rechaza</small>
                    @endif
                </div>
                <div class="actions">
                    <button type="submit" name="action" value="pay" data-action="pay">{{ $product->payLabel() }}</button>
                    <button type="submit" name="action" value="bank-rejects" data-action="bank-rejects" class="secondary">El banco rechaza</button>
                </div>
            </form>
        @endforeach
    </div>

    <form class="cancel" method="POST" action="{{ route('transbank-sandbox.cancel', $flow['token']) }}">
        <button type="submit">{{ $product->cancelLabel() }}</button>
    </form>
</main>
</body>
</html>
