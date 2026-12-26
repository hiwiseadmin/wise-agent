<?php
declare(strict_types=1);

namespace wise\agent\test;

use PHPUnit\Framework\TestCase;
use wise\agent\menu\MenuActionGuard;
use wise\agent\support\UrlSafety;
use wise\agent\tool\builtin\DatabaseQueryTool;
use wise\agent\tool\builtin\FileWriteTool;
use wise\agent\tool\builtin\HttpRequestTool;

require_once __DIR__ . '/stubs/config_stub.php';

class GuardProbeMenuActionGuard extends MenuActionGuard
{
    public function sanitize(array $row, string $pk = 'id'): array
    {
        return $this->sanitizeSample($row, $pk);
    }
}

class GuardProbeHttpTool extends HttpRequestTool
{
    public function target(string $url): array|string
    {
        return $this->validateTarget($url);
    }

    public function strip(array $headers): array
    {
        return $this->stripSensitiveHeaders($headers);
    }
}

/**
 * 安全护栏回归：SSRF / SQL 只读 / 文件写入 / 预览脱敏
 */
class SecurityGuardsTest extends TestCase
{
    public function testUrlSafetyBlocksPrivateAndMappedAddresses(): void
    {
        $this->assertTrue(UrlSafety::isBlockedIp('127.0.0.1', false));
        $this->assertTrue(UrlSafety::isBlockedIp('10.1.2.3', false));
        $this->assertTrue(UrlSafety::isBlockedIp('::ffff:127.0.0.1', false), 'IPv4-mapped IPv6 回环');
        $this->assertTrue(UrlSafety::isBlockedIp('::ffff:7f00:1', false), 'IPv4-mapped 十六进制形式');
        $this->assertTrue(UrlSafety::isBlockedIp('::1', false));
        $this->assertTrue(UrlSafety::isBlockedIp('fe80::1', false));
        $this->assertTrue(UrlSafety::isBlockedIp('169.254.169.254', false), '云元数据地址');
        $this->assertFalse(UrlSafety::isBlockedIp('8.8.8.8', false));
        $this->assertFalse(UrlSafety::isBlockedIp('1.1.1.1', false));
    }

    public function testUrlSafetyOnlyAllowsHttpAndHttps(): void
    {
        $this->assertNotNull(UrlSafety::validate('file:///etc/passwd', false));
        $this->assertNotNull(UrlSafety::validate('gopher://127.0.0.1:6379/_INFO', false));
        $this->assertNotNull(UrlSafety::validate('http://localhost/x', false));
        $this->assertNotNull(UrlSafety::validate('http://127.0.0.1/x', false));
        $this->assertNotNull(UrlSafety::validate('http://127.0.0.1:8080/x', false));
    }

    public function testHttpRequestToolRejectsMappedAndUnresolvableHosts(): void
    {
        $tool = new GuardProbeHttpTool();

        $res = $tool->target('http://[::ffff:127.0.0.1]/x');
        $this->assertIsString($res);

        $res2 = $tool->target('http://this-host-definitely-does-not-exist.invalid/x');
        $this->assertIsString($res2, 'DNS 解析失败必须 fail-closed');

        $res3 = $tool->target('file:///etc/passwd');
        $this->assertIsString($res3);

        $stripped = $tool->strip(['Authorization' => 'Bearer x', 'Cookie' => 'a=1', 'X-Trace' => '1']);
        $this->assertArrayNotHasKey('Authorization', $stripped);
        $this->assertArrayNotHasKey('Cookie', $stripped);
        $this->assertSame('1', $stripped['X-Trace']);
    }

    public function testDatabaseQueryToolRejectsUnionAndMultiStatement(): void
    {
        $tool = new DatabaseQueryTool();

        foreach ([
            'SELECT * FROM users UNION SELECT * FROM auth_permissions',
            'SELECT 1; DROP TABLE users',
            'SELECT * FROM users INTO OUTFILE "/tmp/x"',
            'SELECT SLEEP(10)',
            'DELETE FROM users',
        ] as $sql) {
            $result = json_decode($tool->execute(['query' => $sql]), true);
            $this->assertArrayHasKey('error', $result, '应拒绝: ' . $sql);
        }
    }

    public function testFileWriteToolRejectsTraversalAndSymlinkTarget(): void
    {
        $base = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'wise_agent_write_test_' . bin2hex(random_bytes(4));
        $outside = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'wise_agent_outside_' . bin2hex(random_bytes(4)) . '.txt';
        mkdir($base, 0777, true);

        try {
            $tool = new FileWriteTool($base);

            $traversal = json_decode($tool->execute(['path' => '../escape.txt', 'content' => 'x']), true);
            $this->assertArrayHasKey('error', $traversal);

            $link = $base . DIRECTORY_SEPARATOR . 'link.txt';
            if (function_exists('symlink') && @symlink($outside, $link)) {
                $symlinkRes = json_decode($tool->execute(['path' => 'link.txt', 'content' => 'pwn']), true);
                $this->assertArrayHasKey('error', $symlinkRes, '符号链接目标必须被拒绝');
                $this->assertFileDoesNotExist($outside);
            }

            $ok = json_decode($tool->execute(['path' => 'ok.txt', 'content' => 'hello']), true);
            $this->assertTrue((bool) ($ok['success'] ?? false));
            $this->assertFileExists($base . DIRECTORY_SEPARATOR . 'ok.txt');
        } finally {
            @unlink($base . DIRECTORY_SEPARATOR . 'ok.txt');
            @unlink($base . DIRECTORY_SEPARATOR . 'link.txt');
            @rmdir($base);
            @unlink($outside);
        }
    }

    public function testMenuActionGuardSanitizesPreviewSamples(): void
    {
        $guard = new GuardProbeMenuActionGuard();
        $clean = $guard->sanitize([
            'id'           => 1,
            'username'     => 'alice',
            'password'     => 'hash',
            'remember_token' => 'tok',
            'access_hash'  => 'abc',
            'bio'          => str_repeat('x', 300),
        ]);

        $this->assertSame(1, $clean['id']);
        $this->assertSame('alice', $clean['username']);
        $this->assertArrayNotHasKey('password', $clean);
        $this->assertArrayNotHasKey('remember_token', $clean);
        $this->assertArrayNotHasKey('access_hash', $clean);
        $this->assertLessThanOrEqual(121, mb_strlen((string) $clean['bio']));
    }
}
