<?php
declare(strict_types=1);

// ITCS333 A5 — HTTP API tests. DO NOT MODIFY.
use PHPUnit\Framework\TestCase;

final class ApiTest extends TestCase
{
    private static string $base;
    private static $server;
    private static string $dbPath;

    public static function setUpBeforeClass(): void
    {
        $port = (int) (getenv('A5_PORT') ?: 8092);
        self::$base = "http://127.0.0.1:{$port}/api/products.php";
        self::$dbPath = sys_get_temp_dir() . '/itcs333_a5_test_' . uniqid() . '.sqlite';

        $docroot = realpath(__DIR__ . '/../public');
        $env = getenv(); // full environment array
        $env['DB_DRIVER'] = getenv('DB_DRIVER') ?: 'sqlite';
        $env['DB_PATH'] = self::$dbPath;

        self::$server = proc_open(
            ['php', '-S', "127.0.0.1:{$port}", '-t', $docroot],
            [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']],
            $pipes,
            null,
            $env
        );
        for ($i = 0; $i < 100; $i++) {
            $c = @file_get_contents(self::$base);
            if ($c !== false) return;
            usleep(100000);
        }
        throw new \RuntimeException('dev server did not start');
    }

    public static function tearDownAfterClass(): void
    {
        if (is_resource(self::$server)) { proc_terminate(self::$server); proc_close(self::$server); }
        @unlink(self::$dbPath);
        @unlink(self::$dbPath . '-wal');
        @unlink(self::$dbPath . '-shm');
    }

    private function req(string $method, string $qs = '', ?array $json = null): array
    {
        $header = "Content-Type: application/json\r\n";
        $opt = ['http' => ['method' => $method, 'ignore_errors' => true, 'header' => $header]];
        if ($json !== null) {
            $opt['http']['content'] = json_encode($json);
        }
        $ctx = stream_context_create($opt);
        $body = file_get_contents(self::$base . $qs, false, $ctx);
        $code = 0;
        if (isset($http_response_header[0]) && preg_match('#\s(\d{3})\s#', $http_response_header[0], $m)) $code = (int) $m[1];
        return [$code, json_decode((string) $body, true)];
    }

    public function test_1_list_returns_seeded_rows(): void
    {
        [$code, $data] = $this->req('GET');
        $this->assertSame(200, $code);
        $this->assertIsArray($data);
        $this->assertCount(3, $data);
        $this->assertSame('Notebook', $data[0]['name']);
    }

    public function test_2_get_by_id_and_404(): void
    {
        [$code, $data] = $this->req('GET', '?id=1');
        $this->assertSame(200, $code);
        $this->assertSame('Notebook', $data['name']);

        [$code2, $data2] = $this->req('GET', '?id=999');
        $this->assertSame(404, $code2);
        $this->assertArrayHasKey('error', $data2);
    }

    public function test_3_post_creates_201(): void
    {
        [$code, $data] = $this->req('POST', '', ['name' => 'Pencil', 'price' => 0.75, 'stock' => 10]);
        $this->assertSame(201, $code);
        $this->assertArrayHasKey('id', $data);
        $id = (int) $data['id'];
        [$c2, $got] = $this->req('GET', '?id=' . $id);
        $this->assertSame(200, $c2);
        $this->assertSame('Pencil', $got['name']);
    }

    public function test_4_post_invalid_422_nothing_inserted(): void
    {
        [, $before] = $this->req('GET');
        $n = count($before);
        [$code, $data] = $this->req('POST', '', ['name' => '', 'price' => -5]);
        $this->assertSame(422, $code);
        $this->assertArrayHasKey('error', $data);
        [, $after] = $this->req('GET');
        $this->assertCount($n, $after);
    }

    public function test_5_put_updates_and_404(): void
    {
        [$c, $row] = $this->req('GET', '?id=2');
        $this->assertSame(200, $c);
        [$code, $data] = $this->req('PUT', '?id=2', ['name' => 'Gel Pen', 'price' => 2.0, 'stock' => 150]);
        $this->assertSame(200, $code);
        [$c2, $got] = $this->req('GET', '?id=2');
        $this->assertSame('Gel Pen', $got['name']);

        [$code404] = $this->req('PUT', '?id=999', ['name' => 'X', 'price' => 1, 'stock' => 1]);
        $this->assertSame(404, $code404);
    }

    public function test_6_delete_and_repeat_404(): void
    {
        [$c, $row] = $this->req('POST', '', ['name' => 'Temp', 'price' => 1.0, 'stock' => 1]);
        $id = (int) $row['id'];
        [$code, $data] = $this->req('DELETE', '?id=' . $id);
        $this->assertSame(200, $code);
        [$code2] = $this->req('DELETE', '?id=' . $id);
        $this->assertSame(404, $code2);
    }

    public function test_7_sql_injection_probes_no_damage(): void
    {
        $payloads = ["1 OR 1=1", "1; DROP TABLE products; --", "' OR '1'='1"];
        foreach ($payloads as $p) {
            [$code] = $this->req('GET', '?id=' . urlencode($p));
            $this->assertNotSame(500, $code, "probe '{$p}' must not cause a 500");
        }
        [$code, $all] = $this->req('GET');
        $this->assertSame(200, $code);
        $this->assertGreaterThanOrEqual(3, count($all), 'products table must survive injection probes');
    }
}
