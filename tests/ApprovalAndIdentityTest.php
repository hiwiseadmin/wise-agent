<?php
declare(strict_types=1);

namespace wise\agent\test;

use PHPUnit\Framework\TestCase;
use wise\agent\contract\UserContextInterface;
use wise\agent\memory\session\SessionUserContext;
use wise\agent\security\ApprovalManager;
use wise\agent\security\ApprovalOutcome;
use wise\agent\security\ApprovalRequirement;
use wise\agent\security\CapabilityAuthorizer;
use wise\agent\security\CapabilityDescriptor;
use wise\agent\security\UserContextScope;

require_once __DIR__ . '/stubs/config_stub.php';

/**
 * 审批能力隔离与用户身份作用域回归
 */
class ApprovalAndIdentityTest extends TestCase
{
    protected function tearDown(): void
    {
        UserContextScope::clear();
        parent::tearDown();
    }

    private function descriptor(string $name, string $permission = '', string $kind = 'tool'): CapabilityDescriptor
    {
        return new CapabilityDescriptor($kind, $name, $permission, 'write', 'high');
    }

    public function testHashArgumentsIncludesCapabilityName(): void
    {
        $manager = new ApprovalManager();
        $method  = new \ReflectionMethod($manager, 'hashArguments');
        $method->setAccessible(true);

        $a = $method->invoke($manager, $this->descriptor('menu.action.a'), ['id' => 1]);
        $b = $method->invoke($manager, $this->descriptor('menu.action.b'), ['id' => 1]);
        $c = $method->invoke($manager, $this->descriptor('menu.action.a'), ['id' => 1]);

        $this->assertNotSame($a, $b, '不同能力名（即使权限为空）参数指纹必须不同');
        $this->assertSame($a, $c, '同能力同参数指纹必须稳定');
    }

    public function testGateFailsClosedForAnonymousScopedUser(): void
    {
        $manager = new ApprovalManager();
        $requirement = ApprovalRequirement::confirm('risk:high', '高危操作');

        $outcome = UserContextScope::run(0, 'admin', false, function () use ($manager, $requirement) {
            return $manager->gate($this->descriptor('menu.action.a'), $requirement, ['id' => 1], [
                'user_id'   => (new CapabilityAuthorizer())->currentUserId(),
                'user_type' => (new CapabilityAuthorizer())->currentUserType(),
            ]);
        });

        $this->assertSame(ApprovalOutcome::REJECTED, $outcome->status);
        $this->assertTrue($outcome->blocked());
    }

    public function testGateSkipsForExplicitSystemScope(): void
    {
        $manager = new ApprovalManager();
        $requirement = ApprovalRequirement::confirm('risk:high', '高危操作');

        $outcome = UserContextScope::run(0, 'system', true, function () use ($manager, $requirement) {
            return $manager->gate($this->descriptor('menu.action.a'), $requirement, [], [
                'user_id'   => (new CapabilityAuthorizer())->currentUserId(),
                'user_type' => (new CapabilityAuthorizer())->currentUserType(),
            ]);
        });

        $this->assertSame(ApprovalOutcome::NOT_REQUIRED, $outcome->status);
    }

    public function testScopeRestoresPreviousBindingOnException(): void
    {
        $this->assertFalse(UserContextScope::hasBinding());

        try {
            UserContextScope::run(7, 'admin', false, function (): void {
                $this->assertSame(7, UserContextScope::userId());
                throw new \RuntimeException('boom');
            });
        } catch (\RuntimeException) {
        }

        $this->assertFalse(UserContextScope::hasBinding(), '作用域结束后必须恢复（异常路径同样）');
    }

    public function testAuthorizerAndSessionContextReadScopedIdentity(): void
    {
        UserContextScope::run(42, 'member', false, function (): void {
            $authorizer = new CapabilityAuthorizer();
            $session    = new SessionUserContext();

            $this->assertSame(42, $authorizer->currentUserId());
            $this->assertSame('member', $authorizer->currentUserType());
            $this->assertFalse($authorizer->isSystemContext(), '用户发起的队列任务不得视为系统上下文');

            $this->assertSame(42, $session->getUserId());
            $this->assertSame('member', $session->getUserType());
        });
    }

    public function testAnonymousBindingIsNotSystemContext(): void
    {
        UserContextScope::run(0, 'admin', false, function (): void {
            $authorizer = new CapabilityAuthorizer();
            $this->assertSame(0, $authorizer->currentUserId());
            $this->assertFalse($authorizer->isSystemContext(), '缺失身份时不能按系统身份放行');
        });
    }
}
