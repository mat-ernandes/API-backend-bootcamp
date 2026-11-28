@extends('sessao.layout')

@section('title', 'Sua sessão')

@section('content')
    <h1>Sua sessão</h1>

    <p>Data e horário (horário de Brasília):</p>
    <p class="quando">{{ $date }}, às {{ $time }}</p>

    <p>O que você deseja fazer?</p>

    <form method="POST" action="{{ route('sessao.confirmar', $token) }}">
        @csrf
        <button type="submit" class="confirmar">Confirmar</button>
    </form>

    <form method="POST" action="{{ route('sessao.cancelar', $token) }}">
        @csrf
        <button type="submit" class="cancelar">Cancelar</button>
    </form>

    <form method="POST" action="{{ route('sessao.remarcar', $token) }}">
        @csrf
        <button type="submit" class="remarcar">Pedir remarcação</button>
    </form>

    <p class="aviso">Este link vale para uma única resposta.</p>
@endsection
