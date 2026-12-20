<?php

namespace Eii\DocumentVault\Http\Controllers;

use Illuminate\Routing\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Eii\DocumentVault\Models\DocumentShare;
use Eii\DocumentVault\Models\DocumentAccessLog;
use Symfony\Component\HttpFoundation\Response;

class SharedDocumentController extends Controller
{
    public function show(Request $request, string $token)
    {
        $share = $this->findShare($token);
        if (! $share || ! $share->isAccessible()) abort(404);
        $this->log($share, 'view');
        if ($share->password_hash && ! $request->session()->get('document_vault_unlocked_'.$share->id)) {
            return response()->view(config('document-vault.share_views.password', 'document-vault::password'), ['token' => $token]);
        }
        return response()->view(config('document-vault.share_views.shared', 'document-vault::shared'), ['share' => $share, 'token' => $token]);
    }

    public function unlock(Request $request, string $token)
    {
        $request->validate(['password' => ['required', 'string', 'max:1024']]);
        $share = $this->findShare($token);
        if (! $share || ! $share->isAccessible()) abort(404);
        $key = 'document-vault-password:'.$share->id.'|'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, (int) config('document-vault.share_password_max_attempts', 8))) abort(429);
        if (! $share->password_hash || ! Hash::check($request->password, $share->password_hash)) {
            RateLimiter::hit($key, 300);
            $this->log($share, 'password_failed');
            return back()->withErrors(['password' => 'The password is incorrect.']);
        }
        RateLimiter::clear($key);
        $request->session()->put('document_vault_unlocked_'.$share->id, true);
        $this->log($share, 'password_accepted');
        return redirect()->route('document-vault.share.show', ['token' => $token]);
    }

    public function download(Request $request, string $token)
    {
        $share = $this->authorizedShare($request, $token);
        if (! $share->allow_download) abort(403);
        $locked = DocumentShare::query()->whereKey($share->id)->lockForUpdate();
        $share = \Illuminate\Support\Facades\DB::transaction(function () use ($locked) {
            $fresh = $locked->firstOrFail();
            if (! $fresh->isAccessible()) abort(404);
            $fresh->increment('download_count');
            return $fresh;
        });
        $this->log($share, 'download');
        $version = $share->version;
        return response($version->contents(), 200, [
            'Content-Type' => $version->mime_type,
            'Content-Disposition' => 'attachment; filename="'.$version->downloadFilename().'"',
            'Content-Length' => (string) $version->file_size,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function preview(Request $request, string $token)
    {
        $share = $this->authorizedShare($request, $token);
        if (! $share->allow_preview) abort(403);
        $version = $share->version;
        $this->log($share, 'preview');
        return response($version->contents(), 200, ['Content-Type' => $version->mime_type, 'Content-Disposition' => 'inline; filename="'.$version->downloadFilename().'"', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    private function authorizedShare(Request $request, string $token): DocumentShare
    {
        $share = $this->findShare($token);
        if (! $share || ! $share->isAccessible()) abort(404);
        if ($share->password_hash && ! $request->session()->get('document_vault_unlocked_'.$share->id)) abort(403);
        return $share;
    }

    private function findShare(string $token): ?DocumentShare
    {
        if (! preg_match('/^[A-Za-z0-9]{40,100}$/', $token)) return null;
        return DocumentShare::query()->where('token_hash', hash('sha256', $token))->first();
    }

    private function log(DocumentShare $share, string $event): void
    {
        DocumentAccessLog::create(['share_id' => $share->id, 'event' => $event, 'ip_address' => request()->ip(), 'user_agent' => substr((string) request()->userAgent(), 0, 1000), 'metadata' => [], 'created_at' => now()]);
    }
}
