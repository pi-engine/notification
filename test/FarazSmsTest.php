<?php

/**
 * Standalone Faraz SMS verification script.
 *
 * Run: php test/FarazSmsTest.php
 */

declare(strict_types=1);

namespace Laminas\ServiceManager\Factory {
    if (!interface_exists(FactoryInterface::class)) {
        interface FactoryInterface
        {
            public function __invoke(\Psr\Container\ContainerInterface $container, $requestedName, array $options = null);
        }
    }
}

namespace Psr\Container {
    if (!interface_exists(ContainerInterface::class)) {
        interface ContainerInterface
        {
            public function get(string $id);
            public function has(string $id): bool;
        }
    }
}

namespace {
    require_once dirname(__DIR__) . '/src/Sender/SMS/SMSInterface.php';
    require_once dirname(__DIR__) . '/src/Sender/SMS/FarazSms.php';
    require_once dirname(__DIR__) . '/src/Factory/Sender/SMS/FarazSmsFactory.php';

    use Pi\Notification\Factory\Sender\SMS\FarazSmsFactory;
    use Pi\Notification\Sender\SMS\FarazSms;

    $failures = 0;
    $passed   = 0;

    $assert = static function (bool $condition, string $message) use (&$failures, &$passed): void {
        if ($condition) {
            $passed++;
            echo "PASS  {$message}\n";
            return;
        }

        $failures++;
        echo "FAIL  {$message}\n";
    };

    $router = sys_get_temp_dir() . '/farazsms-mock-router.php';
    $log    = sys_get_temp_dir() . '/farazsms-mock-requests.json';
    file_put_contents($log, json_encode([]));
    file_put_contents($router, <<<'PHP'
<?php
$log = sys_get_temp_dir() . '/farazsms-mock-requests.json';
$headers = function_exists('getallheaders') ? getallheaders() : [];
$normalized = [];
foreach ($headers as $name => $value) {
    $normalized[strtolower($name)] = $value;
}
$entry = [
    'method'  => $_SERVER['REQUEST_METHOD'] ?? '',
    'path'    => parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH),
    'headers' => $normalized,
    'body'    => json_decode(file_get_contents('php://input'), true),
];
$current = json_decode((string)file_get_contents($log), true) ?: [];
$current[] = $entry;
file_put_contents($log, json_encode($current));

header('Content-Type: application/json');
if (($normalized['api-key'] ?? '') === 'invalid-key') {
    http_response_code(401);
    echo json_encode(['status' => 'error', 'message' => 'invalid api key', 'data' => null]);
    return;
}

echo json_encode([
    'status'  => 'success',
    'message' => '',
    'data'    => [
        'id'       => 1,
        'type'     => str_contains((string)$entry['path'], 'pattern') ? 'pattern' : 'simple',
        'status'   => 'in-queue',
        'metadata' => new stdClass(),
        'schedule' => null,
    ],
]);
PHP);

    $host = '127.0.0.1';
    $port = 18080;
    $cmd  = sprintf('php -S %s:%d %s', $host, $port, escapeshellarg($router));
    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['file', sys_get_temp_dir() . '/farazsms-mock-server.log', 'a'],
        2 => ['file', sys_get_temp_dir() . '/farazsms-mock-server.log', 'a'],
    ];
    $server = proc_open($cmd, $descriptors, $pipes);
    if (!is_resource($server)) {
        fwrite(STDERR, "Unable to start mock Faraz SMS server\n");
        exit(1);
    }

    $ready = false;
    for ($i = 0; $i < 50; $i++) {
        $fp = @fsockopen($host, $port);
        if ($fp) {
            fclose($fp);
            $ready = true;
            break;
        }
        usleep(100000);
    }

    if (!$ready) {
        proc_terminate($server);
        fwrite(STDERR, "Mock Faraz SMS server did not start\n");
        exit(1);
    }

    $readRequests = static function () use ($log): array {
        return json_decode((string)file_get_contents($log), true) ?: [];
    };

    $resetRequests = static function () use ($log): void {
        file_put_contents($log, json_encode([]));
    };

    try {
        $sender = new FarazSms();
        $config = [
            'farazsms' => [
                'url'           => 'http://' . $host . ':' . $port,
                'api_key'       => 'test-api-key',
                'line_number'   => '90008361',
                'number_format' => 'english',
            ],
        ];

        $assert(FarazSms::DEFAULT_BASE_URL === 'https://api.farazsms.com', 'default base URL is https://api.farazsms.com');

        $factory = new FarazSmsFactory();
        $container = new class implements \Psr\Container\ContainerInterface {
            public function get(string $id)
            {
                return null;
            }

            public function has(string $id): bool
            {
                return false;
            }
        };
        $created = $factory($container, FarazSms::class);
        $assert($created instanceof FarazSms, 'FarazSmsFactory returns a FarazSms sender');

        $resetRequests();
        $sender->send($config, [
            'mobile'  => '+989120000000',
            'message' => 'Hello from Faraz SMS',
        ]);
        $requests = $readRequests();
        $assert(count($requests) === 1, 'simple SMS issues one HTTP request');
        $simple = $requests[0] ?? [];
        $assert(($simple['method'] ?? '') === 'POST', 'simple SMS uses POST');
        $assert(($simple['path'] ?? '') === '/ws/v1/sms/simple', 'simple SMS posts to /ws/v1/sms/simple');
        $assert(($simple['headers']['api-key'] ?? '') === 'test-api-key', 'simple SMS sends Api-Key header');
        $assert(($simple['headers']['content-type'] ?? '') === 'application/json', 'simple SMS sends Content-Type application/json');
        $assert(($simple['headers']['accept'] ?? '') === 'application/json', 'simple SMS sends Accept application/json');
        $assert(($simple['body']['text'] ?? '') === 'Hello from Faraz SMS', 'simple SMS body includes text');
        $assert(($simple['body']['recipients'] ?? null) === ['09120000000'], 'simple SMS normalizes +98 mobile to 09 format');
        $assert(($simple['body']['line_number'] ?? '') === '90008361', 'simple SMS body includes line_number');
        $assert(($simple['body']['number_format'] ?? '') === 'english', 'simple SMS body includes number_format');

        $resetRequests();
        $sender->send($config, [
            'mobile'       => '09120000000',
            'pattern_code' => 'OTPCODE',
            'attributes'   => ['var1' => '12345'],
        ]);
        $requests = $readRequests();
        $pattern = $requests[0] ?? [];
        $assert(($pattern['path'] ?? '') === '/ws/v1/sms/pattern', 'pattern SMS posts to /ws/v1/sms/pattern');
        $assert(($pattern['body']['code'] ?? '') === 'OTPCODE', 'pattern SMS body includes code');
        $assert(($pattern['body']['recipient'] ?? '') === '09120000000', 'pattern SMS body includes recipient');
        $assert(($pattern['body']['attributes']['var1'] ?? '') === '12345', 'pattern SMS body includes attributes');
        $assert(($pattern['body']['line_number'] ?? '') === '90008361', 'pattern SMS body includes line_number');
        $assert(($pattern['body']['number_format'] ?? '') === 'english', 'pattern SMS body includes number_format');

        $threw = false;
        try {
            $sender->send(['farazsms' => ['url' => $config['farazsms']['url']]], [
                'mobile'  => '09120000000',
                'message' => 'missing credentials',
            ]);
        } catch (\InvalidArgumentException $e) {
            $threw = true;
        }
        $assert($threw, 'missing api_key and line_number throws InvalidArgumentException');

        $threw = false;
        try {
            $badConfig = $config;
            $badConfig['farazsms']['api_key'] = 'invalid-key';
            $sender->send($badConfig, [
                'mobile'  => '09120000000',
                'message' => 'should fail',
            ]);
        } catch (\RuntimeException $e) {
            $threw = str_contains($e->getMessage(), 'invalid api key');
        }
        $assert($threw, 'API error response throws RuntimeException');

        $moduleConfig = file_get_contents(dirname(__DIR__) . '/config/module.config.php');
        $assert(str_contains($moduleConfig, 'Sender\\SMS\\FarazSms::class'), 'module config registers FarazSms sender');
        $assert(str_contains($moduleConfig, 'Factory\\Sender\\SMS\\FarazSmsFactory::class'), 'module config registers FarazSmsFactory');

        $serviceFactory = file_get_contents(dirname(__DIR__) . '/src/Factory/Service/NotificationServiceFactory.php');
        $assert(str_contains($serviceFactory, 'FarazSms::class'), 'NotificationServiceFactory injects FarazSms');

        $service = file_get_contents(dirname(__DIR__) . '/src/Service/NotificationService.php');
        $assert(str_contains($service, "case 'farazsms':"), 'NotificationService routes farazsms sender');

        $dist = include dirname(__DIR__) . '/data/notification.global.php.dist';
        $assert(($dist['notification']['sms']['farazsms']['url'] ?? '') === 'https://api.farazsms.com', 'dist config uses https://api.farazsms.com');
        $assert(array_key_exists('api_key', $dist['notification']['sms']['farazsms'] ?? []), 'dist config includes farazsms api_key');
        $assert(array_key_exists('line_number', $dist['notification']['sms']['farazsms'] ?? []), 'dist config includes farazsms line_number');
    } finally {
        proc_terminate($server);
        proc_close($server);
        @unlink($router);
        @unlink($log);
    }

    echo "\n{$passed} passed, {$failures} failed\n";
    exit($failures === 0 ? 0 : 1);
}
