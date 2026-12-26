<?php
declare(strict_types=1);

namespace wise\agent\client;

use think\facade\Config;
use wise\agent\config\AiConfigManager;
use wise\agent\contract\AiClientInterface;
use wise\agent\exception\ProviderException;
use wise\support\context\ContextualLogger;

/**
 * AI 客户端工厂
 *
 * 基于配置创建 LLM Provider 客户端。
 * 配置来源优先级：DB 运行时配置（ai_config，后台「AI 设置」保存）> 自定义 Provider > config/wise-agent.php。
 *
 * 实例按「Provider 名 + 生效配置指纹」缓存：后台或配置文件变更后
 * 无需显式 clearCache() 也会自动重建客户端。
 */
class AiClientFactory
{
    protected static array $instances = [];
    protected static array $customProviders = [];

    /**
     * 创建一个客户端实例
     *
     * @param string|null $provider Provider 名称（null = 使用默认值）
     * @return AiClientInterface
     * @throws ProviderException
     */
    public static function create(?string $provider = null): AiClientInterface
    {
        $provider = $provider ?: Config::get('wise-agent.default', 'openai');

        if (isset(static::$customProviders[$provider])) {
            $config = static::$customProviders[$provider];
        } else {
            $providers = Config::get('wise-agent.providers', []);
            if (!isset($providers[$provider])) {
                throw new ProviderException("Unknown AI provider: {$provider}");
            }
            $config = $providers[$provider];
        }

        $config = static::mergeDbConfig($provider, (array) $config);

        $cacheKey = $provider . ':' . md5((string) json_encode($config));
        if (isset(static::$instances[$cacheKey])) {
            return static::$instances[$cacheKey];
        }

        $class = $config['class'] ?? null;
        if (!$class || !class_exists($class)) {
            throw new ProviderException("Provider class not found: {$class}");
        }

        $instance = new $class($config);

        if (!($instance instanceof AiClientInterface)) {
            throw new ProviderException("Provider class must implement AiClientInterface");
        }

        foreach (array_keys(static::$instances) as $key) {
            if (str_starts_with((string) $key, $provider . ':')) {
                unset(static::$instances[$key]);
            }
        }

        static::$instances[$cacheKey] = $instance;
        return $instance;
    }

    /**
     * 合并 ai_config 表中的运行时配置（解密失败/无记录时优雅回退）
     *
     * @param array<string, mixed> $config
     * @return array<string, mixed>
     */
    public static function mergeDbConfig(string $provider, array $config): array
    {
        try {
            $db = (new AiConfigManager())->getDbConfig($provider);
        } catch (\Throwable $e) {
            ContextualLogger::warning("[AiClientFactory] DB config read failed for '{$provider}': {$e->getMessage()}");

            return $config;
        }

        if ($db === null) {
            return $config;
        }

        if (!empty($db['api_key'])) {
            $config['api_key'] = $db['api_key'];
        }

        if (!empty($db['api_base'])) {
            $config['base_url'] = $db['api_base'];
        }

        if (!empty($db['model'])) {
            $config['model'] = $db['model'];
        }

        if (!empty($db['max_tokens'])) {
            $config['max_tokens'] = (int) $db['max_tokens'];
        }

        $temperature = $db['temperature'] ?? null;
        if (is_numeric($temperature)) {
            $config['temperature'] = (float) $temperature;
        }

        return $config;
    }

    /**
     * 注册自定义 Provider
     *
     * 插件可以调用此方法来添加自定义 LLM Provider。
     *
     * @param string $name   Provider 名称
     * @param array  $config Provider 配置
     */
    public static function register(string $name, array $config): void
    {
        static::$customProviders[$name] = $config;
        foreach (array_keys(static::$instances) as $key) {
            if (str_starts_with((string) $key, $name . ':')) {
                unset(static::$instances[$key]);
            }
        }
        unset(static::$instances[$name]);
    }

    /**
     * 清除所有缓存的客户端实例
     *
     * 在运行时配置更改后调用，以强制
     * 使用更新后的设置创建新实例。
     */
    public static function clearCache(): void
    {
        static::$instances = [];
    }

    /**
     * 获取所有已注册的 Provider 名称
     */
    public static function getProviders(): array
    {
        $configured = array_keys(Config::get('wise-agent.providers', []));
        $custom = array_keys(static::$customProviders);
        return array_unique(array_merge($configured, $custom));
    }
}
