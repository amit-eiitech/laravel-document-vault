@php
    $brandName = config('document-vault.share_brand_name') ?: 'Eii Document Vault';
    $theme = config('document-vault.share_theme', 'dark');
@endphp
<!doctype html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $brandName }} | Protected document</title>
    @if (config('document-vault.share_favicon'))
        <link rel="icon" href="{{ asset(config('document-vault.share_favicon')) }}">
    @endif
    <link rel="stylesheet" href="{{ asset('vendor/document-vault/document-vault.css') }}">
</head>

<body class="vault-theme-{{ $theme }} min-h-screen bg-vault-bg px-4 py-12 font-sans text-vault-text sm:py-20">
    <main class="mx-auto w-full max-w-md">
        <section class="overflow-hidden rounded-2xl border border-vault-border bg-vault-surface shadow-lg shadow-vault-border/60">
            <header class="flex min-h-20 items-center justify-center gap-3 border-b border-vault-border px-6 py-5">
                @if (config('document-vault.share_logo'))
                    <img src="{{ asset(config('document-vault.share_logo')) }}" alt="" class="max-h-12 max-w-52 object-contain">
                @endif
                <span class="text-base font-semibold tracking-tight text-vault-text">{{ $brandName }}</span>
            </header>

            <div class="px-6 py-8 sm:px-8 sm:py-10">
                <p class="text-sm font-medium text-vault-primary-text">Password protected</p>
                <h1 class="mt-2 text-2xl font-semibold tracking-tight text-vault-text">Enter your password</h1>
                <p class="mt-3 text-sm leading-6 text-vault-text/70">Enter the password provided by the sender to view this document.</p>

                @if ($errors->any())
                    <div role="alert" class="mt-6 rounded-lg border border-vault-danger/30 bg-vault-danger/5 px-4 py-3 text-sm text-vault-danger">
                        {{ $errors->first() }}
                    </div>
                @endif

                <form method="post" action="{{ route('document-vault.share.unlock', ['token' => $token]) }}" class="mt-7">
                    @csrf
                    <label for="password" class="block text-sm font-medium text-vault-text/80">Password</label>
                    <input id="password" name="password" type="password" required autocomplete="current-password" autofocus class="mt-2 block min-h-11 w-full rounded-lg border border-vault-border bg-vault-input px-3 py-2 text-base text-vault-text shadow-sm outline-none transition placeholder:text-vault-muted focus:border-vault-primary focus:ring-2 focus:ring-vault-primary/20">
                    <button type="submit" class="mt-5 inline-flex min-h-11 w-full items-center justify-center rounded-lg bg-vault-primary px-5 py-3 text-sm font-semibold text-white transition hover:bg-vault-primary-light hover:text-vault-primary-ink focus:outline-none focus:ring-2 focus:ring-vault-primary focus:ring-offset-2">
                        Continue to document
                    </button>
                </form>
            </div>
        </section>
        <p class="mt-5 text-center text-xs text-vault-text/60">Your password is used only to unlock this shared document.</p>
    </main>
</body>

</html>
