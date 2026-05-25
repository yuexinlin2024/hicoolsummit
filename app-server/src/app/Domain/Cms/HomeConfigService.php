<?php

declare(strict_types=1);

namespace App\Domain\Cms;

use App\Common\Code;
use App\Common\Exception\BizException;

/**
 * 首页配置读取服务（US-022）
 *
 * 业务规则下沉的纯类（与存储解耦，便于以内存替身单测）：
 *  - config()：读取单活动首页配置，组装为前端 `HomeConfig` 契约
 *      `{version, stage, lang, modules, bottomNav}`；配置缺失按基础配置兜底（AC#3）。
 *  - module()：返回单个模块配置（GET /home/config/{module}）；未知 / 不存在模块抛 404。
 *
 * ⚠️【多语言不降维】模块 data 内的可翻译字段保留 {zh,en} 对象返回（对齐前端 LangText 契约，
 *    前端 pickText 客户端取值）；`lang` 仅为请求参数回显（缓存 key / 上下文用），不改变内容形态。
 *    与「出参可翻译字段过 Lang::serializeRow 降维」的接口不同——首页配置因前端持 {zh,en} 而例外。
 */
final class HomeConfigService
{
    /** 单活动配置键（hc_home_config.config_key 唯一）。 */
    public const CONFIG_KEY = 'default';

    /** 合法首页模块类型（对齐前端 HomeModuleType；§4.3 骨架）。 */
    public const MODULE_TYPES = array(
        'hero', 'quickNav', 'highlights', 'impact', 'summitFormat',
        'guests', 'media', 'sponsors', 'partners', 'assistantFab', 'ticketNotify',
    );

    /** 合法运营阶段（current_stage 与 overrides 键；对齐前端 OperatingStage）。 */
    public const STAGES = array('promotion', 'recruitment', 'sprint');

    /** 底部导航合法 key（固定 4 项；对齐前端 BottomNavItem.key）。 */
    private const BOTTOM_NAV_KEYS = array('home', 'schedule', 'exhibitor', 'mine');

    /**
     * 多语言字段名：出现在模块 data / overrides.data 任意层级时，其值必须为合法 {zh,en} 结构。
     * 取自前端 cms.ts 全部 LangText 字段（保存时校验「多语言结构」用）。
     */
    private const LANGTEXT_KEYS = array(
        'title', 'subtitle', 'date', 'location', 'text', 'label',
        'desc', 'note', 'name', 'company', 'groupName',
    );

    /**
     * @param HomeConfigRepository $repository    配置仓储
     * @param (callable():string)|null $versionFactory 版本号生成器（保存时刷新 version 用；默认按时间戳生成，注入便于测试确定性）
     */
    public function __construct(
        private readonly HomeConfigRepository $repository,
        private readonly mixed $versionFactory = null,
    ) {
    }

    /**
     * 首页完整配置（前端 HomeConfig 契约）。
     *
     * @param string $lang 请求语言（zh/en），仅回显，不降维内容
     * @return array{version: string, stage: string, lang: string, modules: array<int, array<string, mixed>>, bottomNav: array<int, array<string, mixed>>}
     */
    public function config(string $lang): array
    {
        $row = $this->repository->find(self::CONFIG_KEY);

        if ($row === null) {
            $base = DefaultHomeConfig::config();

            return array(
                'version'   => $base['version'],
                'stage'     => $base['stage'],
                'lang'      => $lang,
                'modules'   => $base['modules'],
                'bottomNav' => $base['bottomNav'],
            );
        }

        return array(
            'version'   => $this->stringOr($row, 'version', '1'),
            'stage'     => $this->stringOr($row, 'current_stage', DefaultHomeConfig::STAGE),
            'lang'      => $lang,
            // 行存在但 modules/bottom_nav 为空或非数组时，仍按基础配置兜底（AC#3）。
            'modules'   => $this->arrayOr($row, 'modules', DefaultHomeConfig::modules()),
            'bottomNav' => $this->arrayOr($row, 'bottom_nav', DefaultHomeConfig::bottomNav()),
        );
    }

    /**
     * 保存首页配置（US-023 · 运营后台调用）。
     *
     * 校验「必填 + 多语言结构」后落库并刷新 version（控前端缓存失效），随后按 config() 同口径
     * 回查返回（保证「保存什么 → GET 读到什么」一致）。校验失败抛 400（BizException），由框架
     * 自动捕获为 ret=400。modules/bottom_nav 以【PHP 数组】交给仓储，JSON 编码在 Model 边界完成。
     *
     * @param array<string, mixed> $input 待保存配置：{stage, modules, bottomNav}（camelCase，对齐前端 HomeConfig 写入子集）
     * @param string $lang 请求语言（仅回显，不降维内容）
     * @return array{version: string, stage: string, lang: string, modules: array<int, array<string, mixed>>, bottomNav: array<int, array<string, mixed>>}
     * @throws BizException 必填缺失 / 类型非法 / 多语言结构非法（400）
     */
    public function save(array $input, string $lang): array
    {
        $stage     = $this->validateStage($input['stage'] ?? null);
        $modules   = $this->validateModules($input['modules'] ?? null);
        $bottomNav = $this->validateBottomNav($input['bottomNav'] ?? null);

        $this->repository->save(self::CONFIG_KEY, array(
            'version'       => $this->nextVersion(),
            'current_stage' => $stage,
            'modules'       => $modules,
            'bottom_nav'    => $bottomNav,
        ));

        // 回查并按读取契约组装返回（单一格式化路径，读写形态一致）。
        return $this->config($lang);
    }

    /**
     * 单个首页模块配置。
     *
     * @param string $type 模块类型（须为 MODULE_TYPES 之一）
     * @param string $lang 请求语言（仅回显）
     * @return array<string, mixed> 单模块（type/visible/sortOrder/data[/overrides]）
     * @throws BizException 未知模块类型 / 配置中不存在该模块（404）
     */
    public function module(string $type, string $lang): array
    {
        if (!in_array($type, self::MODULE_TYPES, true)) {
            throw new BizException('模块不存在', Code::NOT_FOUND);
        }

        $config = $this->config($lang);
        foreach ($config['modules'] as $module) {
            if (is_array($module) && ($module['type'] ?? null) === $type) {
                return $module;
            }
        }

        throw new BizException('模块不存在', Code::NOT_FOUND);
    }

    /**
     * 从行取字符串列，缺失/空白回退默认值。
     *
     * @param array<string, mixed> $row
     */
    private function stringOr(array $row, string $key, string $default): string
    {
        if (!array_key_exists($key, $row)) {
            return $default;
        }
        $value = $row[$key];
        if (!is_scalar($value)) {
            return $default;
        }
        $value = trim((string) $value);

        return $value !== '' ? $value : $default;
    }

    /**
     * 从行取数组列，缺失/空数组/非数组回退默认值（行存在但该列未配置时的兜底）。
     *
     * @param array<string, mixed>             $row
     * @param array<int, array<string, mixed>> $default
     * @return array<int, array<string, mixed>>
     */
    private function arrayOr(array $row, string $key, array $default): array
    {
        if (!array_key_exists($key, $row) || !is_array($row[$key]) || $row[$key] === array()) {
            return $default;
        }

        return $row[$key];
    }

    // ───────────────────────── 保存校验（US-023）─────────────────────────

    /** 生成新的版本号（刷新缓存失效键）；注入 versionFactory 优先（测试确定性），否则按时间戳。 */
    private function nextVersion(): string
    {
        if (is_callable($this->versionFactory)) {
            return (string) ($this->versionFactory)();
        }

        // 时间戳 + 高精度计数后缀，确保每次保存版本号变化（CDN/ETag 据此失效）。
        return date('YmdHis') . '.' . substr((string) hrtime(true), -6);
    }

    /**
     * 校验运营阶段（current_stage 必填，须 ∈ STAGES）。
     *
     * @param mixed $stage
     * @throws BizException 缺失 / 非法（400）
     */
    private function validateStage(mixed $stage): string
    {
        if (!is_string($stage) || !in_array($stage, self::STAGES, true)) {
            throw new BizException('运营阶段非法（须为 promotion/recruitment/sprint）', Code::BAD_REQUEST);
        }

        return $stage;
    }

    /**
     * 校验并归一化模块数组（必填非空、类型合法且不重复、显隐/排序/数据结构齐备、多语言结构正确）。
     *
     * @param mixed $modules
     * @return array<int, array<string, mixed>>
     * @throws BizException 校验失败（400）
     */
    private function validateModules(mixed $modules): array
    {
        if (!is_array($modules) || $modules === array() || !array_is_list($modules)) {
            throw new BizException('模块配置不能为空', Code::BAD_REQUEST);
        }

        $seen = array();
        $result = array();
        foreach ($modules as $module) {
            if (!is_array($module)) {
                throw new BizException('模块配置格式非法', Code::BAD_REQUEST);
            }

            $type = $module['type'] ?? null;
            if (!is_string($type) || !in_array($type, self::MODULE_TYPES, true)) {
                throw new BizException('模块类型非法', Code::BAD_REQUEST);
            }
            if (isset($seen[$type])) {
                throw new BizException("模块类型重复: {$type}", Code::BAD_REQUEST);
            }
            $seen[$type] = true;

            if (!array_key_exists('visible', $module) || !is_bool($module['visible'])) {
                throw new BizException("模块 {$type} 缺少有效的显示开关", Code::BAD_REQUEST);
            }
            if (!array_key_exists('sortOrder', $module) || !is_int($module['sortOrder'])) {
                throw new BizException("模块 {$type} 缺少有效的排序值", Code::BAD_REQUEST);
            }
            if (!array_key_exists('data', $module) || !is_array($module['data'])) {
                throw new BizException("模块 {$type} 缺少配置数据", Code::BAD_REQUEST);
            }
            $this->assertLangTextStructure($module['data'], $type);

            $normalized = array(
                'type'      => $type,
                'visible'   => $module['visible'],
                'sortOrder' => $module['sortOrder'],
                'data'      => $module['data'],
            );
            if (array_key_exists('overrides', $module)) {
                $normalized['overrides'] = $this->validateOverrides($module['overrides'], $type);
            }

            $result[] = $normalized;
        }

        return $result;
    }

    /**
     * 校验并归一化模块阶段覆盖（键须 ∈ STAGES；每项仅含可选 visible/data，含 data 时校验多语言结构）。
     *
     * @param mixed $overrides
     * @return array<string, array<string, mixed>>
     * @throws BizException 校验失败（400）
     */
    private function validateOverrides(mixed $overrides, string $type): array
    {
        if (!is_array($overrides)) {
            throw new BizException("模块 {$type} 的阶段覆盖格式非法", Code::BAD_REQUEST);
        }

        $result = array();
        foreach ($overrides as $stage => $override) {
            if (!is_string($stage) || !in_array($stage, self::STAGES, true)) {
                throw new BizException("非法的阶段覆盖键: " . (is_string($stage) ? $stage : '非字符串'), Code::BAD_REQUEST);
            }
            if (!is_array($override)) {
                throw new BizException("阶段 {$stage} 覆盖格式非法", Code::BAD_REQUEST);
            }

            $entry = array();
            if (array_key_exists('visible', $override)) {
                if (!is_bool($override['visible'])) {
                    throw new BizException("阶段 {$stage} 覆盖显示开关非法", Code::BAD_REQUEST);
                }
                $entry['visible'] = $override['visible'];
            }
            if (array_key_exists('data', $override)) {
                if (!is_array($override['data'])) {
                    throw new BizException("阶段 {$stage} 覆盖数据非法", Code::BAD_REQUEST);
                }
                $this->assertLangTextStructure($override['data'], $type);
                $entry['data'] = $override['data'];
            }

            $result[$stage] = $entry;
        }

        return $result;
    }

    /**
     * 校验并归一化底部导航（必填非空、key 合法、icon/visible 齐备、label 为合法多语言）。
     *
     * @param mixed $bottomNav
     * @return array<int, array<string, mixed>>
     * @throws BizException 校验失败（400）
     */
    private function validateBottomNav(mixed $bottomNav): array
    {
        if (!is_array($bottomNav) || $bottomNav === array() || !array_is_list($bottomNav)) {
            throw new BizException('底部导航不能为空', Code::BAD_REQUEST);
        }

        $result = array();
        foreach ($bottomNav as $item) {
            if (!is_array($item)) {
                throw new BizException('底部导航项格式非法', Code::BAD_REQUEST);
            }

            $key = $item['key'] ?? null;
            if (!is_string($key) || !in_array($key, self::BOTTOM_NAV_KEYS, true)) {
                throw new BizException('底部导航 key 非法（须为 home/schedule/exhibitor/mine）', Code::BAD_REQUEST);
            }
            if (!array_key_exists('icon', $item) || !is_string($item['icon']) || trim($item['icon']) === '') {
                throw new BizException("底部导航 {$key} 缺少图标", Code::BAD_REQUEST);
            }
            if (!array_key_exists('visible', $item) || !is_bool($item['visible'])) {
                throw new BizException("底部导航 {$key} 缺少显示开关", Code::BAD_REQUEST);
            }
            if (!$this->isValidLangText($item['label'] ?? null)) {
                throw new BizException("底部导航 {$key} 缺少有效的多语言文案", Code::BAD_REQUEST);
            }

            $result[] = array(
                'key'     => $key,
                'label'   => $item['label'],
                'icon'    => $item['icon'],
                'visible' => $item['visible'],
            );
        }

        return $result;
    }

    /**
     * 递归校验「多语言结构」：data 任意层级中，键名属于 LANGTEXT_KEYS 且值非 null 者，必须为合法 {zh,en}。
     * 命中多语言字段后不再深入其内部（避免把 {zh,en} 的 zh/en 当作待校验键）。
     *
     * @param array<int|string, mixed> $data
     * @throws BizException 多语言字段结构非法（400）
     */
    private function assertLangTextStructure(array $data, string $context): void
    {
        foreach ($data as $key => $value) {
            if ($value === null) {
                continue;
            }
            if (is_string($key) && in_array($key, self::LANGTEXT_KEYS, true)) {
                if (!$this->isValidLangText($value)) {
                    throw new BizException("{$context} 的多语言字段「{$key}」结构非法（须为 {zh,en}）", Code::BAD_REQUEST);
                }

                continue;
            }
            if (is_array($value)) {
                $this->assertLangTextStructure($value, $context);
            }
        }
    }

    /**
     * 是否为合法多语言文本：数组、含字符串 zh（en 若存在亦为字符串），且 zh/en 至少一个非空。
     *
     * @param mixed $value
     */
    private function isValidLangText(mixed $value): bool
    {
        if (!is_array($value)) {
            return false;
        }
        if (!array_key_exists('zh', $value) || !is_string($value['zh'])) {
            return false;
        }
        $en = array_key_exists('en', $value) ? $value['en'] : '';
        if ($en !== '' && !is_string($en)) {
            return false;
        }

        return trim($value['zh']) !== '' || (is_string($en) && trim($en) !== '');
    }
}
