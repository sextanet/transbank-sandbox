<?php

namespace SextaNet\TransbankSandbox\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use SextaNet\TransbankSandbox\Exceptions\UnknownToken;
use SextaNet\TransbankSandbox\Outcome;
use SextaNet\TransbankSandbox\Product;
use SextaNet\TransbankSandbox\TestCard;
use SextaNet\TransbankSandbox\TransbankSandbox;

class ScreenController
{
    public function enter(Request $request): RedirectResponse
    {
        $token = (string) ($request->input('token_ws') ?? $request->input('TBK_TOKEN'));

        if ($this->flowOrFail($token)['step'] === 'done') {
            return redirect()->away(TransbankSandbox::resume()->returnUrl($token));
        }

        return redirect()->route('transbank-sandbox.screen', $token, 303);
    }

    public function show(string $token): Response|RedirectResponse
    {
        $flow = $this->flowOrFail($token);

        if ($flow['step'] === 'done') {
            return redirect()->away(TransbankSandbox::resume()->returnUrl($token));
        }

        if (config('transbank-sandbox.screens') !== 'full') {
            return $this->renderCards($flow);
        }

        return $this->render($flow);
    }

    public function choose(Request $request, string $token): Response|RedirectResponse
    {
        $sandbox = TransbankSandbox::resume();
        $flow = $this->flowOrFail($token);

        if ($flow['step'] === 'done') {
            return redirect()->away($sandbox->returnUrl($token));
        }

        $card = collect(TestCard::cases())->first(fn (TestCard $card): bool => $card->name === $request->input('card'));
        $action = $request->input('action');

        if (! $card || ! in_array($action, ['pay', 'bank-rejects'], true)) {
            return $this->renderCards($flow, 'Elige una de las tarjetas de prueba');
        }

        return redirect()->away($sandbox->resolve($token, Outcome::Approved, $card, authenticated: $action === 'pay'));
    }

    public function advance(Request $request, string $token): Response|RedirectResponse
    {
        $sandbox = TransbankSandbox::resume();
        $flow = $this->flowOrFail($token);

        if ($flow['step'] === 'done') {
            return redirect()->away($sandbox->returnUrl($token));
        }

        $changes = [];

        switch ($flow['step']) {
            case 'card':
                $card = TestCard::fromNumber((string) $request->input('card-number'));

                if (! $card) {
                    return $this->render($flow, 'Tarjeta no válida');
                }

                $changes['card'] = $card->value;
                break;

            case 'details':
                if (! preg_match('/^\d{2}\/\d{2}$/', (string) $request->input('card-exp')) || ! preg_match('/^\d{3,4}$/', (string) $request->input('card-cvv'))) {
                    return $this->render($flow, 'Revisa la fecha de vencimiento y el CVV');
                }
                break;

            case 'bank':
                if (preg_replace('/[^0-9kK]/', '', (string) $request->input('rutClient')) !== '111111111' || $request->input('passwordClient') !== '123') {
                    return $this->render($flow, 'RUT o clave incorrectos');
                }
                break;

            case 'auth':
                $vci = $request->input('vci');

                if (! in_array($vci, ['Aceptar', 'Rechazar'], true)) {
                    return $this->render($flow, 'Elige si aceptas o rechazas la autenticación');
                }

                return redirect()->away($sandbox->resolve($token, Outcome::Approved, TestCard::from($flow['card']), authenticated: $vci === 'Aceptar'));
        }

        $steps = Product::from($flow['product'])->steps();
        $changes['step'] = $steps[array_search($flow['step'], $steps, true) + 1];

        $sandbox->updateFlow($token, $changes);

        return redirect()->route('transbank-sandbox.screen', $token, 303);
    }

    public function cancel(string $token): RedirectResponse
    {
        $flow = $this->flowOrFail($token);
        $sandbox = TransbankSandbox::resume();

        if ($flow['step'] === 'done') {
            return redirect()->away($sandbox->returnUrl($token));
        }

        return redirect()->away($sandbox->resolve($token, Outcome::Cancelled));
    }

    /**
     * @return array<string, mixed>
     */
    private function flowOrFail(string $token): array
    {
        try {
            return TransbankSandbox::resume()->flow($token);
        } catch (UnknownToken) {
            abort(404, 'Unknown Transbank sandbox token.');
        }
    }

    /**
     * @param  array<string, mixed>  $flow
     */
    private function renderCards(array $flow, ?string $error = null): Response
    {
        return response()->view('transbank-sandbox::cards', [
            'flow' => $flow,
            'product' => Product::from($flow['product']),
            'cards' => TestCard::cases(),
            'error' => $error,
        ], $error ? 422 : 200);
    }

    /**
     * @param  array<string, mixed>  $flow
     */
    private function render(array $flow, ?string $error = null): Response
    {
        $product = Product::from($flow['product']);

        return response()->view("transbank-sandbox::steps.{$flow['step']}", [
            'flow' => $flow,
            'product' => $product,
            'error' => $error,
        ], $error ? 422 : 200);
    }
}
