<?php
declare(strict_types=1);

namespace wise\agent\security;

/**
 * 请求级用户上下文作用域
 *
 * 用于队列 worker / 定时任务等没有 HTTP 会话的场景：把任务载荷中的
 * 发起人身份（user_id + user_type，或显式系统身份）临时绑定到当前执行作用域，
 * 使权限判定（CapabilityAuthorizer）、审批闸门（ApprovalManager）与
 * 用户上下文（SessionUserContext）读到一致的身份，执行结束后自动还原。
 *
 * 绑定规则：
 *   - 未绑定（null）：沿用原有逻辑（HTTP 会话 / CLI 控制台系统上下文）
 *   - 绑定用户：userId > 0，system=false → 按该用户的真实权限与审批链判定
 *   - 绑定系统：system=true → 显式系统身份（定时任务等可信服务）
 *   - 绑定匿名：userId <= 0 且 system=false → fail-closed（绝不按系统身份放行）
 */
final class UserContextScope
{
    /**
     * @var array{user_id:int, user_type:string, system:bool}|null
     */
    private static ?array $bound = null;

    /**
     * 在指定身份作用域内执行回调，结束后还原之前的绑定
     *
     * @template T
     * @param callable():T $callback
     * @return T
     */
    public static function run(int $userId, string $userType, bool $system, callable $callback): mixed
    {
        $previous = self::$bound;
        self::$bound = [
            'user_id'   => $userId,
            'user_type' => $userType !== '' ? $userType : 'admin',
            'system'    => $system && $userId <= 0,
        ];

        try {
            return $callback();
        } finally {
            self::$bound = $previous;
        }
    }

    public static function hasBinding(): bool
    {
        return self::$bound !== null;
    }

    public static function userId(): ?int
    {
        return self::$bound['user_id'] ?? null;
    }

    public static function userType(): ?string
    {
        return self::$bound['user_type'] ?? null;
    }

    public static function isExplicitSystem(): bool
    {
        return (bool) (self::$bound['system'] ?? false);
    }

    /**
     * 清除当前绑定（请求结束 / 测试清理）
     */
    public static function clear(): void
    {
        self::$bound = null;
    }
}
