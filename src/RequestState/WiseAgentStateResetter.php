<?php
declare(strict_types=1);

namespace wise\agent\RequestState;

use wise\agent\bridge\AdapterRegistry;
use wise\agent\bridge\NodeRegistry;
use wise\agent\client\AiClientFactory;
use wise\agent\console\ConsoleCommandIntrospector;
use wise\agent\context\ContextManager;
use wise\agent\form\FormSchemaIntrospector;
use wise\agent\memory\MemoryFactory;
use wise\agent\menu\MenuActionIntrospector;
use wise\agent\security\UserContextScope;
use wise\agent\tool\ToolRegistry;
use wise\support\contracts\RequestStateResetterInterface;

/**
 * wise-agent 请求级状态重置器
 *
 * 由 wise-support 的 RequestStateRegistry 在请求边界统一调度（Swoole 协程
 * 由宿主在请求开始前执行；FPM / 非协程常驻由 HttpEnd 兜底执行）。
 *
 * 清理范围：静态单例上的请求级派生状态（工具降级/名称映射、节点定义缓存、
 * 内省内存缓存）、工厂实例缓存与用户身份作用域，避免常驻进程中跨请求串味。
 */
final class WiseAgentStateResetter implements RequestStateResetterInterface
{
    public function resetRequestState(): void
    {
        try {
            ToolRegistry::resetRequestState();
        } catch (\Throwable) {
        }

        try {
            ContextManager::resetRequestState();
        } catch (\Throwable) {
        }

        try {
            NodeRegistry::resetRequestState();
        } catch (\Throwable) {
        }

        try {
            AdapterRegistry::resetRequestState();
        } catch (\Throwable) {
        }

        try {
            MenuActionIntrospector::resetMemoryCache();
        } catch (\Throwable) {
        }

        try {
            ConsoleCommandIntrospector::resetMemoryCache();
        } catch (\Throwable) {
        }

        try {
            FormSchemaIntrospector::resetCache();
        } catch (\Throwable) {
        }

        try {
            MemoryFactory::clearCache();
        } catch (\Throwable) {
        }

        try {
            AiClientFactory::clearCache();
        } catch (\Throwable) {
        }

        UserContextScope::clear();
    }
}
