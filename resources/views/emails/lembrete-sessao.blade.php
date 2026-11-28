<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Lembrete de sessão</title>
</head>
<body style="font-family: Arial, Helvetica, sans-serif; color: #1f2937; line-height: 1.5; max-width: 560px; margin: 0 auto; padding: 24px;">
    <p>Olá, {{ $firstName }}!</p>

    <p>Este é um lembrete da sua sessão:</p>

    <p style="font-size: 18px;"><strong>{{ $date }}, às {{ $time }}</strong> (horário de Brasília).</p>

    <p>Use o link abaixo para confirmar, cancelar ou pedir remarcação:</p>

    <p>
        <a href="{{ $url }}" style="display: inline-block; background: #1d4ed8; color: #ffffff; padding: 12px 20px; border-radius: 6px; text-decoration: none;">Responder ao lembrete</a>
    </p>

    <p style="font-size: 14px; color: #4b5563;">Se o botão não funcionar, copie e cole este endereço no navegador:<br>{{ $url }}</p>

    <p style="font-size: 14px; color: #4b5563;">O link é pessoal, vale para uma única resposta e expira no horário da sessão. Não o encaminhe a outras pessoas.</p>
</body>
</html>
