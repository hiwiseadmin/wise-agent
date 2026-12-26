<?php
declare(strict_types=1);

namespace wise\agent\support;

/**
 * 出网 URL 安全校验
 *
 * 供管理员配置 Provider 地址（AiController::saveConfig/testConnection）与
 * 内置 HTTP 工具等场景复用：限制协议为 http/https，并拦截回环、私网、
 * 保留地址（含 IPv4-mapped IPv6）与解析到这些地址的主机名。
 */
final class UrlSafety
{
    /**
     * 是否允许访问内网/回环地址（默认禁止；本地模型部署可显式开启）
     */
    public static function allowPrivate(): bool
    {
        try {
            return (bool) config('wise-agent.security.allow_private_provider_url', false);
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * 校验 URL 是否可作为出网目标
     *
     * @param bool|null $allowPrivate null = 读取配置
     * @return string|null null = 通过；字符串 = 拒绝原因
     */
    public static function validate(string $url, ?bool $allowPrivate = null): ?string
    {
        $url = trim($url);

        if ($url === '') {
            return 'URL 不能为空';
        }

        $parsed = parse_url($url);

        if ($parsed === false || empty($parsed['scheme']) || empty($parsed['host'])) {
            return 'URL 格式无效';
        }

        $scheme = strtolower((string) $parsed['scheme']);

        if (!in_array($scheme, ['http', 'https'], true)) {
            return '仅允许 http/https 协议';
        }

        $host = strtolower(trim((string) $parsed['host'], '[]'));

        if ($host === '') {
            return 'URL 缺少主机名';
        }

        if ($host === 'localhost' || str_ends_with($host, '.localhost') || str_ends_with($host, '.local')) {
            return '不允许访问本机地址';
        }

        $allow = $allowPrivate ?? self::allowPrivate();

        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return self::isBlockedIp($host, $allow) ? '不允许访问内网或保留地址' : null;
        }

        $ips = self::resolveHost($host);

        if ($ips === null) {
            return '无法解析主机名，按 fail-closed 拒绝';
        }

        foreach ($ips as $ip) {
            if (self::isBlockedIp($ip, $allow)) {
                return '主机名解析到内网或保留地址';
            }
        }

        return null;
    }

    /**
     * 解析主机名（A + AAAA），失败返回 null
     *
     * @return string[]|null
     */
    public static function resolveHost(string $host): ?array
    {
        $ips = [];

        $records = @dns_get_record($host, DNS_A | DNS_AAAA);

        if (is_array($records)) {
            foreach ($records as $record) {
                if (!empty($record['ip'])) {
                    $ips[] = (string) $record['ip'];
                }
                if (!empty($record['ipv6'])) {
                    $ips[] = (string) $record['ipv6'];
                }
            }
        }

        if ($ips === []) {
            $ip = gethostbyname($host);
            if ($ip !== $host && filter_var($ip, FILTER_VALIDATE_IP)) {
                $ips[] = $ip;
            }
        }

        return $ips === [] ? null : array_values(array_unique($ips));
    }

    /**
     * IP 是否为禁止访问的地址
     */
    public static function isBlockedIp(string $ip, ?bool $allowPrivate = null): bool
    {
        $allow = $allowPrivate ?? self::allowPrivate();

        $normalized = self::normalizeIp($ip);

        if ($normalized === null) {
            return true;
        }

        $isPublic = filter_var(
            $normalized,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
        ) !== false;

        if ($isPublic) {
            return false;
        }

        if ($allow) {
            if ($normalized === '169.254.169.254' || str_starts_with($normalized, '169.254.')
                || str_starts_with(strtolower($normalized), 'fe80:')) {
                return true;
            }

            return false;
        }

        return true;
    }

    /**
     * 归一化 IPv4-mapped IPv6（::ffff:127.0.0.1 / ::ffff:7f00:1）为 IPv4
     */
    public static function normalizeIp(string $ip): ?string
    {
        $ip = trim($ip, '[] ');

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return $ip;
        }

        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            return null;
        }

        $lower = strtolower($ip);
        $bin = @inet_pton($ip);

        if ($bin === false) {
            return null;
        }

        if (strlen($bin) === 16 && substr($bin, 0, 10) === str_repeat("\0", 10)
            && substr($bin, 10, 2) === "\xff\xff") {
            return (string) inet_ntop(substr($bin, 12, 4));
        }

        if (strlen($bin) === 16 && substr($bin, 0, 12) === str_repeat("\0", 12)) {
            return (string) inet_ntop(substr($bin, 12, 4));
        }

        return $lower;
    }
}
