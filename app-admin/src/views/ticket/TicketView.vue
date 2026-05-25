<script setup lang="ts">
/**
 * 票种配置（US-087）。一组 NTabs 容纳两个面板：
 *  - 票种配置：名称 / 编码 / 供应商内部标识 / 说明 / 权益 / 票面主题色 / 默认角色映射 / 启用开关（AC1）；
 *  - 异常映射记录：第三方映射失败记录只读视图（AC2）。
 * 页头展示当前配置版本号；票种保存成功后刷新版本展示（保存刷新 version 控前台缓存失效）。
 */
import { onMounted, ref } from 'vue'
import { NCard, NSpace, NTabPane, NTabs, NTag } from 'naive-ui'
import { useI18n } from 'vue-i18n'
import { getTicketMeta } from '@/api/ticket'
import TicketTypesPanel from './TicketTypesPanel.vue'
import MappingExceptionsPanel from './MappingExceptionsPanel.vue'

type TicketTab = 'types' | 'exceptions'

const { t } = useI18n()

const version = ref('')
const activeTab = ref<TicketTab>('types')

async function loadMeta(): Promise<void> {
  try {
    const meta = await getTicketMeta()
    version.value = meta.version
  } catch {
    // 静默：页头版本展示非关键路径，各面板自身有错误态
  }
}

function onSaved(newVersion: string): void {
  version.value = newVersion
  void loadMeta()
}

onMounted(loadMeta)
</script>

<template>
  <NSpace vertical :size="16">
    <NCard>
      <NSpace align="center" :size="12">
        <h2 class="ticket__title">{{ t('ticket.pageTitle') }}</h2>
        <NTag :bordered="false" round size="small">
          {{ t('ticket.version', { version: version || '—' }) }}
        </NTag>
      </NSpace>
      <p class="ticket__desc">{{ t('ticket.pageDesc') }}</p>
    </NCard>

    <NCard>
      <NTabs v-model:value="activeTab" type="line" animated>
        <NTabPane name="types" :tab="t('ticket.tab.types')">
          <TicketTypesPanel @saved="onSaved" />
        </NTabPane>
        <NTabPane name="exceptions" :tab="t('ticket.tab.exceptions')">
          <MappingExceptionsPanel />
        </NTabPane>
      </NTabs>
    </NCard>
  </NSpace>
</template>

<style scoped>
.ticket__title {
  margin: 0;
  font-size: 18px;
  color: var(--text-title);
}

.ticket__desc {
  margin: var(--space-3) 0 0;
  color: var(--text-secondary);
  font-size: 13px;
}
</style>
