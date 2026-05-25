<script setup lang="ts">
/**
 * 商务连接管理（US-093）。一组 NTabs 容纳商务连接域各管理面板：
 *  - 交流意向处理池（AC#1/#2）：按 目标 / 类型 / 提交人 / 公司 / 状态 / 跟进人 / 时间筛选；
 *    详情含原始表单 + 处理状态流转（转达 / 完成 / 关闭，关闭必填原因）+ 分配跟进人。
 *  - 联系能力统一配置（AC#3）：按用户配置 是否公开邮箱 / 允许留言 / 允许展示名片 / 身份标签 /
 *    所属主体 / 关联活动展商，写入名片（hc_audience_card）。
 *  - 名片交换申请管理（US-094）：查看交换申请并同意 / 拒绝；同意自动生成长期联系方式查看授权，
 *    已同意历史授权可手动撤销（嘉宾关闭名片不自动撤销）。
 * 页头展示当前配置版本号；面板写操作完成后 emit saved → 刷新版本展示（控前台缓存失效）。
 */
import { onMounted, ref } from 'vue'
import { NCard, NSpace, NTabPane, NTabs, NTag } from 'naive-ui'
import { useI18n } from 'vue-i18n'
import { getSocialMeta } from '@/api/social'
import SocialIntentionsPanel from './SocialIntentionsPanel.vue'
import SocialContactConfigPanel from './SocialContactConfigPanel.vue'
import SocialCardExchangePanel from './SocialCardExchangePanel.vue'

type SocialTab = 'intentions' | 'cardExchange' | 'contactConfig'

const { t } = useI18n()

const version = ref('')
const activeTab = ref<SocialTab>('intentions')

async function loadMeta(): Promise<void> {
  try {
    const meta = await getSocialMeta()
    version.value = meta.version
  } catch {
    // 静默：页头版本展示非关键路径，各面板自身有错误态
  }
}

/** 面板写操作（处理 / 分配 / 配置保存）完成后刷新版本（写均不直接回传版本号）。 */
function onSaved(): void {
  void loadMeta()
}

onMounted(loadMeta)
</script>

<template>
  <NSpace vertical :size="16">
    <NCard>
      <NSpace align="center" :size="12">
        <h2 class="social__title">{{ t('social.pageTitle') }}</h2>
        <NTag :bordered="false" round size="small">
          {{ t('social.version', { version: version || '—' }) }}
        </NTag>
      </NSpace>
      <p class="social__desc">{{ t('social.pageDesc') }}</p>
    </NCard>

    <NCard>
      <NTabs v-model:value="activeTab" type="line" animated>
        <NTabPane name="intentions" :tab="t('social.tab.intentions')">
          <SocialIntentionsPanel @saved="onSaved" />
        </NTabPane>
        <NTabPane name="cardExchange" :tab="t('social.tab.cardExchange')">
          <SocialCardExchangePanel @saved="onSaved" />
        </NTabPane>
        <NTabPane name="contactConfig" :tab="t('social.tab.contactConfig')">
          <SocialContactConfigPanel @saved="onSaved" />
        </NTabPane>
      </NTabs>
    </NCard>
  </NSpace>
</template>

<style scoped>
.social__title {
  margin: 0;
  font-size: 18px;
  color: var(--text-title);
}

.social__desc {
  margin: var(--space-3) 0 0;
  color: var(--text-secondary);
  font-size: 13px;
}
</style>
