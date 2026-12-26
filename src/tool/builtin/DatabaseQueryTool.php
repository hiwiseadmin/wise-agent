<?php
declare(strict_types=1);

namespace wise\agent\tool\builtin;


use wise\support\context\ContextualLogger;
use think\facade\Db;
use wise\agent\security\CapabilityAccess;
use wise\agent\tool\BaseTool;

/**
 * 数据库查询工具
 *
 * 执行只读 SQL 查询。出于安全考虑，默认禁用。
 */
class DatabaseQueryTool extends BaseTool
{
    /** @var int 最大查询执行时间（毫秒） */
    protected int $maxExecutionTime = 30000;

    public function getName(): string
    {
        return 'db_query';
    }

    public function getDescription(): string
    {
        return 'Execute a read-only SQL query (SELECT only). Returns results as JSON. Use for data analysis and reporting.';
    }

    public function getParameters(): array
    {
        return [
            'type'       => 'object',
            'properties' => [
                'query' => [
                    'type'        => 'string',
                    'description' => 'The SELECT SQL query to execute (read-only)',
                ],
                'limit' => [
                    'type'        => 'integer',
                    'description' => 'Maximum number of rows to return (default: 100)',
                ],
            ],
            'required'   => ['query'],
        ];
    }

    public function getPermission(): string
    {
        return 'ai.tool.db_query';
    }

    public function requireConfirmation(): bool
    {
        return true;
    }

    public function getAccess(): string
    {
        return CapabilityAccess::READ;
    }

    public function getRiskLevel(): string
    {
        return CapabilityAccess::RISK_MEDIUM;
    }

    public function execute(array $arguments): string
    {
        $query = trim($arguments['query'] ?? '');
        $limit = (int) ($arguments['limit'] ?? 100);

        if (empty($query)) {
            return json_encode(['error' => 'Query is required']);
        }

        $upperQuery = strtoupper($query);
        if (!str_starts_with($upperQuery, 'SELECT') && !str_starts_with($upperQuery, 'SHOW') && !str_starts_with($upperQuery, 'DESCRIBE') && !str_starts_with($upperQuery, 'EXPLAIN')) {
            return json_encode(['error' => 'Only read-only queries are allowed (SELECT, SHOW, DESCRIBE, EXPLAIN)']);
        }

        $normalized = preg_replace('/\/\*.*?\*\//s', ' ', $query);
        $normalized = preg_replace('/--[^\n]*/', ' ', $normalized);
        $normalized = preg_replace('/#[^\n]*/', ' ', $normalized);
        $normalized = strtoupper($normalized);

        $withoutTrailing = rtrim(trim((string) $normalized), ';');
        if (str_contains($withoutTrailing, ';')) {
            return json_encode(['error' => 'Multiple SQL statements are not allowed']);
        }

        $dangerousKeywords = [
            'DROP', 'DELETE', 'UPDATE', 'INSERT', 'ALTER', 'CREATE',
            'TRUNCATE', 'RENAME', 'GRANT', 'REVOKE',
            'LOAD', 'EXEC', 'BENCHMARK', 'SLEEP',
            'UNION', 'INTERSECT', 'EXCEPT',
            'FOR UPDATE', 'LOCK IN SHARE MODE',
            'LOAD_FILE', 'GET_LOCK', 'RELEASE_LOCK',
        ];
        foreach ($dangerousKeywords as $keyword) {
            $pattern = preg_quote($keyword, '/');
            if (str_contains($keyword, ' ')) {
                $pattern = str_replace('\ ', '\s+', $pattern);
            }
            if (preg_match('/(?<![A-Z0-9_])' . $pattern . '(?![A-Z0-9_])/i', $normalized)) {
                return json_encode(['error' => "Dangerous SQL keyword detected: {$keyword}"]);
            }
        }

        if (preg_match('/\bINTO\s+(OUTFILE|DUMPFILE|VAR|@)/i', $normalized)) {
            return json_encode(['error' => 'SELECT INTO OUTFILE/DUMPFILE/VAR is not allowed']);
        }

        $allowedTables = $this->allowedTables();
        if ($allowedTables !== []) {
            $tables = $this->extractTables($withoutTrailing);
            foreach ($tables as $table) {
                if (!in_array(strtolower($table), $allowedTables, true)) {
                    return json_encode(['error' => "Table '{$table}' is not in db_query allowed_tables"]);
                }
            }
        }

        try {
            if ($this->maxExecutionTime > 0) {
                $query = preg_replace('/^\s*SELECT/i', "SELECT /*+ MAX_EXECUTION_TIME({$this->maxExecutionTime}) */", $query, 1);
            }

            if ($limit > 0 && !preg_match('/\bLIMIT\s+\d+(\s*,\s*\d+)?(\s+OFFSET\s+\d+)?\s*$/i', $query)) {
                $query = rtrim($query, ';') . " LIMIT {$limit}";
            }

            $results = Db::query($query);
            $hardMax = max(1, min(1000, (int) config('wise-agent.db_query.max_rows', 500)));
            $count = count($results);
            if ($count > $hardMax) {
                $results = array_slice($results, 0, $hardMax);
                $count = $hardMax;
            }

            return json_encode([
                'success' => true,
                'count'   => $count,
                'data'    => $results,
            ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        } catch (\Throwable $e) {
            ContextualLogger::error("[WiseAgent] DB query error: " . $e->getMessage(), [
                'query'     => substr($query, 0, 500),
                'exception' => get_class($e),
            ]);
            return json_encode(['error' => 'Query execution failed. Check the SQL syntax and try again.']);
        }
    }

    /**
     * 允许查询的表白名单（配置键 wise-agent.db_query.allowed_tables）
     *
     * @return string[]
     */
    protected function allowedTables(): array
    {
        try {
            $tables = (array) config('wise-agent.db_query.allowed_tables', []);
        } catch (\Throwable) {
            return [];
        }

        return array_values(array_filter(array_map(
            static fn($t): string => strtolower(trim((string) $t)),
            $tables
        )));
    }

    /**
     * 粗略提取 FROM / JOIN 后的表名（用于白名单校验）
     *
     * @return string[]
     */
    protected function extractTables(string $normalizedSql): array
    {
        $tables = [];
        if (preg_match_all('/\b(?:FROM|JOIN)\s+`?([a-zA-Z0-9_\.]+)`?/i', $normalizedSql, $matches)) {
            foreach ($matches[1] as $table) {
                $tables[] = strtolower(str_replace('`', '', (string) $table));
            }
        }

        return array_values(array_unique($tables));
    }
}
