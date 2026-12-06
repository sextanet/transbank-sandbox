@extends('transbank-sandbox::layout')

@section('step')
    <label for="vci">Resultado de la autenticación</label>
    <select id="vci" name="vci">
        <option value="Aceptar">Aceptar</option>
        <option value="Rechazar">Rechazar</option>
    </select>
    <button type="submit">Continuar</button>
@endsection
