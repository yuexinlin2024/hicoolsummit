<?php

declare(strict_types=1);

namespace App\Common\Adapter\Mock;

use App\Common\Adapter\AbstractMockAdapter;
use App\Common\Adapter\AdapterResult;
use App\Common\Adapter\Contract\DocParseAdapter;
use App\Common\Adapter\FeatureFlags;

/**
 * AI 文档解析 Mock：返回示例初稿（人工校对态），AI 服务未接入时不阻塞导入主链路。
 *
 * 示例数据 1:1 对齐前端 ai-import.html / activity.mock.ts 的 4 位嘉宾 + 5 条议程，覆盖联系方式边界：
 *   陈刚 手机+邮箱全有 / 张伟 仅邮箱 / 李明 手机邮箱皆无 / 王芳 仅手机
 *   → 演示「识别到手机或邮箱 → 确认导入后建嘉宾账号并关联」的有 / 无两态（李明无、其余有）。
 */
final class MockDocParseAdapter extends AbstractMockAdapter implements DocParseAdapter
{
    protected function key(): string
    {
        return FeatureFlags::DOC_PARSE;
    }

    public function parse(string $fileName): AdapterResult
    {
        return $this->run('parse', static fn (): AdapterResult => AdapterResult::degraded(
            'AI 文档解析未接入，返回示例初稿（人工校对态）',
            array(
                'speakers' => array(
                    array(
                        'key'   => 'is_1',
                        'name'  => '陈刚',
                        'org'   => 'AI 研究院 · 院长',
                        'phone' => '13800138000',
                        'email' => 'chengang@example.com',
                        'bio'   => '国内知名人工智能研究机构负责人，推动多项国家级AI重大项目。',
                    ),
                    array(
                        'key'   => 'is_2',
                        'name'  => '张伟',
                        'org'   => '清华大学 · 教授',
                        'phone' => '',
                        'email' => 'zhangwei@example.com',
                        'bio'   => '长期从事自然语言处理与大模型研究，发表顶会论文200余篇。',
                    ),
                    array(
                        'key'   => 'is_3',
                        'name'  => '李明',
                        'org'   => '北大医学院 · 博士',
                        'phone' => '',
                        'email' => '',
                        'bio'   => '聚焦AI技术在医疗、制造等垂直领域的落地案例与规模化路径。',
                    ),
                    array(
                        'key'   => 'is_4',
                        'name'  => '王芳',
                        'org'   => '某互联网大厂 · CTO',
                        'phone' => '13900139000',
                        'email' => '',
                        'bio'   => '技术管理专家，在大模型微调和边缘计算方向有独特视角。',
                    ),
                ),
                'agendas' => array(
                    array('key' => 'ia_1', 'time' => '09:00 - 09:20', 'categoryId' => '', 'title' => '开幕致辞', 'speakerText' => '陈刚 · AI研究院院长'),
                    array('key' => 'ia_2', 'time' => '09:20 - 09:50', 'categoryId' => '', 'title' => '主旨演讲：大模型的下一步', 'speakerText' => '张伟 · 清华大学教授'),
                    array('key' => 'ia_3', 'time' => '09:50 - 10:10', 'categoryId' => '', 'title' => 'AI 赋能产业的中国实践', 'speakerText' => '李明 · 北大医学院博士'),
                    array('key' => 'ia_4', 'time' => '10:10 - 10:30', 'categoryId' => '', 'title' => '圆桌对话：AGI 的机遇与挑战', 'speakerText' => '王芳 / 陈刚 / 张伟 / 李明'),
                    array('key' => 'ia_5', 'time' => '10:30', 'categoryId' => '', 'title' => '活动结束 · 自由交流', 'speakerText' => '全体嘉宾'),
                ),
            )
        ));
    }
}
