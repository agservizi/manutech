<?php

namespace App\Services;

use App\Support\Helpers;

class RemoteAgentService
{
    /**
     * Provision a temporary token from the configured remote agent backend.
     *
     * @param array $session Minimal session context (id, ticket_id, device_id, room_id, operator).
     *
     * @return array|null Returns associative array with token data or null when tokening is disabled/unavailable.
     */
    public static function provisionToken(array $session): ?array
    {
        $config = Helpers::config('remote_agent', []);

        if (!is_array($config) || empty($config['enabled'])) {
            return null;
        }

        $endpoint = $config['api_token_endpoint'] ?: $config['api_url'];
        if (!$endpoint) {
            Helpers::logEvent('remote_agent', 'API endpoint mancante per la generazione token', $session['id'] ?? null);
            return null;
        }

        if (!function_exists('curl_init')) {
            Helpers::logEvent('remote_agent', 'Estensione cURL non disponibile', $session['id'] ?? null);
            return null;
        }

        $payload = [
            'session_id' => $session['id'] ?? null,
            'ticket_id' => $session['ticket_id'] ?? null,
            'device_id' => $session['device_id'] ?? null,
            'room_id' => $session['room_id'] ?? null,
            'operator_id' => $session['operator'] ?? null,
            'expires_in' => $config['token_ttl'] ?? 300,
        ];

        $payload['metadata'] = array_filter([
            'vendor' => $config['vendor'] ?? null,
            'host' => $config['host'] ?? null,
            'port' => $config['port'] ?? null,
        ]);

        $headers = [
            'Content-Type: application/json',
        ];

        if (!empty($config['api_key'])) {
            $headers[] = 'Authorization: Bearer ' . $config['api_key'];
        }

        try {
            $payloadJson = json_encode($payload, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            Helpers::logEvent('remote_agent', 'Errore encode JSON per remote agent: ' . $e->getMessage(), $session['id'] ?? null);
            return null;
        }

        $curl = curl_init($endpoint);
        curl_setopt_array($curl, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_POSTFIELDS => $payloadJson,
        ]);

        if (isset($config['verify_tls']) && !$config['verify_tls']) {
            curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, false);
        }

        $responseBody = curl_exec($curl);
        $curlErr = curl_error($curl);
        $statusCode = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        curl_close($curl);

        if ($responseBody === false) {
            Helpers::logEvent('remote_agent', 'Errore cURL: ' . $curlErr, $session['id'] ?? null);
            return null;
        }

        if ($statusCode < 200 || $statusCode >= 300) {
            Helpers::logEvent('remote_agent', 'Risposta non valida dal remote agent: ' . $statusCode, $session['id'] ?? null);
            return null;
        }

        try {
            /** @var array<string, mixed> $decoded */
            $decoded = json_decode($responseBody, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            Helpers::logEvent('remote_agent', 'JSON non valido dal remote agent: ' . $e->getMessage(), $session['id'] ?? null);
            return null;
        }

        if (empty($decoded['token'])) {
            Helpers::logEvent('remote_agent', 'Token assente nella risposta del remote agent', $session['id'] ?? null);
            return null;
        }

        return $decoded;
    }
}
