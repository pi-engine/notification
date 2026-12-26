<?php

namespace Pi\Notification\Sender\SMS;

class FarazSms implements SMSInterface
{
    public const DEFAULT_BASE_URL = 'https://api.farazsms.com';

    public function send($config, $params): void
    {
        $provider = $config['farazsms'] ?? [];
        $apiKey   = (string)($provider['api_key'] ?? '');
        $line     = (string)($provider['line_number'] ?? '');
        $baseUrl  = rtrim((string)($provider['url'] ?? self::DEFAULT_BASE_URL), '/');
        $format   = (string)($provider['number_format'] ?? 'english');

        if ($apiKey === '' || $line === '') {
            throw new \InvalidArgumentException('Faraz SMS api_key and line_number are required');
        }

        $recipient = $this->normalizeMobile((string)($params['mobile'] ?? $params['recipient'] ?? ''));
        if ($recipient === '' && empty($params['recipients'])) {
            throw new \InvalidArgumentException('Faraz SMS recipient mobile is required');
        }

        // Pattern / OTP send when a pattern code is provided
        if (!empty($params['pattern_code']) || !empty($params['code'])) {
            $payload = [
                'code'          => (string)($params['pattern_code'] ?? $params['code']),
                'attributes'    => (array)($params['attributes'] ?? []),
                'recipient'     => $recipient,
                'line_number'   => $line,
                'number_format' => $format,
            ];

            $this->request($baseUrl . '/ws/v1/sms/pattern', $apiKey, $payload);
            return;
        }

        $recipients = [];
        if (!empty($params['recipients']) && is_array($params['recipients'])) {
            foreach ($params['recipients'] as $mobile) {
                $recipients[] = $this->normalizeMobile((string)$mobile);
            }
        } else {
            $recipients[] = $recipient;
        }

        $payload = [
            'text'          => (string)($params['message'] ?? $params['text'] ?? ''),
            'recipients'    => $recipients,
            'line_number'   => $line,
            'number_format' => $format,
        ];

        $this->request($baseUrl . '/ws/v1/sms/simple', $apiKey, $payload);
    }

    protected function normalizeMobile(string $mobile): string
    {
        $mobile = trim($mobile);
        $mobile = str_replace([' ', '-', '+'], '', $mobile);

        if (str_starts_with($mobile, '98') && strlen($mobile) === 12) {
            $mobile = '0' . substr($mobile, 2);
        }

        return $mobile;
    }

    /**
     * @throws \RuntimeException
     */
    protected function request(string $url, string $apiKey, array $payload): void
    {
        $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($body === false) {
            throw new \RuntimeException('Faraz SMS failed to encode request payload');
        }

        $client = curl_init($url);
        curl_setopt_array($client, [
            CURLOPT_POST           => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => [
                'Api-Key: ' . $apiKey,
                'Content-Type: application/json',
                'Accept: application/json',
            ],
            CURLOPT_POSTFIELDS     => $body,
            CURLOPT_TIMEOUT        => 30,
        ]);

        $response = curl_exec($client);
        $errno    = curl_errno($client);
        $error    = curl_error($client);
        $status   = (int)curl_getinfo($client, CURLINFO_HTTP_CODE);
        curl_close($client);

        if ($errno) {
            throw new \RuntimeException('Faraz SMS request failed: ' . $error);
        }

        $decoded = json_decode((string)$response, true);
        $ok      = $status >= 200 && $status < 300 && is_array($decoded) && (($decoded['status'] ?? '') === 'success');
        if (!$ok) {
            $message = is_array($decoded) ? (string)($decoded['message'] ?? $response) : (string)$response;
            throw new \RuntimeException('Faraz SMS API error: ' . $message);
        }
    }
}
