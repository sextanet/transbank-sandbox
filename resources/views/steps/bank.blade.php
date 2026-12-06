@extends('transbank-sandbox::layout')

@section('step')
    <p>Autenticación del banco</p>
    <label for="rutClient">RUT</label>
    <input id="rutClient" name="rutClient" autocomplete="off" required>
    <label for="passwordClient">Clave</label>
    <input id="passwordClient" name="passwordClient" type="password" autocomplete="off" required>
    <button type="submit">Aceptar</button>
@endsection
