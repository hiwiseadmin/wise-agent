<?php
declare(strict_types=1);

namespace wise\agent\security;

/**
 * wise-agent 后台路由权限声明
 *
 * 以「包级权限 provider」方式声明全部 /admin/ai/*、/admin/ai_approval/*、
 * /admin/ai_task/*、页面路由的 action 级权限节点（type=route），
 * 在 wise-auth 默认 whitelist 模式下为 RBAC 中间件提供路由 → 权限匹配依据。
 *
 * 权限标识与菜单派生规则（MenuPermissionBridge path_to_dot）保持一致，
 * 控制器层校验的标识直接引用同一份常量，避免「路由权限」与「控制器权限」分裂。
 */
final class AdminRoutePermissions
{
    public const PAGE_CHAT           = 'admin.ai_chat.index';
    public const PAGE_CONFIG         = 'admin.ai_config.index';
    public const PAGE_APPROVAL       = 'admin.ai_approval.index';
    public const PAGE_BILLING        = 'admin.ai.billing.index';
    public const PAGE_TASK           = 'admin.ai_task.index';
    public const PAGE_SESSION        = 'admin.ai_session.index';
    public const PAGE_EXECUTION_LOG  = 'admin.ai_execution_log.index';

    public const SESSION_LIST   = 'admin.ai.session.list';
    public const SESSION_GET    = 'admin.ai.session.get';
    public const SESSION_DELETE = 'admin.ai.session.delete';

    public const EXECUTION_LOG_LIST = 'admin.ai.execution-log.list';
    public const EXECUTION_LOG_GET  = 'admin.ai.execution-log.get';
    public const EXECUTION_LOG_STAT = 'admin.ai.execution-log.stat';

    public const TASK_LIST = 'admin.ai.task.list';
    public const TASK_GET  = 'admin.ai.task.get';
    public const TASK_STAT = 'admin.ai.task.stat';

    public const BILLING_SUMMARY = 'admin.ai.billing.summary';

    /**
     * 路由权限定义（父节点在前，保证树形层级正确）
     *
     * @return array<string, array{name:string, description:string, route:string, method:string, parent:string}>
     */
    public static function definitions(): array
    {
        return [
            self::PAGE_CHAT => [
                'name'        => 'AI 对话',
                'description' => 'AI 助手对话页面',
                'route'       => '/admin/ai_chat/index',
                'method'      => 'GET',
                'parent'      => '',
            ],
            self::PAGE_CONFIG => [
                'name'        => 'AI 设置',
                'description' => 'AI 模型提供商配置页面',
                'route'       => '/admin/ai_config/index',
                'method'      => 'GET',
                'parent'      => '',
            ],
            self::PAGE_APPROVAL => [
                'name'        => 'AI 能力审批',
                'description' => 'AI 能力审批中心页面',
                'route'       => '/admin/ai_approval/index',
                'method'      => 'GET',
                'parent'      => '',
            ],
            self::PAGE_BILLING => [
                'name'        => '用量仪表盘',
                'description' => 'AI 用量与成本估算仪表盘页面',
                'route'       => '/admin/ai/billing/index',
                'method'      => 'GET',
                'parent'      => '',
            ],
            self::PAGE_SESSION => [
                'name'        => 'AI 会话管理',
                'description' => 'AI 会话管理页面',
                'route'       => '/admin/ai_session/index',
                'method'      => 'GET',
                'parent'      => '',
            ],
            self::PAGE_EXECUTION_LOG => [
                'name'        => 'AI 执行日志',
                'description' => 'AI 工具调用执行日志页面',
                'route'       => '/admin/ai_execution_log/index',
                'method'      => 'GET',
                'parent'      => '',
            ],
            self::PAGE_TASK => [
                'name'        => 'AI 任务中心',
                'description' => 'AI 任务执行轨迹与统计页面',
                'route'       => '/admin/ai_task/index',
                'method'      => 'GET',
                'parent'      => '',
            ],
            'admin.ai_task.detail' => [
                'name'        => '任务详情页',
                'description' => 'AI 任务详情页面',
                'route'       => '/admin/ai_task/detail',
                'method'      => 'GET',
                'parent'      => self::PAGE_TASK,
            ],

            'admin.ai.config' => [
                'name'        => '读取 AI 配置',
                'description' => '读取 Provider 配置（API Key 脱敏）',
                'route'       => '/admin/ai/config',
                'method'      => 'GET',
                'parent'      => self::PAGE_CONFIG,
            ],
            'admin.ai.config.save' => [
                'name'        => '保存 AI 配置',
                'description' => '保存 Provider 配置',
                'route'       => '/admin/ai/config/save',
                'method'      => 'POST',
                'parent'      => self::PAGE_CONFIG,
            ],
            'admin.ai.config.test' => [
                'name'        => '测试 AI 连接',
                'description' => '测试 Provider 连接',
                'route'       => '/admin/ai/config/test',
                'method'      => 'POST',
                'parent'      => self::PAGE_CONFIG,
            ],
            'admin.ai.providers' => [
                'name'        => '可用 Provider 列表',
                'description' => '查询可用 AI Provider',
                'route'       => '/admin/ai/providers',
                'method'      => 'GET',
                'parent'      => self::PAGE_CONFIG,
            ],
            'admin.ai.models' => [
                'name'        => '可用模型列表',
                'description' => '查询 Provider 可用模型',
                'route'       => '/admin/ai/models',
                'method'      => 'GET',
                'parent'      => self::PAGE_CONFIG,
            ],

            'admin.ai.sessions' => [
                'name'        => '我的会话列表',
                'description' => '列出当前用户的 AI 会话',
                'route'       => '/admin/ai/sessions',
                'method'      => 'GET',
                'parent'      => self::PAGE_CHAT,
            ],
            'admin.ai.session.detail' => [
                'name'        => '会话消息详情',
                'description' => '读取当前用户会话消息',
                'route'       => '/admin/ai/session/detail',
                'method'      => 'GET',
                'parent'      => self::PAGE_CHAT,
            ],
            'admin.ai.session.create' => [
                'name'        => '创建会话',
                'description' => '创建 AI 会话',
                'route'       => '/admin/ai/session/create',
                'method'      => 'POST',
                'parent'      => self::PAGE_CHAT,
            ],
            'admin.ai.session.rename' => [
                'name'        => '重命名会话',
                'description' => '重命名当前用户的 AI 会话',
                'route'       => '/admin/ai/session/rename',
                'method'      => 'POST',
                'parent'      => self::PAGE_CHAT,
            ],
            'admin.ai.session.clear' => [
                'name'        => '清空会话',
                'description' => '清空当前用户会话消息',
                'route'       => '/admin/ai/session/clear',
                'method'      => 'POST',
                'parent'      => self::PAGE_CHAT,
            ],
            'admin.ai.session.interrupted-status' => [
                'name'        => '会话中断状态',
                'description' => '查询会话是否存在中断任务',
                'route'       => '/admin/ai/session/interrupted-status',
                'method'      => 'GET',
                'parent'      => self::PAGE_CHAT,
            ],
            'admin.ai.chat.stream' => [
                'name'        => '流式对话',
                'description' => 'SSE 流式对话',
                'route'       => '/admin/ai/chat/stream',
                'method'      => 'POST',
                'parent'      => self::PAGE_CHAT,
            ],
            'admin.ai.chat.stop' => [
                'name'        => '停止对话',
                'description' => '停止当前会话的流式输出',
                'route'       => '/admin/ai/chat/stop',
                'method'      => 'POST',
                'parent'      => self::PAGE_CHAT,
            ],
            'admin.ai.chat.resume' => [
                'name'        => '恢复对话',
                'description' => '恢复中断的 AI 对话',
                'route'       => '/admin/ai/chat/resume',
                'method'      => 'POST',
                'parent'      => self::PAGE_CHAT,
            ],
            'admin.ai.task.status' => [
                'name'        => '异步任务状态',
                'description' => '查询异步任务执行状态',
                'route'       => '/admin/ai/task/status',
                'method'      => 'GET',
                'parent'      => self::PAGE_CHAT,
            ],

            'admin.ai.approval.pending' => [
                'name'        => '我的审批单',
                'description' => '当前用户的待审批 / 最近审批单',
                'route'       => '/admin/ai/approval/pending',
                'method'      => 'GET',
                'parent'      => self::PAGE_CHAT,
            ],
            'admin.ai.approval.decide' => [
                'name'        => '处理审批单',
                'description' => '批准 / 驳回 / 撤回审批单',
                'route'       => '/admin/ai/approval/decide',
                'method'      => 'POST',
                'parent'      => self::PAGE_CHAT,
            ],

            'admin.ai.tools' => [
                'name'        => '可用工具列表',
                'description' => '查询已注册的 AI 工具',
                'route'       => '/admin/ai/tools',
                'method'      => 'GET',
                'parent'      => self::PAGE_CONFIG,
            ],
            'admin.ai.workflow-nodes' => [
                'name'        => '工作流节点列表',
                'description' => '查询工作流节点定义',
                'route'       => '/admin/ai/workflow-nodes',
                'method'      => 'GET',
                'parent'      => self::PAGE_CONFIG,
            ],
            'admin.ai.adapters' => [
                'name'        => '模型适配器列表',
                'description' => '查询模型适配器信息',
                'route'       => '/admin/ai/adapters',
                'method'      => 'GET',
                'parent'      => self::PAGE_CONFIG,
            ],
            'admin.ai.tool.call' => [
                'name'        => '手动调用工具',
                'description' => '调试用工具调用',
                'route'       => '/admin/ai/tool/call',
                'method'      => 'POST',
                'parent'      => self::PAGE_CONFIG,
            ],
            'admin.ai.widget.config' => [
                'name'        => '挂件配置',
                'description' => '读取 AI 挂件开关与插件声明',
                'route'       => '/admin/ai/widget/config',
                'method'      => 'GET',
                'parent'      => self::PAGE_CHAT,
            ],

            'admin.ai_approval.getlist' => [
                'name'        => '审批列表',
                'description' => '审批单分页查询',
                'route'       => '/admin/ai_approval/getlist',
                'method'      => 'GET',
                'parent'      => self::PAGE_APPROVAL,
            ],
            'admin.ai_approval.preview' => [
                'name'        => '审批预览',
                'description' => '审批单详情预览',
                'route'       => '/admin/ai_approval/preview',
                'method'      => 'GET',
                'parent'      => self::PAGE_APPROVAL,
            ],
            'admin.ai_approval.stat' => [
                'name'        => '审批统计',
                'description' => '审批单状态统计',
                'route'       => '/admin/ai_approval/stat',
                'method'      => 'GET',
                'parent'      => self::PAGE_APPROVAL,
            ],
            'admin.ai_approval.approve' => [
                'name'        => '批准申请',
                'description' => '批准审批单',
                'route'       => '/admin/ai_approval/approve',
                'method'      => 'POST',
                'parent'      => self::PAGE_APPROVAL,
            ],
            'admin.ai_approval.reject' => [
                'name'        => '驳回申请',
                'description' => '驳回审批单',
                'route'       => '/admin/ai_approval/reject',
                'method'      => 'POST',
                'parent'      => self::PAGE_APPROVAL,
            ],
            'admin.ai_approval.cancel' => [
                'name'        => '撤回申请',
                'description' => '撤回审批单',
                'route'       => '/admin/ai_approval/cancel',
                'method'      => 'POST',
                'parent'      => self::PAGE_APPROVAL,
            ],
            'admin.ai_approval.expire' => [
                'name'        => '清理过期',
                'description' => '批量失效过期审批单',
                'route'       => '/admin/ai_approval/expire',
                'method'      => 'POST',
                'parent'      => self::PAGE_APPROVAL,
            ],

            self::BILLING_SUMMARY => [
                'name'        => '用量汇总查询',
                'description' => '近 30 天用量汇总',
                'route'       => '/admin/ai/billing/summary',
                'method'      => 'GET',
                'parent'      => self::PAGE_BILLING,
            ],

            self::TASK_LIST => [
                'name'        => '任务列表',
                'description' => 'AI 任务分页列表',
                'route'       => '/admin/ai/task/list',
                'method'      => 'GET',
                'parent'      => self::PAGE_TASK,
            ],
            self::TASK_GET => [
                'name'        => '任务详情',
                'description' => 'AI 任务详情',
                'route'       => '/admin/ai/task/get',
                'method'      => 'GET',
                'parent'      => self::PAGE_TASK,
            ],
            self::TASK_STAT => [
                'name'        => '任务统计',
                'description' => 'AI 任务统计',
                'route'       => '/admin/ai/task/stat',
                'method'      => 'GET',
                'parent'      => self::PAGE_TASK,
            ],

            'admin.ai_session.detail' => [
                'name'        => '会话管理详情页',
                'description' => '会话消息明细页面',
                'route'       => '/admin/ai_session/detail',
                'method'      => 'GET',
                'parent'      => self::PAGE_SESSION,
            ],
            self::SESSION_LIST => [
                'name'        => '会话列表',
                'description' => '按会话聚合的会话列表',
                'route'       => '/admin/ai/session/list',
                'method'      => 'GET',
                'parent'      => self::PAGE_SESSION,
            ],
            self::SESSION_GET => [
                'name'        => '会话详情',
                'description' => '单个会话的消息明细',
                'route'       => '/admin/ai/session/get',
                'method'      => 'GET',
                'parent'      => self::PAGE_SESSION,
            ],
            self::SESSION_DELETE => [
                'name'        => '删除会话',
                'description' => '删除会话消息',
                'route'       => '/admin/ai/session/delete',
                'method'      => 'POST',
                'parent'      => self::PAGE_SESSION,
            ],

            'admin.ai_execution_log.detail' => [
                'name'        => '执行日志详情页',
                'description' => '工具调用日志详情页面',
                'route'       => '/admin/ai_execution_log/detail',
                'method'      => 'GET',
                'parent'      => self::PAGE_EXECUTION_LOG,
            ],
            self::EXECUTION_LOG_LIST => [
                'name'        => '日志列表',
                'description' => '工具调用执行日志列表',
                'route'       => '/admin/ai/execution-log/list',
                'method'      => 'GET',
                'parent'      => self::PAGE_EXECUTION_LOG,
            ],
            self::EXECUTION_LOG_GET => [
                'name'        => '日志详情',
                'description' => '单条执行日志详情',
                'route'       => '/admin/ai/execution-log/get',
                'method'      => 'GET',
                'parent'      => self::PAGE_EXECUTION_LOG,
            ],
            self::EXECUTION_LOG_STAT => [
                'name'        => '日志统计',
                'description' => '执行日志按状态 / 来源统计',
                'route'       => '/admin/ai/execution-log/stat',
                'method'      => 'GET',
                'parent'      => self::PAGE_EXECUTION_LOG,
            ],
        ];
    }
}
