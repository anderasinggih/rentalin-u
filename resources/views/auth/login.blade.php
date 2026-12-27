<!DOCTYPE html>
<html lang="id" translate="no" class="notranslate" data-theme="rentalin-dark">
<head>
  <meta charset="UTF-8" />
  <meta name="google" content="notranslate" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover" />
  <meta name="theme-color" content="#0a0a0c" />
  <title>Masuk — Rentalin</title>
  <link rel="manifest" href="/manifest.webmanifest" />
  @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-base-100 text-base-content min-h-screen grid place-items-center p-4">

  <div class="w-full max-w-sm bg-base-200 border border-base-300 rounded-3xl p-6 space-y-5">
    <div>
      <h1 class="text-xl font-bold tracking-tight">Rentalin</h1>
      <p class="text-xs opacity-60 mt-1">Masuk ke dashboard penyewaan</p>
    </div>

    @if($errors->any())
      <div class="bg-error text-error-content rounded-xl px-3 py-2 text-xs">
        {{ $errors->first() }}
      </div>
    @endif

    <form method="POST" action="{{ route('login.attempt') }}" class="space-y-3">
      @csrf
      <div>
        <label for="loginEmail" class="text-xs opacity-65 pl-1">Email</label>
        <input id="loginEmail" name="email" type="email" autocomplete="email" value="{{ old('email') }}" placeholder="nama@email.com" required autofocus class="input input-sm bg-base-100 border border-base-300 rounded-xl w-full mt-1" />
      </div>
      <div>
        <label for="loginPass" class="text-xs opacity-65 pl-1">Password</label>
        <input id="loginPass" name="password" type="password" autocomplete="current-password" placeholder="Masukkan password" required class="input input-sm bg-base-100 border border-base-300 rounded-xl w-full mt-1" />
      </div>
      <label class="flex items-center gap-2 text-xs cursor-pointer">
        <input type="checkbox" name="remember" checked class="checkbox checkbox-xs checkbox-primary" />
        <span>Ingat saya selama 30 hari</span>
      </label>
      <button type="submit" class="btn btn-sm btn-primary rounded-full w-full">Masuk</button>
    </form>
  </div>

</body>
</html>
