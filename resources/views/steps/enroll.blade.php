@extends('transbank-sandbox::layout')

@section('step')
    <p>Tarjeta terminada en {{ \SextaNet\TransbankSandbox\TestCard::from($flow['card'])->lastDigits() }}</p>
    <button type="submit">Inscribir mi tarjeta</button>
@endsection
