<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Common\Code;
use App\Common\Exception\BizException;
use App\Domain\Cms\DefaultHomeConfig;
use App\Domain\Cms\HomeConfigService;
use App\Tests\Support\InMemoryHomeConfigRepository;
use PHPUnit\Framework\TestCase;

final class HomeConfigServiceTest extends TestCase
{
    private InMemoryHomeConfigRepository $repo;

    protected function setUp(): void
    {
        $this->repo = new InMemoryHomeConfigRepository();
    }

    private function service(): HomeConfigService
    {
        return new HomeConfigService($this->repo);
    }

    /** 注入确定性版本号工厂，便于断言「刷新 version」。 */
    private function serviceWithVersion(string $version): HomeConfigService
    {
        return new HomeConfigService($this->repo, static fn (): string => $version);
    }

    /**
     * 一份合法的保存入参（最小有效集：1 模块 + 1 底部导航项）。
     *
     * @return array<string, mixed>
     */
    private function validInput(): array
    {
        return array(
            'stage'   => 'sprint',
            'modules' => array(
                array(
                    'type'      => 'hero',
                    'visible'   => true,
                    'sortOrder' => 1,
                    'data'      => array(
                        'title'    => array('zh' => '标题', 'en' => 'Title'),
                        'date'     => array('zh' => '8月18日', 'en' => 'Aug 18'),
                        'location' => array('zh' => '北京', 'en' => 'Beijing'),
                    ),
                ),
            ),
            'bottomNav' => array(
                array('key' => 'home', 'label' => array('zh' => '首页', 'en' => 'Home'), 'icon' => 'home', 'visible' => true),
            ),
        );
    }

    // ---- config() · 配置缺失按基础配置兜底（AC#3）----

    public function testConfigFallsBackToDefaultWhenMissing(): void
    {
        $config = $this->service()->config('zh');

        $this->assertSame(DefaultHomeConfig::VERSION, $config['version']);
        $this->assertSame(DefaultHomeConfig::STAGE, $config['stage']);
        $this->assertSame('zh', $config['lang']);
        $this->assertSame(DefaultHomeConfig::modules(), $config['modules']);
        $this->assertSame(DefaultHomeConfig::bottomNav(), $config['bottomNav']);
    }

    public function testConfigReturnsAllRequiredTopLevelKeys(): void
    {
        $config = $this->service()->config('zh');

        foreach (array('version', 'stage', 'lang', 'modules', 'bottomNav') as $key) {
            $this->assertArrayHasKey($key, $config);
        }
    }

    public function testConfigEchoesRequestedLang(): void
    {
        $this->assertSame('en', $this->service()->config('en')['lang']);
        $this->assertSame('zh', $this->service()->config('zh')['lang']);
    }

    // ---- config() · 多语言不降维（保留 {zh,en} 对齐前端 LangText）----

    public function testConfigKeepsLangTextObjectsForEnRequest(): void
    {
        // 即便请求 en，模块 data 仍返回 {zh,en} 对象（前端 pickText 客户端取值），不降维为字符串。
        $config = $this->service()->config('en');
        $hero = $this->moduleOfType($config['modules'], 'hero');

        $this->assertIsArray($hero['data']['title']);
        $this->assertArrayHasKey('zh', $hero['data']['title']);
        $this->assertArrayHasKey('en', $hero['data']['title']);
    }

    // ---- config() · 行存在则用存储值 ----

    public function testConfigUsesStoredRowWhenPresent(): void
    {
        $this->repo->seed(HomeConfigService::CONFIG_KEY, array(
            'version'       => '2026.06-1',
            'current_stage' => 'sprint',
            'modules'       => array(array('type' => 'hero', 'visible' => true, 'sortOrder' => 1, 'data' => array())),
            'bottom_nav'    => array(array('key' => 'home', 'label' => array('zh' => '首页'), 'icon' => 'home', 'visible' => true)),
        ));

        $config = $this->service()->config('zh');

        $this->assertSame('2026.06-1', $config['version']);
        $this->assertSame('sprint', $config['stage']);
        $this->assertCount(1, $config['modules']);
        $this->assertSame('hero', $config['modules'][0]['type']);
        $this->assertCount(1, $config['bottomNav']);
    }

    public function testConfigFallsBackToDefaultVersionWhenMissingInRow(): void
    {
        $this->repo->seed(HomeConfigService::CONFIG_KEY, array(
            'current_stage' => 'promotion',
            'modules'       => array(array('type' => 'hero', 'visible' => true, 'sortOrder' => 1, 'data' => array())),
            'bottom_nav'    => array(array('key' => 'home', 'label' => array('zh' => '首页'), 'icon' => 'home', 'visible' => true)),
        ));

        $this->assertSame('1', $this->service()->config('zh')['version']);
        $this->assertSame('promotion', $this->service()->config('zh')['stage']);
    }

    public function testConfigFallsBackToDefaultModulesWhenRowModulesEmpty(): void
    {
        $this->repo->seed(HomeConfigService::CONFIG_KEY, array(
            'version'       => '9',
            'current_stage' => 'recruitment',
            'modules'       => array(),
            'bottom_nav'    => array(),
        ));

        $config = $this->service()->config('zh');

        // 行存在但 modules/bottom_nav 为空 → 按基础配置兜底（AC#3），version/stage 仍用存储值。
        $this->assertSame('9', $config['version']);
        $this->assertSame(DefaultHomeConfig::modules(), $config['modules']);
        $this->assertSame(DefaultHomeConfig::bottomNav(), $config['bottomNav']);
    }

    // ---- module() · 单模块读取 ----

    public function testModuleReturnsRequestedModuleFromDefault(): void
    {
        $module = $this->service()->module('hero', 'zh');

        $this->assertSame('hero', $module['type']);
        $this->assertArrayHasKey('data', $module);
        $this->assertArrayHasKey('visible', $module);
        $this->assertArrayHasKey('sortOrder', $module);
    }

    public function testModuleRejectsUnknownType(): void
    {
        $this->assertThrowsWithCode(Code::NOT_FOUND, function (): void {
            $this->service()->module('nope', 'zh');
        });
    }

    public function testModuleRejectsValidTypeAbsentFromConfig(): void
    {
        // 行存在且仅含 hero → 请求 guests（合法类型但配置中不存在）应 404。
        $this->repo->seed(HomeConfigService::CONFIG_KEY, array(
            'version'       => '3',
            'current_stage' => 'recruitment',
            'modules'       => array(array('type' => 'hero', 'visible' => true, 'sortOrder' => 1, 'data' => array())),
            'bottom_nav'    => array(array('key' => 'home', 'label' => array('zh' => '首页'), 'icon' => 'home', 'visible' => true)),
        ));

        $this->assertThrowsWithCode(Code::NOT_FOUND, function (): void {
            $this->service()->module('guests', 'zh');
        });
    }

    public function testModuleCarriesOverridesWhenPresent(): void
    {
        // 基础配置 ticketNotify 带 overrides.promotion.visible=false（§3.2.3）。
        $module = $this->service()->module('ticketNotify', 'zh');

        $this->assertArrayHasKey('overrides', $module);
        $this->assertFalse($module['overrides']['promotion']['visible']);
    }

    // ---- save() · 保存配置并刷新 version（AC「保存模块配置与阶段覆盖并刷新 version」）----

    public function testSavePersistsAndRefreshesVersion(): void
    {
        $saved = $this->serviceWithVersion('2026.07-1')->save($this->validInput(), 'zh');

        $this->assertSame('2026.07-1', $saved['version']);
        $this->assertSame('sprint', $saved['stage']);
        $this->assertSame('zh', $saved['lang']);
        $this->assertCount(1, $saved['modules']);
        $this->assertSame('hero', $saved['modules'][0]['type']);
        $this->assertCount(1, $saved['bottomNav']);
    }

    public function testSaveThenConfigReadsBackPersistedData(): void
    {
        $this->serviceWithVersion('v-roundtrip')->save($this->validInput(), 'zh');

        // 保存后 GET 读取应拿到刚保存的内容（读写一致）。
        $config = $this->service()->config('en');

        $this->assertSame('v-roundtrip', $config['version']);
        $this->assertSame('sprint', $config['stage']);
        $this->assertSame('hero', $config['modules'][0]['type']);
        // 多语言不降维：即便请求 en，仍保留 {zh,en} 对象。
        $this->assertIsArray($config['modules'][0]['data']['title']);
        $this->assertArrayHasKey('en', $config['modules'][0]['data']['title']);
    }

    public function testSavePreservesValidOverrides(): void
    {
        $input = $this->validInput();
        $input['modules'][0]['overrides'] = array(
            'promotion' => array('visible' => false),
            'sprint'    => array('data' => array('title' => array('zh' => '冲刺标题', 'en' => 'Sprint'))),
        );

        $saved = $this->serviceWithVersion('v1')->save($input, 'zh');

        $this->assertArrayHasKey('overrides', $saved['modules'][0]);
        $this->assertFalse($saved['modules'][0]['overrides']['promotion']['visible']);
        $this->assertSame('冲刺标题', $saved['modules'][0]['overrides']['sprint']['data']['title']['zh']);
    }

    // ---- save() · 校验必填 ----

    public function testSaveRejectsMissingModules(): void
    {
        $input = $this->validInput();
        unset($input['modules']);

        $this->assertThrowsWithCode(Code::BAD_REQUEST, fn () => $this->service()->save($input, 'zh'));
    }

    public function testSaveRejectsEmptyModules(): void
    {
        $input = $this->validInput();
        $input['modules'] = array();

        $this->assertThrowsWithCode(Code::BAD_REQUEST, fn () => $this->service()->save($input, 'zh'));
    }

    public function testSaveRejectsEmptyBottomNav(): void
    {
        $input = $this->validInput();
        $input['bottomNav'] = array();

        $this->assertThrowsWithCode(Code::BAD_REQUEST, fn () => $this->service()->save($input, 'zh'));
    }

    public function testSaveRejectsModuleMissingData(): void
    {
        $input = $this->validInput();
        unset($input['modules'][0]['data']);

        $this->assertThrowsWithCode(Code::BAD_REQUEST, fn () => $this->service()->save($input, 'zh'));
    }

    public function testSaveRejectsModuleMissingVisible(): void
    {
        $input = $this->validInput();
        unset($input['modules'][0]['visible']);

        $this->assertThrowsWithCode(Code::BAD_REQUEST, fn () => $this->service()->save($input, 'zh'));
    }

    public function testSaveRejectsBottomNavMissingLabel(): void
    {
        $input = $this->validInput();
        unset($input['bottomNav'][0]['label']);

        $this->assertThrowsWithCode(Code::BAD_REQUEST, fn () => $this->service()->save($input, 'zh'));
    }

    // ---- save() · 校验类型 / 枚举 ----

    public function testSaveRejectsInvalidStage(): void
    {
        $input = $this->validInput();
        $input['stage'] = 'bogus';

        $this->assertThrowsWithCode(Code::BAD_REQUEST, fn () => $this->service()->save($input, 'zh'));
    }

    public function testSaveRejectsUnknownModuleType(): void
    {
        $input = $this->validInput();
        $input['modules'][0]['type'] = 'nope';

        $this->assertThrowsWithCode(Code::BAD_REQUEST, fn () => $this->service()->save($input, 'zh'));
    }

    public function testSaveRejectsDuplicateModuleType(): void
    {
        $input = $this->validInput();
        $input['modules'][] = $input['modules'][0]; // 再来一个 hero

        $this->assertThrowsWithCode(Code::BAD_REQUEST, fn () => $this->service()->save($input, 'zh'));
    }

    public function testSaveRejectsNonIntSortOrder(): void
    {
        $input = $this->validInput();
        $input['modules'][0]['sortOrder'] = '1'; // 字符串而非 int

        $this->assertThrowsWithCode(Code::BAD_REQUEST, fn () => $this->service()->save($input, 'zh'));
    }

    public function testSaveRejectsBottomNavInvalidKey(): void
    {
        $input = $this->validInput();
        $input['bottomNav'][0]['key'] = 'profile'; // 非 home/schedule/exhibitor/mine

        $this->assertThrowsWithCode(Code::BAD_REQUEST, fn () => $this->service()->save($input, 'zh'));
    }

    public function testSaveRejectsInvalidOverrideStageKey(): void
    {
        $input = $this->validInput();
        $input['modules'][0]['overrides'] = array('bogus' => array('visible' => false));

        $this->assertThrowsWithCode(Code::BAD_REQUEST, fn () => $this->service()->save($input, 'zh'));
    }

    // ---- save() · 校验多语言结构 ----

    public function testSaveRejectsMalformedTopLevelLangText(): void
    {
        $input = $this->validInput();
        $input['modules'][0]['data']['title'] = '纯字符串非 {zh,en}';

        $this->assertThrowsWithCode(Code::BAD_REQUEST, fn () => $this->service()->save($input, 'zh'));
    }

    public function testSaveRejectsLangTextMissingZh(): void
    {
        $input = $this->validInput();
        $input['modules'][0]['data']['title'] = array('en' => 'only english');

        $this->assertThrowsWithCode(Code::BAD_REQUEST, fn () => $this->service()->save($input, 'zh'));
    }

    public function testSaveRejectsMalformedNestedListItemLangText(): void
    {
        // quickNav.items[].label 是嵌套 LangText，递归校验应命中。
        $input = $this->validInput();
        $input['modules'][] = array(
            'type'      => 'quickNav',
            'visible'   => true,
            'sortOrder' => 2,
            'data'      => array(
                'items' => array(
                    array('id' => 'qn1', 'icon' => 'ticket', 'label' => '门票', 'link' => '/x', 'sortOrder' => 1, 'visible' => true),
                ),
            ),
        );

        $this->assertThrowsWithCode(Code::BAD_REQUEST, fn () => $this->service()->save($input, 'zh'));
    }

    public function testSaveAcceptsNullOptionalLangText(): void
    {
        // 可选多语言字段为 null 应被跳过（不报错）。
        $input = $this->validInput();
        $input['modules'][0]['data']['subtitle'] = null;

        $saved = $this->serviceWithVersion('v-null')->save($input, 'zh');

        $this->assertSame('v-null', $saved['version']);
    }

    public function testSaveRejectsMalformedOverrideDataLangText(): void
    {
        $input = $this->validInput();
        $input['modules'][0]['overrides'] = array(
            'sprint' => array('data' => array('title' => array('en' => 'no zh'))),
        );

        $this->assertThrowsWithCode(Code::BAD_REQUEST, fn () => $this->service()->save($input, 'zh'));
    }

    /**
     * @param array<int, array<string, mixed>> $modules
     * @return array<string, mixed>
     */
    private function moduleOfType(array $modules, string $type): array
    {
        foreach ($modules as $module) {
            if (($module['type'] ?? null) === $type) {
                return $module;
            }
        }

        $this->fail("配置中缺少模块: {$type}");
    }

    /** 断言闭包抛出携带指定错误码的 BizException。 */
    private function assertThrowsWithCode(int $expectedCode, callable $fn): void
    {
        try {
            $fn();
        } catch (BizException $e) {
            $this->assertSame($expectedCode, $e->getCode());

            return;
        }

        $this->fail("期望抛出 BizException(code={$expectedCode})，但未抛出");
    }
}
