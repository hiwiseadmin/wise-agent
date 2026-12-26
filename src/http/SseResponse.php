<?php
declare(strict_types=1);

namespace wise\agent\http;

use think\Response;
use wise\support\context\ContextualLogger;
use wise\support\runtime\Runtime;

/**
 * Server-Sent Events 响应
 *
 * 流式输出收口在 Response 层：
 *   - FPM：通过框架 Response 的输出方法逐帧下发，不清理宿主已有输出缓冲；
 *   - Swoole/Workerman 常驻协程：通过协程上下文或容器绑定的流式写入器
 *     （`wise-agent.sse_writer` / `Runtime::context()['sse_writer']`）写回协程响应，
 *     避免在协程中直写 `header()` 导致响应头丢失或输出到 worker 标准输出。
 *
 * 数据契约：`$data` 为可迭代的事件序列，每个元素形如
 *   `['type' => 'token', 'content' => '...', ...]`
 * 输出为 `event: {type}\ndata: {json}\n\n`，与既有前端解析逻辑保持一致。
 */
class SseResponse extends Response
{
    /** @var iterable<array<string, mixed>> */
    protected $data;

    /** 是否启用流式输出准备（解除超时限制；不再清理宿主输出缓冲） */
    protected bool $prepareOutput = true;

    /**
     * 流式写入器（Swoole/Workerman 适配器注册）
     *
     * 签名：function(int $status, array<string,string> $headers): callable(string $chunk): void
     * 或简化为 function(int $status, array $headers, ?string $chunk): void（chunk=null 表示发送响应头）。
     *
     * @var callable|null
     */
    protected static $writer = null;

    /**
     * @param iterable<array<string, mixed>> $data          事件序列（生成器或数组）
     * @param int                            $code          HTTP 状态码
     * @param array<string, string>          $headers       额外响应头（如 CORS）
     * @param bool                           $prepareOutput 是否启用流式输出准备
     */
    public function __construct(iterable $data, int $code = 200, array $headers = [], bool $prepareOutput = true)
    {
        $this->data          = $data;
        $this->code          = $code;
        $this->prepareOutput = $prepareOutput;
        $this->header = array_merge([
            'Content-Type'      => 'text/event-stream; charset=utf-8',
            'Cache-Control'     => 'no-cache',
            'Connection'        => 'keep-alive',
            'X-Accel-Buffering' => 'no',
        ], $headers);
    }

    /**
     * 注册/清除流式写入器（由常驻运行时适配层调用）
     *
     * @param callable|null $writer function(int $status, array $headers, ?string $chunk): void
     */
    public static function setWriter(?callable $writer): void
    {
        self::$writer = $writer;
    }

    /**
     * 流式响应没有可预渲染的内容
     */
    public function getContent(): string
    {
        return '';
    }

    /**
     * 发送响应头并逐条下发事件
     */
    public function send(): void
    {
        if ($this->prepareOutput && !Runtime::isSwoole()) {
            if (function_exists('set_time_limit')) {
                @set_time_limit(0);
            }
        }

        $writer = $this->resolveWriter();

        if ($writer !== null) {
            $writer($this->code, $this->header, null);
        } else {
            $this->sendHeaders();
        }

        try {
            foreach ($this->data as $event) {
                $this->emit(is_array($event) ? $event : ['type' => 'message'], $writer);

                if ($this->prepareOutput) {
                    $this->flush();
                }
            }
        } catch (\Throwable $e) {
            try {
                ContextualLogger::warning('[SseResponse] stream interrupted: ' . $e->getMessage());
            } catch (\Throwable) {
            }

            try {
                $this->emit(['type' => 'error', 'message' => 'An error occurred while processing your request.'], $writer);
                $this->emit(['type' => 'done', 'success' => false], $writer);
            } catch (\Throwable) {
            }
        }
    }

    /**
     * 下送单条事件
     *
     * @param array<string, mixed> $event
     * @param callable|null        $writer
     */
    protected function emit(array $event, ?callable $writer = null): void
    {
        $type = (string) ($event['type'] ?? 'message');
        $type = (string) preg_replace('/[^a-zA-Z0-9_-]/', '', $type);

        if ($type === '') {
            $type = 'message';
        }

        $payload = json_encode($event, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        $frame   = 'event: ' . $type . "\ndata: " . $payload . "\n\n";

        if ($writer !== null) {
            $writer($this->code, $this->header, $frame);

            return;
        }

        $this->sendData($frame);
    }

    /**
     * 解析流式写入器：静态注册优先，其次协程上下文 / 容器
     */
    protected function resolveWriter(): ?callable
    {
        if (is_callable(self::$writer)) {
            return self::$writer;
        }

        if (Runtime::inCoroutine()) {
            $context = Runtime::context();
            if ($context !== null && isset($context['sse_writer']) && is_callable($context['sse_writer'])) {
                return $context['sse_writer'];
            }
        }

        try {
            if (function_exists('app')) {
                $app = app();
                if (is_object($app) && method_exists($app, 'has') && $app->has('wise-agent.sse_writer')) {
                    $writer = $app->get('wise-agent.sse_writer');
                    if (is_callable($writer)) {
                        return $writer;
                    }
                }
            }
        } catch (\Throwable) {
        }

        return null;
    }

    /**
     * 发送响应头（FPM / 非协程运行时）
     */
    protected function sendHeaders(): void
    {
        if (headers_sent() || Runtime::isSwoole()) {
            return;
        }

        http_response_code($this->code);

        foreach ($this->header as $name => $value) {
            header($name . ': ' . $value);
        }
    }

    /**
     * 立即把已写入的输出推给客户端（不清空宿主输出缓冲）
     */
    protected function flush(): void
    {
        if (!Runtime::isSwoole() && ob_get_level() > 0) {
            @ob_flush();
        }

        if (!Runtime::isSwoole()) {
            @flush();
        }
    }
}
