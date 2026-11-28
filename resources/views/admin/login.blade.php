<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Masuk | {{ config('app.name') }}</title>
    <link rel="stylesheet" href="{{ asset('css/admin.css') }}?v={{ filemtime(public_path('css/admin.css')) }}">
</head>
<body class="login-body">
<main class="login-card card">
    <h1>{{ config('app.name') }}</h1>
    <p class="muted">Masuk ke dashboard admin</p>

    <form method="POST" action="{{ route('admin.login.submit') }}" class="form">
        @csrf

        <div class="field">
            <label for="email">Email</label>
            <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus
                   autocomplete="username" class="input @error('email') is-invalid @enderror">
            @error('email')<p class="field-error">{{ $message }}</p>@enderror
        </div>

        <div class="field">
            <label for="password">Password</label>
            <input id="password" name="password" type="password" required
                   autocomplete="current-password" class="input @error('password') is-invalid @enderror">
            @error('password')<p class="field-error">{{ $message }}</p>@enderror
        </div>

        <label class="check">
            <input type="checkbox" name="remember" value="1"> Ingat saya di perangkat ini
        </label>

        <button type="submit" class="btn btn-primary btn-block">Masuk</button>
    </form>
</main>
</body>
</html>