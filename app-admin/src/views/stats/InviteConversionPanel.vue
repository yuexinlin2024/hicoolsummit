<script setup lang="ts">
/**
 * 邀请转化面板（US-099 AC#1）。
 * 邀请总量 + 各状态计数（未访问 / 已访问 / 已注册成功）+ 转化率（registered/total）。
 * 镜像 OperationStatsService::inviteConversion（口径与 US-110 全量邀请记录一致）。
 */
import { computed, ref } from 'vue'
import { NGi, NGrid, NProgress, NStatistic } from 'naive-ui'
import { useI18n } from 'vue-i18n'
import { ContentSkeleton, ErrorState } from '@/components'
import { getInviteConversion } from '@/api/stats'
import type { InviteConversion } from '@/types'

const { t } = useI18n()

const loading = ref(true)
const error = ref(false)
const data = ref<InviteConversion | null>(null)

/** 转化率百分比（0-100，保留 2 位小数）。 */
const ratePercent = computed(() => {
  const rate = data.value?.conversionRate ?? 0
  return Math.round(rate * 10000) / 100
})

const cards = computed<{ label: string; value: string }[]>(() => {
  const d = data.value
  return [
    { label: t('stats.invite.total'), value: (d?.total ?? 0).toLocaleString() },
    { label: t('stats.invite.notVisited'), value: (d?.notVisited ?? 0).toLocaleString() },
    { label: t('stats.invite.visited'), value: (d?.visited ?? 0).toLocaleString() },
    { label: t('stats.invite.registered'), value: (d?.registered ?? 0).toLocaleString() },
  ]
})

async function load(): Promise<void> {
  loading.value = true
  error.value = false
  try {
    data.value = await getInviteConversion()
  } catch {
    error.value = true
  } finally {
    loading.value = false
  }
}

// NTabs 等惰性容器下 onMounted 不稳→setup 内直接拉取。
void load()
</script>

<template>
  <ContentSkeleton :loading="loading" :rows="3">
    <ErrorState v-if="error" @retry="load" />
    <div v-else class="invite-conversion">
      <NGrid cols="2 s:4" :x-gap="16" :y-gap="16" responsive="screen">
        <NGi v-for="card in cards" :key="card.label">
          <div class="invite-conversion__stat">
            <NStatistic :label="card.label" :value="card.value" />
          </div>
        </NGi>
      </NGrid>

      <div class="invite-conversion__rate">
        <span class="invite-conversion__rate-label">{{ t('stats.invite.conversionRate') }}</span>
        <NProgress
          type="line"
          :percentage="ratePercent"
          :height="14"
          :border-radius="8"
          indicator-placement="inside"
        />
      </div>
    </div>
  </ContentSkeleton>
</template>

<style scoped>
.invite-conversion {
  display: flex;
  flex-direction: column;
  gap: var(--space-5);
}

.invite-conversion__stat {
  background: var(--surface);
  border-radius: var(--radius-md);
  padding: var(--space-4);
  box-shadow: var(--shadow-elev-1);
}

.invite-conversion__rate {
  display: flex;
  flex-direction: column;
  gap: var(--space-2);
}

.invite-conversion__rate-label {
  font-size: 13px;
  color: var(--text-secondary);
}
</style>
