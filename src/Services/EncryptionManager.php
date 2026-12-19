<?php

namespace Eii\DocumentVault\Services;

use RuntimeException;

class EncryptionManager
{
    public function encrypt(string $plaintext): array
    {
        $key = $this->key();
        $nonce = random_bytes(12);
        $tag = '';
        $ciphertext = openssl_encrypt($plaintext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag);
        if ($ciphertext === false) throw new RuntimeException('Document encryption failed.');
        return ['contents' => $ciphertext, 'metadata' => ['algorithm' => 'aes-256-gcm', 'nonce' => base64_encode($nonce), 'tag' => base64_encode($tag), 'key_id' => config('document-vault.key_id', 'default')]];
    }

    public function decrypt(string $ciphertext, array $metadata): string
    {
        if (($metadata['algorithm'] ?? null) !== 'aes-256-gcm') throw new RuntimeException('Unsupported encryption algorithm.');
        $plain = openssl_decrypt($ciphertext, 'aes-256-gcm', $this->key(), OPENSSL_RAW_DATA, base64_decode($metadata['nonce'], true), base64_decode($metadata['tag'], true));
        if ($plain === false) throw new RuntimeException('Document decryption/authentication failed.');
        return $plain;
    }

    private function key(): string
    {
        $encoded = config('document-vault.encryption_key');
        if (! is_string($encoded) || $encoded === '') throw new RuntimeException('Set DOCUMENT_VAULT_KEY to a base64-encoded 32-byte key.');
        $key = base64_decode($encoded, true);
        if ($key === false || strlen($key) !== 32) throw new RuntimeException('DOCUMENT_VAULT_KEY must decode to exactly 32 bytes.');
        return $key;
    }
}
