@extends('transbank-sandbox::layout')

@section('step')
    <label for="card-number">Número de tarjeta</label>
    <input id="card-number" name="card-number" inputmode="numeric" autocomplete="off" required>
    <button type="submit">Continuar</button>
@endsection
