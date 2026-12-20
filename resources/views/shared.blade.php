@php
    $brandName = config('document-vault.share_brand_name') ?: 'Eii Document Vault';
    $theme = config('document-vault.share_theme', 'dark');
@endphp
<!doctype html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $brandName }} | Shared document</title>
    @if (config('document-vault.share_favicon'))
        <link rel="icon" href="{{ asset(config('document-vault.share_favicon')) }}">
    @endif
    <link rel="stylesheet" href="{{ asset('vendor/document-vault/document-vault.css') }}">
</head>

<body class="vault-theme-{{ $theme }} min-h-screen bg-vault-bg px-4 py-12 font-sans text-vault-text sm:py-20">
    <main class="mx-auto w-full max-w-xl">
        <section class="overflow-hidden rounded-2xl border border-vault-border bg-vault-surface shadow-lg shadow-vault-border/60">
            <header class="flex min-h-20 items-center justify-center gap-3 border-b border-vault-border px-6 py-5">
                @if (config('document-vault.share_logo'))
                    <img src="{{ asset(config('document-vault.share_logo')) }}" alt="" class="max-h-12 max-w-52 object-contain">
                @endif
                <span class="text-base font-semibold tracking-tight text-vault-text">{{ $brandName }}</span>
            </header>

            <div class="px-6 py-8 sm:px-10 sm:py-10">
                <p class="text-sm font-medium text-vault-primary-text">Document shared with you</p>
                <h1 class="mt-2 text-2xl font-semibold tracking-tight text-vault-text">Your document is ready</h1>
                <p class="mt-3 text-sm leading-6 text-vault-text/70">
                    You are viewing revision R{{ $share->version->revision }}.
                </p>

                <div class="mt-8 flex flex-col gap-3 sm:flex-row">
                    @if ($share->allow_preview)
                        <a href="{{ route('document-vault.share.preview', ['token' => $token]) }}" target="_blank" rel="noopener" class="inline-flex min-h-11 flex-1 items-center justify-center rounded-lg bg-vault-primary px-5 py-3 text-sm font-semibold text-white transition hover:bg-vault-primary-light hover:text-vault-primary-ink focus:outline-none focus:ring-2 focus:ring-vault-primary focus:ring-offset-2">
                            Preview document
                        </a>
                    @endif
                    @if ($share->allow_download)
                        <a href="{{ route('document-vault.share.download', ['token' => $token]) }}" class="inline-flex min-h-11 flex-1 items-center justify-center rounded-lg border border-vault-border bg-vault-surface px-5 py-3 text-sm font-semibold text-vault-text/80 transition hover:bg-vault-bg focus:outline-none focus:ring-2 focus:ring-vault-primary focus:ring-offset-2">
                            Download document
                        </a>
                    @endif
                </div>
            </div>
        </section>
        <p class="mt-5 text-center text-xs text-vault-text/60">This secure link provides access to a specific document revision.</p>
    </main>
</body>

</html>
