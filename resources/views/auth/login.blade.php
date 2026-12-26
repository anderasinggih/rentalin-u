<!DOCTYPE html>
<html lang="id" data-theme="rentalin-dark">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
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
        <input id="loginEmail" name="email" type="email" autocomplete="email" value="{{ old('email', 'owner@rentalin.test') }}" required autofocus class="input input-sm bg-base-100 border border-base-300 rounded-xl w-full mt-1" />
      </div>
      <div>
        <label for="loginPass" class="text-xs opacity-65 pl-1">Password</label>
        <input id="loginPass" name="password" type="password" autocomplete="current-password" value="password" required class="input input-sm bg-base-100 border border-base-300 rounded-xl w-full mt-1" />
      </div>
      <label class="flex items-center gap-2 text-xs cursor-pointer">
        <input type="checkbox" name="remember" checked class="checkbox checkbox-xs checkbox-primary" />
        <span>Ingat saya</span>
      </label>
      <button type="submit" class="btn btn-sm btn-primary rounded-full w-full">Masuk</button>
    </form>

    <div class="pt-3 border-t border-base-300 space-y-1.5 text-xs">
      <div class="opacity-60">Akun Demo (password: password)</div>
      <div class="flex flex-wrap gap-1.5">
        <button type="button" onclick="fillDemo('owner@rentalin.test')" class="btn btn-xs btn-secondary rounded-full">Owner</button>
        <button type="button" onclick="fillDemo('pwt@rentalin.test')" class="btn btn-xs btn-secondary rounded-full">Admin Purwokerto</button>
        <button type="button" onclick="fillDemo('jog@rentalin.test')" class="btn btn-xs btn-secondary rounded-full">Admin Yogyakarta</button>
      </div>
    </div>
  </div>

  <script>
    function fillDemo(email) {
      document.getElementById('loginEmail').value = email;
      document.getElementById('loginPass').value = 'password';
    }
  </script>
</body>
</html>
