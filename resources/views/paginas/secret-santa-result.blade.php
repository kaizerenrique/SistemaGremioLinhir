<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow,noarchive">
    <meta name="referrer" content="no-referrer">
    <title>{{ $event->name }} · Resultado privado</title>
    <style>
        :root {
            color-scheme: dark;
            --linhir-background: #121212;
            --linhir-surface: #1D1D1D;
            --linhir-surface-raised: #252525;
            --linhir-border: #9A8667;
            --linhir-text: #F0E6D2;
            --linhir-muted: #B8AD9B;
            --linhir-red: #C54B47;
            --linhir-gold: #D4B44A;
        }

        body {
            margin: 0;
            min-height: 100vh;
            padding: 2rem 1rem;
            background: radial-gradient(ellipse at top, #252525 0, var(--linhir-background) 70%);
            color: var(--linhir-text);
            font: 16px/1.6 system-ui, sans-serif;
        }

        main {
            max-width: 42rem;
            margin: 0 auto;
            padding: clamp(1.25rem, 5vw, 2rem);
            border: 1px solid var(--linhir-border);
            border-top: 3px solid var(--linhir-red);
            border-radius: 0.75rem;
            background: var(--linhir-surface);
            box-shadow: 0 1.5rem 4rem rgb(0 0 0 / 35%);
        }

        h1, h2 { line-height: 1.25; }
        h1 { margin-top: 0.35rem; }
        h2 { color: var(--linhir-gold); }
        .brand {
            margin: 0;
            color: var(--linhir-gold);
            font-size: 0.8rem;
            font-weight: 700;
            letter-spacing: 0.2em;
        }
        .muted { color: var(--linhir-muted); }
        .friend {
            margin: 1.5rem 0;
            padding: 1rem 1.25rem;
            border: 1px solid var(--linhir-border);
            border-left: 4px solid var(--linhir-red);
            border-radius: 0.5rem;
            background: var(--linhir-surface-raised);
            font-size: 1.25rem;
        }
        .friend strong { color: var(--linhir-gold); }
        img {
            display: block;
            max-width: 100%;
            max-height: 32rem;
            margin-top: 1rem;
            border: 1px solid var(--linhir-border);
            border-radius: 0.5rem;
            background: var(--linhir-surface-raised);
        }
    </style>
</head>
<body>
    <main>
        <p class="brand">LINHIR</p>
        <p class="muted">{{ $event->name }}</p>
        <h1>Tu resultado de amigo secreto</h1>
        <p class="muted">Hola, {{ $participant->participant_name }}.</p>
        @if($event->description)
            <section>
                <h2>Descripción e instrucciones</h2>
                <p class="muted" style="white-space: pre-line">{{ $event->description }}</p>
            </section>
        @endif
        <div class="friend">
            Tu amigo secreto es <strong>{{ $participant->recipient_name }}</strong>.
        </div>
        <h2>Tu cofre</h2>
        <p class="muted">Esta es la localización del cofre que te corresponde.</p>
        <img src="{{ route('events.secret-santa.image', ['token' => request()->route('token')]) }}"
            alt="Localización del cofre de {{ $participant->participant_name }}">
    </main>
</body>
</html>
