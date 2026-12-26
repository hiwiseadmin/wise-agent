<?php
declare(strict_types=1);

namespace wise\agent\tool\builtin;

use wise\support\context\ContextualLogger;
use wise\agent\security\CapabilityAccess;
use wise\agent\support\UrlSafety;
use wise\agent\tool\BaseTool;

/**
 * HTTP 请求工具
 *
 * 向外部 API 发起 HTTP 请求。出于安全考虑，默认禁用。
 * 具备 DNS 解析 + IP 拦截 + 重定向全链路复检的 SSRF 防护：
 *   - 仅允许 http/https 协议；
 *   - 拒绝回环、私网、链路本地、保留地址（含 IPv4-mapped IPv6）；
 *   - 重定向逐跳校验并 fail-closed（解析失败直接拒绝）；
 *   - 解析到的 IP 通过 CURLOPT_RESOLVE 固定，避免 DNS rebinding；
 *   - 跨主机重定向剥离 Authorization/Cookie 等敏感请求头；
 *   - 响应体通过写回调截断到 50KB，避免大响应占满内存。
 */
class HttpRequestTool extends BaseTool
{
    /** 响应体最大字节数 */
    protected const MAX_RESPONSE_BYTES = 51200;

    /** 最大重定向次数 */
    protected const MAX_REDIRECTS = 3;

    /** 跨主机重定向时需要剥离的敏感头（小写） */
    protected const SENSITIVE_HEADERS = [
        'authorization', 'proxy-authorization', 'cookie', 'x-api-key', 'api-key',
    ];

    public function getName(): string
    {
        return 'http_request';
    }

    public function getDescription(): string
    {
        return 'Make an HTTP request to an external URL. Supports GET and POST methods. Use for fetching data from APIs or web pages.';
    }

    public function getParameters(): array
    {
        return [
            'type'       => 'object',
            'properties' => [
                'url' => [
                    'type'        => 'string',
                    'description' => 'The URL to request',
                ],
                'method' => [
                    'type'        => 'string',
                    'enum'        => ['GET', 'POST'],
                    'description' => 'HTTP method (default: GET)',
                ],
                'headers' => [
                    'type'        => 'object',
                    'description' => 'HTTP headers as key-value pairs',
                ],
                'body' => [
                    'type'        => 'string',
                    'description' => 'Request body for POST requests',
                ],
            ],
            'required'   => ['url'],
        ];
    }

    public function getPermission(): string
    {
        return 'ai.tool.http_request';
    }

    public function requireConfirmation(): bool
    {
        return true;
    }

    public function getAccess(): string
    {
        return CapabilityAccess::WRITE;
    }

    public function getRiskLevel(): string
    {
        return CapabilityAccess::RISK_HIGH;
    }

    public function execute(array $arguments): string
    {
        $url = trim((string) ($arguments['url'] ?? ''));
        $method = strtoupper((string) ($arguments['method'] ?? 'GET'));
        $headers = is_array($arguments['headers'] ?? null) ? $arguments['headers'] : [];
        $body = (string) ($arguments['body'] ?? '');

        if ($url === '') {
            return json_encode(['error' => 'URL is required']);
        }

        $target = $this->validateTarget($url);

        if (is_string($target)) {
            return json_encode(['error' => $target]);
        }

        try {
            $currentUrl   = $url;
            $currentHost  = $target['host'];
            $response     = '';
            $httpCode     = 0;
            $redirect     = 0;
            $truncated    = false;

            for ($redirect = 0; $redirect <= self::MAX_REDIRECTS; $redirect++) {
                $truncated = false;

                $ch = curl_init();
                $responseHeaders = [];

                $curlOptions = [
                    CURLOPT_URL            => $currentUrl,
                    CURLOPT_RETURNTRANSFER => false,
                    CURLOPT_HEADER         => false,
                    CURLOPT_TIMEOUT        => 30,
                    CURLOPT_CONNECTTIMEOUT => 10,
                    CURLOPT_FOLLOWLOCATION => false,
                    CURLOPT_SSL_VERIFYPEER => true,
                    CURLOPT_SSL_VERIFYHOST => 2,
                    CURLOPT_PROTOCOLS      => CURLPROTO_HTTP | CURLPROTO_HTTPS,
                    CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
                    CURLOPT_MAXFILESIZE    => self::MAX_RESPONSE_BYTES,
                ];

                $port = (int) ($target['port'] ?? (($target['scheme'] ?? 'http') === 'https' ? 443 : 80));
                if (!empty($target['ips'])) {
                    $pin = (string) $target['ips'][0];
                    if (filter_var($pin, FILTER_VALIDATE_IP)) {
                        $curlOptions[CURLOPT_RESOLVE] = ["{$target['host']}:{$port}:{$pin}"];
                    }
                }

                $curlOptions[CURLOPT_HEADERFUNCTION] = static function ($ch, string $line) use (&$responseHeaders): int {
                    $length = strlen($line);
                    $trimmed = trim($line);
                    if ($trimmed !== '' && str_contains($trimmed, ':')) {
                        [$name, $value] = explode(':', $trimmed, 2);
                        $responseHeaders[strtolower(trim($name))] = trim($value);
                    }
                    return $length;
                };

                $curlOptions[CURLOPT_WRITEFUNCTION] = static function ($ch, string $chunk) use (&$response, &$truncated): int {
                    $length = strlen($chunk);
                    $remaining = self::MAX_RESPONSE_BYTES - strlen($response);
                    if ($remaining > 0) {
                        $response .= substr($chunk, 0, $remaining);
                    }
                    if ($length > $remaining) {
                        $truncated = true;
                    }
                    return $length;
                };

                if ($method === 'POST' && $redirect === 0) {
                    $curlOptions[CURLOPT_POST] = true;
                    $curlOptions[CURLOPT_POSTFIELDS] = $body;
                } else {
                    $curlOptions[CURLOPT_HTTPGET] = true;
                }

                $effectiveHeaders = $headers;
                if ($redirect > 0) {
                    $effectiveHeaders = $this->stripSensitiveHeaders($effectiveHeaders);
                }

                $curlHeaders = ['User-Agent: WiseAgent/1.0'];
                foreach ($effectiveHeaders as $key => $value) {
                    $key = (string) $key;
                    if ($key === '' || preg_match('/[\r\n]/', $key . (string) $value)) {
                        continue;
                    }
                    $curlHeaders[] = "{$key}: {$value}";
                }
                $curlOptions[CURLOPT_HTTPHEADER] = $curlHeaders;

                curl_setopt_array($ch, $curlOptions);
                curl_exec($ch);
                $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
                $error = curl_error($ch);
                $errno = curl_errno($ch);
                curl_close($ch);

                if ($errno !== 0) {
                    return json_encode(['error' => "cURL error: {$error}"]);
                }

                $location = $responseHeaders['location'] ?? null;

                if ($httpCode >= 300 && $httpCode < 400 && $location !== null && $location !== '') {
                    $nextUrl = $this->resolveRedirectUrl($currentUrl, $location);
                    if ($nextUrl === null) {
                        return json_encode(['error' => 'Invalid redirect target URL']);
                    }

                    $nextTarget = $this->validateTarget($nextUrl);
                    if (is_string($nextTarget)) {
                        return json_encode(['error' => 'Redirect blocked: ' . $nextTarget]);
                    }

                    if ($nextTarget['host'] !== $currentHost) {
                        $headers = $this->stripSensitiveHeaders($headers);
                        $method = 'GET';
                        $body = '';
                    }

                    $currentUrl  = $nextUrl;
                    $currentHost = $nextTarget['host'];
                    $target      = $nextTarget;
                    $response    = '';
                    continue;
                }

                break;
            }

            if ($redirect > self::MAX_REDIRECTS) {
                return json_encode(['error' => 'Too many redirects']);
            }

            if ($truncated) {
                $response .= '... (truncated)';
            }

            return json_encode([
                'success'    => true,
                'statusCode' => $httpCode,
                'body'       => $response,
            ], JSON_UNESCAPED_UNICODE);
        } catch (\Throwable $e) {
            ContextualLogger::error("[WiseAgent] HTTP request error: " . $e->getMessage(), [
                'url'       => substr($url, 0, 200),
                'method'    => $method,
                'exception' => get_class($e),
            ]);
            return json_encode(['error' => 'HTTP request failed. The server could not complete the request.']);
        }
    }

    /**
     * 校验目标 URL 并解析主机
     *
     * @return array{host:string, scheme:string, port:?int, ips:string[]}|string 字符串 = 拒绝原因
     */
    protected function validateTarget(string $url): array|string
    {
        $error = UrlSafety::validate($url, false);
        if ($error !== null) {
            return $error;
        }

        $parsed = parse_url($url);
        $host   = strtolower(trim((string) ($parsed['host'] ?? ''), '[]'));
        $scheme = strtolower((string) ($parsed['scheme'] ?? 'http'));
        $port   = isset($parsed['port']) ? (int) $parsed['port'] : null;

        if ($host === '') {
            return 'Invalid URL: missing host';
        }

        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return ['host' => $host, 'scheme' => $scheme, 'port' => $port, 'ips' => [$host]];
        }

        $ips = UrlSafety::resolveHost($host);
        if ($ips === null) {
            return 'Unable to resolve host for SSRF validation';
        }

        foreach ($ips as $ip) {
            if (UrlSafety::isBlockedIp($ip, false)) {
                return 'Requests to internal IP addresses are not allowed';
            }
        }

        return ['host' => $host, 'scheme' => $scheme, 'port' => $port, 'ips' => $ips];
    }

    /**
     * 解析重定向目标（支持绝对/相对/协议相对路径）
     */
    protected function resolveRedirectUrl(string $baseUrl, string $location): ?string
    {
        $location = trim($location);
        if ($location === '') {
            return null;
        }

        if (preg_match('#^https?://#i', $location)) {
            return $location;
        }

        if (str_starts_with($location, '//')) {
            $scheme = parse_url($baseUrl, PHP_URL_SCHEME) ?: 'https';
            return $scheme . ':' . $location;
        }

        $base = parse_url($baseUrl);
        if (!is_array($base) || empty($base['scheme']) || empty($base['host'])) {
            return null;
        }

        $origin = $base['scheme'] . '://' . $base['host']
            . (isset($base['port']) ? ':' . $base['port'] : '');

        if (str_starts_with($location, '/')) {
            return $origin . $location;
        }

        $dir = isset($base['path']) ? rtrim(dirname($base['path']), '/\\') : '';
        return $origin . ($dir !== '' ? $dir : '') . '/' . $location;
    }

    /**
     * 剥离敏感请求头（跨主机重定向时）
     *
     * @param array<string, mixed> $headers
     * @return array<string, mixed>
     */
    protected function stripSensitiveHeaders(array $headers): array
    {
        $filtered = [];
        foreach ($headers as $key => $value) {
            if (in_array(strtolower(trim((string) $key)), self::SENSITIVE_HEADERS, true)) {
                continue;
            }
            $filtered[$key] = $value;
        }
        return $filtered;
    }

    /**
     * 检查 IP 地址是否在被阻止的范围内
     */
    protected function isBlockedIp(string $ip): bool
    {
        return UrlSafety::isBlockedIp($ip, false);
    }

    /**
     * 解析主机名为 IP 地址以进行 SSRF 防护
     *
     * @return string[]|null
     */
    protected function resolveHost(string $host): ?array
    {
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return [$host];
        }

        return UrlSafety::resolveHost($host);
    }
}
