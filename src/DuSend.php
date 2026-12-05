<?php

declare(strict_types=1);

namespace DuWorks\Send;

/**
 * A small client for the DuSend API (https://api.duworks.xyz/v1). Uses curl, no other packages.
 *
 *     $dusend = new DuSend(getenv('DUSEND_API_KEY'));
 *     $email = $dusend->emails->send(['from' => 'Shop <hi@shop.ng>', 'to' => 'ada@example.com', 'subject' => 'Hi', 'html' => '<p>Hi</p>']);
 */
final class DuSend
{
    public readonly Resource $emails;
    public readonly Resource $messages;
    public readonly Resource $codes;
    public readonly Resource $domains;
    public readonly Resource $suppressions;

    private string $baseUrl;
    /** @var callable(string, string, array<string,string>, ?string): array{0:int,1:string} */
    private $transport;

    /**
     * @param array{baseUrl?: string, timeout?: int, transport?: callable} $options
     *   transport is for tests: fn(string $method, string $url, array $headers, ?string $body): [int $status, string $body]
     */
    public function __construct(?string $apiKey = null, array $options = [])
    {
        $apiKey ??= getenv('DUSEND_API_KEY') ?: null;
        if ($apiKey === null || $apiKey === '') {
            throw new DuSendException('Pass your DuSend API key, or set DUSEND_API_KEY.', 0, 'missing_key');
        }
        $this->baseUrl = rtrim($options['baseUrl'] ?? 'https://api.duworks.xyz/v1', '/');
        $timeout = $options['timeout'] ?? 30;
        $key = $apiKey;
        $this->transport = $options['transport'] ?? static function (string $method, string $url, array $headers, ?string $body) use ($timeout): array {
            $ch = curl_init($url);
            $lines = [];
            foreach ($headers as $k => $v) {
                $lines[] = $k . ': ' . $v;
            }
            curl_setopt_array($ch, [
                CURLOPT_CUSTOMREQUEST => $method,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HTTPHEADER => $lines,
                CURLOPT_TIMEOUT => $timeout,
                CURLOPT_USERAGENT => 'duworks-send-php/0.1',
            ]);
            if ($body !== null) {
                curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
            }
            $out = curl_exec($ch);
            if ($out === false) {
                $err = curl_error($ch);
                curl_close($ch);
                throw new DuSendException('Could not reach DuSend: ' . $err, 0, 'network');
            }
            $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            curl_close($ch);
            return [$status, (string) $out];
        };
        $auth = ['Authorization' => 'Bearer ' . $key, 'Accept' => 'application/json'];

        $call = fn (string $method, string $path, mixed $body = null, array $extra = [], bool $whole = false): mixed
            => $this->request($method, $path, $body, $auth + $extra, $whole);
        $enc = static fn (string $s): string => rawurlencode($s);
        $lists = static function (array $email): array {
            foreach (['to', 'cc', 'bcc', 'reply_to'] as $f) {
                if (isset($email[$f]) && !is_array($email[$f])) {
                    $email[$f] = [$email[$f]];
                }
            }
            return $email;
        };
        $query = static function (array $q): string {
            $q = array_filter($q, static fn ($v) => $v !== null);
            return $q ? '?' . http_build_query($q) : '';
        };

        $this->emails = new Resource([
            'send' => fn (array $email, ?string $idempotencyKey = null) => $call('POST', '/emails', $lists($email), $idempotencyKey ? ['Idempotency-Key' => $idempotencyKey] : []),
            'batch' => fn (array $emails) => $call('POST', '/emails/batch', array_map($lists, $emails)),
            'get' => fn (string $id) => $call('GET', '/emails/' . $enc($id)),
            'list' => fn (?int $limit = null, ?string $before = null) => $call('GET', '/emails' . $query(['limit' => $limit, 'before' => $before]), null, [], true),
        ]);
        $this->messages = new Resource([
            'send' => fn (array $message) => $call('POST', '/messages', $lists($message)),
            'get' => fn (string $id) => $call('GET', '/messages/' . $enc($id)),
            'list' => fn (?int $limit = null, ?string $before = null) => $call('GET', '/messages' . $query(['limit' => $limit, 'before' => $before])),
        ]);
        $this->codes = new Resource([
            'send' => fn (array $code) => $call('POST', '/codes', $code),
            'check' => fn (string $id, string $code) => $call('POST', '/codes/' . $enc($id) . '/check', ['code' => $code]),
        ]);
        $this->domains = new Resource([
            'list' => fn () => $call('GET', '/domains'),
            'create' => fn (string $domain) => $call('POST', '/domains', ['domain' => $domain]),
            'get' => fn (string $id) => $call('GET', '/domains/' . $enc($id)),
            'verify' => fn (string $id) => $call('POST', '/domains/' . $enc($id) . '/verify'),
            'remove' => fn (string $id) => $call('DELETE', '/domains/' . $enc($id)),
        ]);
        $this->suppressions = new Resource([
            'list' => fn () => $call('GET', '/suppressions'),
            'add' => fn (string $email) => $call('POST', '/suppressions', ['email' => $email]),
            'remove' => fn (string $email) => $call('DELETE', '/suppressions/' . $enc($email)),
        ]);
    }

    /** Low-level call: returns the "data" part of the answer as arrays. */
    public function request(string $method, string $path, mixed $body, array $headers, bool $whole = false): mixed
    {
        $json = $body === null ? null : json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($json !== null) {
            $headers['Content-Type'] = 'application/json';
        }
        [$status, $raw] = ($this->transport)($method, $this->baseUrl . $path, $headers, $json);
        if ($status === 204) {
            return null;
        }
        $data = $raw === '' ? [] : json_decode($raw, true);
        if (!is_array($data)) {
            $data = [];
        }
        if ($status < 200 || $status >= 300) {
            $err = $data['error'] ?? [];
            throw new DuSendException($err['message'] ?? ('DuSend answered ' . $status . '.'), $status, $err['code'] ?? 'http_error');
        }
        return ($whole || !array_key_exists('data', $data)) ? $data : $data['data'];
    }
}
