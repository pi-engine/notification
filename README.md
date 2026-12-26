# notification

Api base notification module via laminas and pi

## SMS providers

The notification service selects an SMS sender from `notification.defaults.sms` or from the per-request `sms_sender` value.

Supported senders:

- `twilio`
- `payamakyab`
- `kavenegar`
- `farazsms`

### Faraz SMS

Official Faraz SMS provider ([https://farazsms.com](https://farazsms.com)). API documentation: [https://docs.farazsms.com](https://docs.farazsms.com).

Set the default SMS sender to `farazsms` and configure credentials in `notification.sms.farazsms`:

```php
'notification' => [
    'defaults' => [
        'sms' => 'farazsms',
    ],
    'sms' => [
        'farazsms' => [
            'url'           => 'https://api.farazsms.com',
            'api_key'       => 'YOUR_API_KEY',
            'line_number'   => 'YOUR_LINE_NUMBER',
            'number_format' => 'english',
        ],
    ],
],
```

Requests are authenticated with the case-sensitive `Api-Key` header and JSON content type.

Simple SMS uses `POST https://api.farazsms.com/ws/v1/sms/simple` with `text`, `recipients`, `line_number`, and `number_format`.

Pattern / OTP SMS uses `POST https://api.farazsms.com/ws/v1/sms/pattern` when the SMS payload includes `pattern_code` (or `code`) and optional `attributes`.

Example send payload:

```php
[
    'sms_sender' => 'farazsms',
    'sms' => [
        'mobile'  => '09120000000',
        'message' => 'Hello from Faraz SMS',
    ],
]
```

Example pattern / OTP payload:

```php
[
    'sms_sender' => 'farazsms',
    'sms' => [
        'mobile'       => '09120000000',
        'pattern_code' => 'YOUR_PATTERN_CODE',
        'attributes'   => [
            'var1' => 'value',
        ],
    ],
]
```
