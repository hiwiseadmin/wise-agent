<?php
declare(strict_types=1);

namespace wise\agent\config;

use think\facade\Db;
use wise\support\config\CheckLevel;
use wise\support\config\CheckResult;
use wise\support\config\ConfigCheckInterface;

/**
 * wise-agent AI API Key 检测
 *
 * 检测当前默认 provider 的 api_key 是否已配置（config/.env 或后台 ai_config 表），
 * 并检查后台保存加密密钥 AI_ENCRYPT_KEY 是否就绪。
 */
class AgentSecretCheck implements ConfigCheckInterface
{
    public function __construct(
        private readonly \think\Config $config,
    ) {
    }

    public function id(): string
    {
        return 'wise-agent:secret';
    }

    public function package(): string
    {
        return 'wise-agent';
    }

    public function level(): CheckLevel
    {
        return CheckLevel::ERROR;
    }

    public function check(): CheckResult
    {
        $defaultProvider = (string) $this->config->get('wise-agent.default', 'openai');
        $providers = (array) $this->config->get('wise-agent.providers', []);
        $warnings = [];

        $dbManager = null;
        $dbDefault = null;
        $dbAvailable = false;
        $hasEncryptedDbKey = false;

        try {
            $dbManager = new AiConfigManager();
            $dbAvailable = $dbManager->isDbAvailable();

            if ($dbAvailable) {
                $dbDefault = $dbManager->getDbConfig($defaultProvider);
                $hasEncryptedDbKey = (int) Db::name('ai_config')
                    ->where('api_key', '<>', '')
                    ->count() > 0;
            }
        } catch (\Throwable) {
            $dbManager = null;
            $dbAvailable = false;
        }

        foreach ($providers as $name => $cfg) {
            if (!is_array($cfg)) {
                continue;
            }

            $apiKey = (string) ($cfg['api_key'] ?? '');

            // DB 运行时配置优先：后台已保存的 Key 也算已配置
            if ($apiKey === '' && (string) $name === $defaultProvider
                && is_array($dbDefault) && !empty($dbDefault['api_key'])) {
                $apiKey = (string) $dbDefault['api_key'];
            }

            // 跳过未配置且非默认的 provider
            if ($apiKey === '' && $name !== $defaultProvider) {
                continue;
            }

            if ($apiKey === '') {
                $envVar = strtoupper($name) . '_API_KEY';
                $warnings[] = "$name provider 的 $envVar 未配置（也可在后台「AI 设置」中保存）";
            }
        }

        if ($hasEncryptedDbKey) {
            $encryptKey = '';
            try {
                $encryptKey = (string) env('AI_ENCRYPT_KEY', '');
            } catch (\Throwable) {
                $encryptKey = '';
            }

            if ($encryptKey === '') {
                $warnings[] = 'AI_ENCRYPT_KEY 未配置，后台保存的 API Key 将无法解密';
            }
        }

        if (!empty($warnings)) {
            return CheckResult::fail(
                'AI Provider API Key 缺失: ' . implode('; ', $warnings),
                '请在 .env 中设置对应 provider 的 API_KEY，或在后台「AI 设置」中保存并配置 AI_ENCRYPT_KEY'
            );
        }

        return CheckResult::ok();
    }
}
