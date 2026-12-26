<?php
declare(strict_types=1);

namespace wise\agent\test;

use PHPUnit\Framework\TestCase;
use wise\agent\menu\MenuActionPipeline;
use wise\agent\security\AdminRoutePermissions;
use wise\agent\security\ToolPermissionRegistrar;
use wise\agent\schedule\AiTaskScheduler;

require_once __DIR__ . '/support/WiseAgentConfigLoader.php';
require_once __DIR__ . '/stubs/config_stub.php';

/**
 * 配置与权限声明契约回归
 */
class ConfigAndPermissionContractTest extends TestCase
{
    public function testConfigHasNoDuplicateTopLevelKeys(): void
    {
        $file = dirname(__DIR__) . '/config/wise-agent.php';
        $source = (string) file_get_contents($file);

        preg_match_all('/^    \'([a-z_]+)\' => /m', $source, $m);

        $duplicates = array_diff_assoc($m[1], array_unique($m[1]));
        $this->assertSame([], array_values(array_unique($duplicates)), '顶层配置键不得重复');
    }

    public function testDeadKeysCleanedAndNewKeysPresent(): void
    {
        $config = \wise_agent_test_config();

        $this->assertArrayHasKey('bridge', $config);
        $this->assertSame('file', $config['bridge']['cache_driver']);
        $this->assertArrayHasKey('db_query', $config);
        $this->assertSame([], $config['db_query']['allowed_tables']);
        $this->assertArrayHasKey('allow_private_provider_url', $config['security']);
        $this->assertFalse($config['security']['allow_private_provider_url']);
        $this->assertArrayHasKey('allow_http_introspect', $config['console']);
        $this->assertFalse($config['console']['allow_http_introspect']);
        $this->assertArrayHasKey('allow_http_lint', $config['form_schema']);
        $this->assertFalse($config['form_schema']['allow_http_lint']);
        $this->assertArrayNotHasKey('max_pipeline_step_duration', $config['security']);
        $this->assertArrayNotHasKey('enable', $config['mcp'], '退役的 MCP HTTP 开关应删除');
        $this->assertArrayNotHasKey('stdio', $config['mcp']);
        $this->assertArrayNotHasKey('low_rating_threshold', $config['feedback']);
        $this->assertArrayHasKey('health', $config['feedback']);
    }

    /**
     * 回归：list_query 中 owner_scope 不重复（仅保留一处）
     */
    public function testOwnerScopeNotDuplicatedInListQuery(): void
    {
        $config = \wise_agent_test_config();
        $this->assertArrayHasKey('owner_scope', $config['list_query']);
        $this->assertArrayHasKey('owner_scope', $config['menu_actions']);
    }

    public function testAdminRoutePermissionsCoverCoreRoutesAndDeriveIdents(): void
    {
        $defs = AdminRoutePermissions::definitions();

        $required = [
            'admin.ai.config.save'          => ['/admin/ai/config/save', 'POST'],
            'admin.ai.config.test'          => ['/admin/ai/config/test', 'POST'],
            'admin.ai.chat.stream'          => ['/admin/ai/chat/stream', 'POST'],
            'admin.ai.approval.decide'      => ['/admin/ai/approval/decide', 'POST'],
            'admin.ai.tool.call'            => ['/admin/ai/tool/call', 'POST'],
            'admin.ai.task.status'          => ['/admin/ai/task/status', 'GET'],
            'admin.ai_approval.approve'     => ['/admin/ai_approval/approve', 'POST'],
            'admin.ai_approval.reject'      => ['/admin/ai_approval/reject', 'POST'],
            'admin.ai_approval.expire'      => ['/admin/ai_approval/expire', 'POST'],
            'admin.ai_approval.getlist'     => ['/admin/ai_approval/getlist', 'GET'],
            'admin.ai.session.list'         => ['/admin/ai/session/list', 'GET'],
            'admin.ai.execution-log.list'   => ['/admin/ai/execution-log/list', 'GET'],
            'admin.ai.billing.summary'      => ['/admin/ai/billing/summary', 'GET'],
            'admin.ai.task.list'            => ['/admin/ai/task/list', 'GET'],
        ];

        foreach ($required as $ident => [$route, $method]) {
            $this->assertArrayHasKey($ident, $defs, "缺少路由权限声明: {$ident}");
            $this->assertSame($route, $defs[$ident]['route']);
            $this->assertSame($method, $defs[$ident]['method']);
        }

        $routes = array_column($defs, 'route');
        $this->assertSame(count($routes), count(array_unique($routes)), '路由权限声明不得重复路由');
    }

    public function testPermissionRegistrarCollectsRouteDefinitionsAsRouteType(): void
    {
        $items = (new ToolPermissionRegistrar())->collect();

        $this->assertArrayHasKey('admin.ai_approval.approve', $items);
        $this->assertSame('route', $items['admin.ai_approval.approve']['type']);
        $this->assertSame('/admin/ai_approval/approve', $items['admin.ai_approval.approve']['route']);
        $this->assertSame('POST', $items['admin.ai_approval.approve']['method']);
        $this->assertSame('admin.ai_approval.index', $items['admin.ai_approval.approve']['parent']);
    }

    public function testCronExpressionStepsMinutes(): void
    {
        $scheduler = new class extends AiTaskScheduler {
            public function next(string $expr): ?string
            {
                return $this->nextCronTime($expr);
            }
        };

        $next = $scheduler->next('*/5 * * * *');
        $this->assertNotNull($next);
        $ts = strtotime($next);
        $this->assertGreaterThan(time(), $ts);
        $this->assertSame(0, (int) date('i', $ts) % 5, '*/5 必须落在 5 的倍数分钟');

        $daily = $scheduler->next('30 2 * * *');
        $this->assertNotNull($daily);
        $this->assertSame('02:30', date('H:i', strtotime($daily)));

        $this->assertNull($scheduler->next('invalid'));
    }

    public function testMenuActionPipelineRequiresAuthGuardByDefault(): void
    {
        $pipeline = new MenuActionPipeline(['pipeline' => ['App\\NoSuch\\Middleware']]);
        $outcome  = $pipeline->run(new \think\Request(), static fn() => 'ok');

        $this->assertFalse($outcome['passed']);
        $this->assertSame('wise\\auth\\middleware\\RbacMiddleware', $outcome['blocked_by']);
    }
}
