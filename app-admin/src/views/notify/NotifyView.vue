<script setup lang="ts">
/**
 * 通知推送管理（US-097）。页头展示当前配置版本号；下方为通知推送管理面板：
 * 配置并发送站内通知与系统推送（Push / 微信订阅消息 / 短信），按类型 / 标题 / 内容 / 跳转 /
 * 目标页 / 发送时间 / 发送对象 / 是否已发送维护。面板保存 / 发送成功后刷新版本展示。
 */
import { onMounted, ref } from 'vue'
import { NCard, NSpace, NTag } from 'naive-ui'
import { useI18n } from 'vue-i18n'
import { getNotifyMeta } from '@/api/notify'
import NotifyPushPanel from './NotifyPushPanel.vue'

const { t } = useI18n()

const version = ref('')

async function loadMeta(): Promise<void> {
  try {
    const meta = await getNotifyMeta()
    version.value = meta.version
  } catch {
    // 静默：页头版本展示非关键路径，面板自身有错误态
  }
}

function onSaved(newVersion: string): void {
  // 写操作不直接回传版本（save/send 返 {id}/发送结果）→ 交 loadMeta 异步刷新。
  if (newVersion) version.value = newVersion
  void loadMeta()
}

onMounted(loadMeta)
</script>

<template>
  <NSpace vertical :size="16">
    <NCard>
      <NSpace align="center" :size="12">
        <h2 class="notify__title">{{ t('notify.pageTitle') }}</h2>
        <NTag :bordered="false" round size="small">
          {{ t('notify.version', { version: version || '—' }) }}
        </NTag>
      </NSpace>
      <p class="notify__desc">{{ t('notify.pageDesc') }}</p>
    </NCard>

    <NCard>
      <NotifyPushPanel @saved="onSaved" />
    </NCard>
  </NSpace>
</template>

<style scoped>
.notify__title {
  margin: 0;
  font-size: 18px;
  color: var(--text-title);
}

.notify__desc {
  margin: var(--space-3) 0 0;
  color: var(--text-secondary);
  font-size: 13px;
}
</style>
