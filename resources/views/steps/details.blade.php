@extends('transbank-sandbox::layout')

@section('step')
    <label for="card-exp">Vencimiento (MM/AA)</label>
    <input id="card-exp" name="card-exp" autocomplete="off" required>
    <label for="card-cvv">CVV</label>
    <input id="card-cvv" name="card-cvv" inputmode="numeric" autocomplete="off" required>
    <p>Te avisaremos a {{ $flow['email'] }}</p>
    <button type="submit">Es mi correo</button>
@endsection
