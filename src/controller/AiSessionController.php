<?php
declare(strict_types=1);

namespace wise\agent\controller;

use think\facade\View;
use app\common\view\ViewScope;

/**
 * AI 会话管理页
 *
 * 只渲染页面；数据查询走 `admin` 组的 {@see SessionController}
 * （控制器层校验 `admin.ai.session.list` / `.get`）；删除走
 * {@see \wise\agent\controller\api\AiController::deleteSession()}（属主校验或 `admin.ai.session.delete`）。
 *
 * 页面权限由菜单声明派生（`admin.ai_session.index`），由 admin 应用全局
 * RBAC 中间件统一校验，控制器内不重复判断（与 {@see AiTaskController} 一致）。
 */
class AiSessionController extends \app\admin\controller\BaseController
{
    protected const VIEW_SCOPE = 'wise-agent';
    protected const JS_MODULE  = '../plugins/wise-agent/js/ai_session';

    protected function initialize()
    {
        parent::initialize();
        ViewScope::activate(self::VIEW_SCOPE);
        View::assign('wsconfig', array_merge(
            (array) View::get('wsconfig'),
            ['js' => self::JS_MODULE]
        ));
    }

    /**
     * 列表页
     */
    public function index()
    {
        return View::fetch('wise-agent@admin/ai_session/index');
    }

    /**
     * 会话详情页（iframe 弹层）
     */
    public function detail()
    {
        $this->assign('session_id', (string) $this->request->param('session_id/s', ''));

        return View::fetch('wise-agent@admin/ai_session/detail');
    }
}
