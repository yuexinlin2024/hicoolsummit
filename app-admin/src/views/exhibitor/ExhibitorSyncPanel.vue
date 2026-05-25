<script setup lang="ts">
/**
 * 老展商一键同步与同步日志面板（US-090）。
 *  - AC1：一键同步经适配层映射 source_exhibitor_id 为后台标准字段，处理空值 / 图片 / 多语言 / 状态转换
 *         （归一与 upsert 语义在 api/exhibitor.ts 的 mapLegacyItem / runSync，镜像后端 ExhibitorSyncMapper）；
 *  - AC2：记录同步日志与结果提示；同步失败（单条异常）不影响前台已有数据（计入失败计数、不中断其余）。
 * 一键同步走 exhibitor.sync 权限闸；同步前命令式确认；同步成功后刷新日志列表 + 版本（emit saved）。
 */
import { computed, h, ref } from 'vue'
import { NButton, NIcon, NTag, NText, type DataTableColumns } from 'naive-ui'
import RefreshIcon from '~icons/ri/refresh-line'
import { useI18n } from 'vue-i18n'
import { ContentSkeleton, DataTable, ErrorState } from '@/components'
import { useConfirm } from '@/composables/useConfirm'
import { naive } from '@/utils/naive'
import { useAuthStore } from '@/stores/auth'
import { getExhibitorSyncLogs, syncExhibitors } from '@/api/exhibitor'
import type { ExhibitorSyncLog } from '@/types'
import { syncStatusTagType } from './exhibitorDict'

const emit = defineEmits<{
  (e: 'saved', version: string): void
}>()

const { t } = useI18n()
const authStore = useAuthStore()
const confirm = useConfirm()
const canSync = (): boolean => authStore.canAction('exhibitor.sync')

const loading = ref(true)
const error = ref(false)
const syncing = ref(false)
const logs = ref<ExhibitorSyncLog[]>([])

const tableData = computed(() => logs.value as unknown as Record<string, unknown>[])

async function load(): Promise<void> {
  loading.value = true
  error.value = false
  try {
    logs.value = await getExhibitorSyncLogs()
  } catch {
    error.value = true
  } finally {
    loading.value = false
  }
}

/** 同步结果摘要 → 用户提示（成功 message / 降级 warning / 失败 error）。 */
function notifyResult(log: ExhibitorSyncLog): void {
  if (log.status === 'failed') {
    naive.message?.error(log.message || t('exhibitor.sync.failedMsg'))
  } else if (log.status === 'degraded') {
    naive.message?.warning(log.message || t('exhibitor.sync.degraded'))
  } else {
    naive.message?.success(log.message || t('exhibitor.sync.done'))
  }
}

async function onSync(): Promise<void> {
  if (!canSync()) {
    naive.message?.error(t('exhibitor.sync.noPerm'))
    return
  }
  const ok = await confirm({
    title: t('exhibitor.sync.confirmTitle'),
    content: t('exhibitor.sync.confirmContent'),
    positiveText: t('exhibitor.sync.confirmOk'),
  })
  if (!ok) return
  syncing.value = true
  try {
    const log = await syncExhibitors()
    notifyResult(log)
    // 同步可能 upsert 展商主体并落新日志，刷新列表与版本。
    await load()
    emit('saved', '')
  } catch {
    // 调用异常已由请求层统一提示。
  } finally {
    syncing.value = false
  }
}

// 在 setup 阶段直接拉取（NTabs animated 下惰性激活面板的 onMounted 钩子不稳定）。
void load()

/** 同步时间格式化（ISO → 本地化可读串）。 */
function formatTime(iso: string): string {
  if (!iso) return '—'
  const date = new Date(iso)
  return Number.isNaN(date.getTime()) ? iso : date.toLocaleString()
}

const columns = computed<DataTableColumns<Record<string, unknown>>>(() => [
  {
    title: t('exhibitor.sync.time'),
    key: 'createdAt',
    width: 180,
    render: (row) => formatTime((row as unknown as ExhibitorSyncLog).createdAt),
  },
  {
    title: t('exhibitor.sync.status'),
    key: 'status',
    width: 96,
    render: (row) => {
      const status = (row as unknown as ExhibitorSyncLog).status
      return h(NTag, { size: 'small', type: syncStatusTagType(status), bordered: false }, () =>
        t(`exhibitor.syncStatus.${status}`),
      )
    },
  },
  {
    title: t('exhibitor.sync.total'),
    key: 'totalCount',
    width: 80,
    render: (row) => (row as unknown as ExhibitorSyncLog).totalCount,
  },
  {
    title: t('exhibitor.sync.created'),
    key: 'createdCount',
    width: 80,
    render: (row) => (row as unknown as ExhibitorSyncLog).createdCount,
  },
  {
    title: t('exhibitor.sync.updated'),
    key: 'updatedCount',
    width: 80,
    render: (row) => (row as unknown as ExhibitorSyncLog).updatedCount,
  },
  {
    title: t('exhibitor.sync.skipped'),
    key: 'skippedCount',
    width: 80,
    render: (row) => (row as unknown as ExhibitorSyncLog).skippedCount,
  },
  {
    title: t('exhibitor.sync.failed'),
    key: 'failedCount',
    width: 80,
    render: (row) => {
      const failed = (row as unknown as ExhibitorSyncLog).failedCount
      return failed > 0
        ? h(NText, { type: 'error' }, () => failed)
        : failed
    },
  },
  {
    title: t('exhibitor.sync.message'),
    key: 'message',
    minWidth: 220,
    render: (row) => (row as unknown as ExhibitorSyncLog).message || '—',
  },
])
</script>

<template>
  <ContentSkeleton :loading="loading" :rows="6">
    <ErrorState v-if="error" @retry="load" />
    <div v-else class="exhibitor-sync">
      <div class="exhibitor-sync__bar">
        <p class="exhibitor-sync__hint">{{ t('exhibitor.sync.hint') }}</p>
        <NButton
          type="primary"
          :loading="syncing"
          :disabled="!canSync()"
          @click="onSync"
        >
          <template #icon>
            <NIcon :component="RefreshIcon" />
          </template>
          {{ t('exhibitor.sync.action') }}
        </NButton>
      </div>

      <DataTable :columns="columns" :data="tableData" :remote="false" row-key-field="id" />
    </div>
  </ContentSkeleton>
</template>

<style scoped>
.exhibitor-sync {
  display: flex;
  flex-direction: column;
  gap: var(--space-4);
}

.exhibitor-sync__bar {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: var(--space-4);
}

.exhibitor-sync__hint {
  margin: 0;
  flex: 1;
  color: var(--text-secondary);
  font-size: 13px;
  line-height: 1.6;
}
</style>
