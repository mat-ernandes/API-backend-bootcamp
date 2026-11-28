# API-backend-bootcamp

## 1. Sobre o projeto

API backend segura de lembrete e confirmação de sessões para um consultório de psicologia.

Projeto da disciplina de Backend (Bootcamp Web com Backend Integrado), com foco em segurança. Roda localmente, com dados fictícios. Não há front-end: a psicóloga usa a API (por exemplo, via Postman ou PowerShell) e o paciente usa apenas as páginas públicas abertas pelo link do e-mail.

## 2. Como funciona (fluxo)

1. A psicóloga (única usuária do sistema, criada por seeder) faz login em `POST /api/auth/login` e recebe um token do Sanctum.
2. Com o token, ela cadastra pacientes (`/api/patients`) e sessões (`/api/appointments`). Toda sessão nasce com status `scheduled`.
3. O comando `lembretes:enviar` roda a cada 15 minutos pelo agendador do Laravel. Ele seleciona as sessões `scheduled`, sem lembrete enviado, que começam nas próximas 24 horas, e envia ao paciente um e-mail com data, hora e um link de uso único `{APP_URL}/sessao/{token}`.
4. O paciente abre o link, vê a data e a hora e escolhe **Confirmar**, **Cancelar** ou **Pedir remarcação**. O status muda para `confirmed`, `cancelled` ou `reschedule_requested`, e o link deixa de valer.
5. A psicóloga acompanha o status pela API: `GET /api/appointments?status=...&date=AAAA-MM-DD`.
6. Ao remarcar (alterar o `starts_at` da sessão pela API), o lembrete é reiniciado: `reminder_sent_at` volta a nulo, os links ainda não usados são apagados e, se a sessão estava `confirmed` ou `reschedule_requested` (e nenhum status foi enviado na requisição), ela volta para `scheduled`, para que o paciente confirme o novo horário.

## 3. Mecanismos de segurança

| Mecanismo | O que protege | Onde está no código |
|---|---|---|
| Senhas com argon2id (Hash do Laravel) | Dificulta quebrar as senhas por força bruta se o banco vazar | `HASH_DRIVER=argon2id` no `.env`; cast `'password' => 'hashed'` em `app/Models/User.php`; `Hash::check` em `AuthController::login` |
| Tokens Sanctum com expiração | Um token roubado deixa de funcionar após o prazo (padrão 60 min); no banco fica só o hash do token | `config/sanctum.php` (`expiration` = `SANCTUM_EXPIRATION`); `AuthController::login` |
| Logout revoga só o token atual | Encerra a sessão de um dispositivo sem afetar os outros | `AuthController::logout` |
| Sem rota de cadastro | Ninguém consegue criar conta: a única usuária é criada pelo seeder, com credenciais do `.env` e sem senha padrão | `routes/api.php`; `database/seeders/PsicologaSeeder.php` |
| Rate limit do login (5/min por e-mail + IP) | Força bruta e listas de senhas; responde 429 | `RateLimiter::for('login')` em `app/Providers/AppServiceProvider.php`; `throttle:login` em `routes/api.php` |
| Resposta genérica no login | Não revela se o e-mail existe: mesma resposta 401 "Credenciais inválidas" e verificação contra um hash fictício quando o e-mail não existe (tempo de resposta parecido) | `AuthController::login` (`DUMMY_HASH`) |
| Criptografia de e-mail e telefone | Dados de contato ilegíveis no banco e em backups sem o `APP_KEY` | cast `encrypted` em `app/Models/Patient.php`; colunas `text` em `create_patients_table` |
| Validação com FormRequest | Bloqueia dados malformados: obrigatórios, tamanhos, e-mail, telefone BR, datas, fim depois do início, início no futuro, paciente existente, status válido | `app/Http/Requests/*` (`LoginRequest`, `StorePatientRequest`, `UpdatePatientRequest`, `StoreAppointmentRequest`, `UpdateAppointmentRequest`, `IndexAppointmentRequest`) |
| Proteção contra mass assignment | Só campos validados são gravados, e `$fillable` explícito impede forjar `id`, `created_at`, `reminder_sent_at`, `used_at` | `$request->validated()` nos controllers; `$fillable` em `Patient`, `Appointment`, `AppointmentToken` |
| API Resources | Respostas só com os campos necessários (nunca hash de senha; a sessão mostra só id e nome do paciente) | `app/Http/Resources/PatientResource.php`, `AppointmentResource.php`; `AuthController::me` |
| Status como enum | Só os quatro estados previstos são aceitos | `app/Enums/AppointmentStatus.php` |
| Checagem de sobreposição com lock | Duas sessões não canceladas no mesmo horário, mesmo com requisições simultâneas (422) | `AppointmentController::ensureNoOverlap` (transação + `lockForUpdate`); `Appointment::scopeOverlapping` |
| Exclusão em cascata | Excluir paciente apaga suas sessões e tokens, sem registros órfãos | `cascadeOnDelete` nas migrations de `appointments` e `appointment_tokens` |
| Tokens de uso único guardados como hash | Link impossível de adivinhar (`random_bytes(32)`, base64url) e inútil se o banco vazar (só SHA-256 no banco); expira no início da sessão; consumo atômico impede duas ações com o mesmo link | `app/Models/AppointmentToken.php` (`issueFor`, `findActionable`, `consume`); `PatientSessionController::act` (transação + lock) |
| Formato do token validado antes do banco | Entradas arbitrárias (textos enormes, tentativas de injeção) não chegam à consulta | `AppointmentToken::hasValidFormat` (`PLAIN_REGEX`) |
| GET sem efeito colateral e POST com CSRF | Verificadores de link e prefetch do e-mail não confirmam/cancelam sozinhos; outro site não força a ação | `PatientSessionController::show`; formulários com `@csrf` em `resources/views/sessao/show.blade.php` |
| Página genérica para links inválidos | Não revela se o token não existe, expirou, já foi usado, é malformado ou se a sessão mudou de status (mesmo status 404 e mesmo corpo) | `PatientSessionController::invalid` |
| Cabeçalhos `no-referrer`, `no-store`, `noindex` | O token da URL não vaza pelo Referer, não fica em cache e não é indexado | `PatientSessionController::HEADERS`; metatags em `resources/views/sessao/layout.blade.php` |
| Rate limit das páginas públicas (10/min por IP) | Força bruta contra links e abuso das páginas; responde 429 | `RateLimiter::for('sessao-publica')` em `AppServiceProvider`; `throttle:sessao-publica` em `routes/web.php` |
| E-mail mínimo | Só primeiro nome, data, hora e link; nenhuma informação clínica | `app/Mail/SessionReminderMail.php`; `resources/views/emails/` |
| Envio sem duplicidade | Execuções simultâneas não enviam o lembrete duas vezes; falha no envio permite nova tentativa | `app/Console/Commands/SendSessionReminders.php` (`Cache::lock` por sessão, `reminder_sent_at` só após envio, update atômico); `withoutOverlapping()` em `routes/console.php` |
| Remarcação invalida links antigos | Link do horário anterior não altera a sessão remarcada | `AppointmentController::update` |
| Logs sem dados pessoais | Logs só com id da sessão, ação e classe do erro (sem nome, e-mail, telefone) | `SendSessionReminders::sendReminder`; `PatientSessionController::act` |
| Respostas JSON em `/api/*` | Erros (401, 404, 405, 422, 429) sempre em JSON, mesmo sem header `Accept`; sem páginas HTML com detalhes internos e sem redirecionamento para login | `bootstrap/app.php` (`shouldRenderJsonWhen`, `redirectGuestsTo`, render de `AuthenticationException`) |
| `APP_DEBUG=false` em produção | Evita exibir stack trace e detalhes internos em erros | Configuração do `.env` (o `.env.example` vem com `APP_DEBUG=true`, adequado só para desenvolvimento local) |

## 4. Tecnologias

- PHP 8.3
- Laravel 13
- Laravel Sanctum
- MySQL
- Mailpit (servidor de e-mail local para testes)

## 5. Requisitos e instalação (Windows com Laragon)

### Requisitos

- PHP 8.3+ com suporte a argon2id e extensões `pdo_mysql` e `pdo_sqlite` (o PHP do Laragon já atende)
- Composer
- MySQL
- Mailpit (incluído no Laragon)

### Passo a passo

1. Clone o repositório dentro de `C:\laragon\www`:

   ```powershell
   cd C:\laragon\www
   git clone https://github.com/mat-ernandes/API-backend-bootcamp.git
   cd API-backend-bootcamp
   ```

2. Instale as dependências:

   ```powershell
   composer install
   ```

3. Copie o arquivo de ambiente e gere a chave da aplicação:

   ```powershell
   copy .env.example .env
   php artisan key:generate
   ```

   > O `APP_KEY` também é a chave que criptografa e-mail e telefone dos pacientes. Se ele for trocado, os dados já gravados não poderão ser lidos.

4. Crie o banco e o usuário no MySQL (pelo HeidiSQL do Laragon ou pelo cliente `mysql`). Use uma senha própria no lugar do exemplo:

   ```sql
   CREATE DATABASE lembretes_consultorio CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   CREATE USER 'lembretes_app'@'localhost' IDENTIFIED BY 'troque-esta-senha';
   GRANT ALL PRIVILEGES ON lembretes_consultorio.* TO 'lembretes_app'@'localhost';
   FLUSH PRIVILEGES;
   ```

5. Configure o `.env` (valores de exemplo):

   ```dotenv
   APP_URL=http://localhost:8000
   APP_TIMEZONE=America/Sao_Paulo

   DB_CONNECTION=mysql
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_DATABASE=lembretes_consultorio
   DB_USERNAME=lembretes_app
   DB_PASSWORD=troque-esta-senha

   HASH_DRIVER=argon2id
   SANCTUM_EXPIRATION=60

   # Mailpit
   MAIL_MAILER=smtp
   MAIL_HOST=127.0.0.1
   MAIL_PORT=1025
   MAIL_USERNAME=null
   MAIL_PASSWORD=null
   MAIL_FROM_ADDRESS="lembretes@consultorio.test"

   # Psicóloga criada pelo PsicologaSeeder
   SEED_PSICOLOGA_EMAIL=psicologa@example.com
   SEED_PSICOLOGA_PASSWORD=troque-esta-senha
   ```

   Se `SEED_PSICOLOGA_EMAIL` ou `SEED_PSICOLOGA_PASSWORD` estiverem vazios, o seeder falha com uma mensagem explicando o que falta (não existe senha padrão).

6. Crie as tabelas e a psicóloga:

   ```powershell
   php artisan migrate
   php artisan db:seed
   ```

7. (Opcional) Crie dados de demonstração: 5 pacientes fictícios (e-mails `@teste.com`) e 6 sessões, algumas para amanhã. Este seeder **não** é chamado pelo `db:seed` padrão:

   ```powershell
   php artisan db:seed --class=DemoSeeder
   ```

## 6. Como rodar

> **Atenção:** se houver outro PHP no `PATH` (por exemplo, em `C:\Program Files\php`), ele pode não ter os drivers do MySQL/SQLite. Nesse caso, use o PHP do Laragon pelo caminho completo, por exemplo:
> `C:\laragon\bin\php\php-8.3.28-Win32-vs16-x64\php.exe artisan serve`
> (ou use o terminal do Laragon, que já coloca o PHP certo no `PATH`).

Em terminais separados:

```powershell
# 1. Servidor da API (http://localhost:8000)
php artisan serve

# 2. Mailpit (SMTP na porta 1025, caixa de entrada em http://localhost:8025)
#    Pelo menu do Laragon, ou diretamente:
C:\laragon\bin\mailpit\1.22.3\mailpit.exe

# 3. Agendador (roda lembretes:enviar a cada 15 minutos)
php artisan schedule:work
```

Para disparar os lembretes na hora, sem esperar o agendador:

```powershell
php artisan lembretes:enviar
```

Para conferir o agendamento: `php artisan schedule:list`.

## 7. Endpoints

Todas as rotas `/api/*` respondem em JSON. Nas rotas protegidas, envie `Authorization: Bearer {token}`.

### API

| Método | Rota | Proteção | Função |
|---|---|---|---|
| POST | `/api/auth/login` | Pública, rate limit 5/min (e-mail + IP) | Recebe `email` e `password`; devolve `token`, `token_type` e `expires_at` |
| POST | `/api/auth/logout` | `auth:sanctum` | Revoga o token atual |
| GET | `/api/auth/me` | `auth:sanctum` | Devolve `id`, `name` e `email` da psicóloga |
| GET | `/api/patients` | `auth:sanctum` | Lista pacientes (paginado, 15 por página, ordenado por nome) |
| POST | `/api/patients` | `auth:sanctum` | Cria paciente (`name`, `email`, `phone` opcional) |
| GET | `/api/patients/{id}` | `auth:sanctum` | Mostra paciente |
| PUT/PATCH | `/api/patients/{id}` | `auth:sanctum` | Atualiza paciente (campos opcionais) |
| DELETE | `/api/patients/{id}` | `auth:sanctum` | Exclui paciente e suas sessões (204) |
| GET | `/api/appointments` | `auth:sanctum` | Lista sessões (paginado, ordenado por início); filtros opcionais `?status=` e `?date=AAAA-MM-DD` |
| POST | `/api/appointments` | `auth:sanctum` | Cria sessão (`patient_id`, `starts_at`, `ends_at`), sempre com status `scheduled` |
| GET | `/api/appointments/{id}` | `auth:sanctum` | Mostra sessão |
| PUT/PATCH | `/api/appointments/{id}` | `auth:sanctum` | Atualiza horário, paciente ou `status`; mudar `starts_at` reinicia o lembrete |
| DELETE | `/api/appointments/{id}` | `auth:sanctum` | Exclui sessão (204) |

Status possíveis de uma sessão: `scheduled`, `confirmed`, `cancelled`, `reschedule_requested`.

### Páginas públicas do paciente (link do e-mail)

| Método | Rota | Proteção | Função |
|---|---|---|---|
| GET | `/sessao/{token}` | Token de uso único, rate limit 10/min por IP | Mostra data e hora da sessão e os três botões; não altera nada |
| POST | `/sessao/{token}/confirmar` | Token + CSRF, rate limit 10/min por IP | Status → `confirmed` |
| POST | `/sessao/{token}/cancelar` | Token + CSRF, rate limit 10/min por IP | Status → `cancelled` (libera o horário) |
| POST | `/sessao/{token}/remarcar` | Token + CSRF, rate limit 10/min por IP | Status → `reschedule_requested` |

O `route:list` também mostra rotas padrão do framework que não fazem parte da API do projeto: `/` (página inicial do Laravel), `/up` (health check), `/sanctum/csrf-cookie` e `/storage/{path}`.

## 8. Roteiro de demonstração

Exemplos em PowerShell, com a API rodando em `http://localhost:8000` e o Mailpit ligado.

1. **Login** (use as credenciais definidas no seu `.env`):

   ```powershell
   $h = @{ Accept = 'application/json' }
   $login = Invoke-RestMethod -Method Post -Uri http://localhost:8000/api/auth/login -Headers $h `
     -ContentType 'application/json' -Body '{"email":"psicologa@example.com","password":"troque-esta-senha"}'
   $h.Authorization = "Bearer $($login.token)"
   ```

2. **Criar e listar paciente, e criar uma sessão nas próximas 24h**:

   ```powershell
   $p = Invoke-RestMethod -Method Post -Uri http://localhost:8000/api/patients -Headers $h `
     -ContentType 'application/json' -Body '{"name":"Paciente Demo","email":"paciente.demo@teste.com","phone":"(14) 99999-0000"}'
   Invoke-RestMethod -Uri http://localhost:8000/api/patients -Headers $h

   $inicio = (Get-Date).AddHours(3).ToString('yyyy-MM-dd HH:00')
   $fim    = (Get-Date).AddHours(3).ToString('yyyy-MM-dd HH:50')
   $body = @{ patient_id = $p.data.id; starts_at = $inicio; ends_at = $fim } | ConvertTo-Json
   $s = Invoke-RestMethod -Method Post -Uri http://localhost:8000/api/appointments -Headers $h `
     -ContentType 'application/json' -Body $body
   ```

3. **Disparar o lembrete**:

   ```powershell
   php artisan lembretes:enviar
   ```

4. **Abrir o e-mail no Mailpit**: acesse http://localhost:8025 e abra "Lembrete da sua sessão".

5. **Confirmar pelo link**: clique em "Responder ao lembrete" (abre `http://localhost:8000/sessao/{token}`) e depois em **Confirmar**.

6. **Conferir o status na API e reabrir o link**:

   ```powershell
   Invoke-RestMethod -Uri "http://localhost:8000/api/appointments/$($s.data.id)" -Headers $h   # status: confirmed
   Invoke-RestMethod -Uri 'http://localhost:8000/api/appointments?status=confirmed' -Headers $h
   ```

   Ao abrir o mesmo link de novo, aparece "Link inválido ou expirado".

## 9. Testes

Os testes usam SQLite em memória (configurado no `phpunit.xml`), então não tocam no banco MySQL de desenvolvimento.

```powershell
php artisan test
```

O que cobrem (`tests/Feature`):

- **AuthTest**: login com token, resposta genérica para senha errada e e-mail inexistente, 422 de validação, rate limit (429 na 6ª tentativa, por e-mail + IP), `/me` com e sem token, logout revoga só o token atual, expiração do token, senha salva com `$argon2id$`, ausência de `/register`, seeder da psicóloga (cria com argon2id e falha sem variáveis).
- **PatientTest**: 401 sem token em todas as rotas de pacientes e sessões, e-mail e telefone criptografados no banco (consulta direta) e corretos pela API, CRUD, validações, mass assignment, exclusão em cascata.
- **AppointmentTest**: CRUD, status padrão, `reminder_sent_at` não definível pelo cliente, filtros por status e data, validações de datas, sobreposição (inclusive no update e ao reativar sessão cancelada), cancelada libera horário, remarcação reinicia lembrete/tokens/status, DemoSeeder no fuso de São Paulo.
- **ApiJsonResponsesTest**: 401, 404 e 405 em JSON mesmo sem header `Accept`.
- **SessionReminderCommandTest**: janela de 24h e status elegíveis, sem reenvio, trava contra execução simultânea, banco só com hash do token, conteúdo do e-mail (link, primeiro nome, data em português, sem dados extras), fuso de São Paulo, falha de envio com log sem dados pessoais e nova tentativa, comando no `schedule:list`.
- **PatientSessionPageTest**: GET não altera nada e envia os cabeçalhos de segurança, confirmar/cancelar/remarcar mudam o status e consomem o token, log sem dados pessoais, página genérica idêntica para token usado, expirado, inexistente, malformado, sessão iniciada ou em outro status, rate limit 429.

## 10. Limitações conhecidas

- **Rate limit do login por e-mail + IP**: um atacante que troque de IP ou de e-mail a cada tentativa não é barrado por essa regra.
- **Sem HTTPS no ambiente local**: tokens e senhas trafegam sem criptografia em `http://localhost`. Em produção, seria obrigatório usar HTTPS.
- **Sem regra de antecedência para cancelar**: o paciente pode cancelar pelo link até o horário de início da sessão.
- **E-mail criptografado**: não permite índice único nem busca por e-mail no banco (o texto cifrado muda a cada gravação).
- **Logs de ação sem trilha de auditoria persistente**: as ações ficam só no arquivo de log (`storage/logs/laravel.log`), sem tabela de auditoria.
- **Envio por WhatsApp**: não implementado; fica como evolução futura.
