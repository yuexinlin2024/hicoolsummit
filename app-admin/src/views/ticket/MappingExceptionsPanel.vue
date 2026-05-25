<script setup lang="ts">
/**
 * 异常映射记录面板（US-087 AC2，只读）：展示第三方票务同步 / 购票回调时供应商映射失败的记录。
 * 列表用 DataTable（无分页、本地数据），含 loading / 空态 / 错误态；状态用 NTag 区分已处理 / 待处理。
 * 只读视图：运营据此排查票种 supplierTicketCode 配置（在票种配置面板修复）。
 */
import { computed, h, ref } from 'vue'
import { NTag, type DataTableColumns } from 'naive-ui'
import { useI18n } from 'vue-i18n'
import { ContentSkeleton, DataTable, ErrorState } from '@/components'
import { pickText } from '@/utils/lang'
import { getMappingExceptions } from '@/api/ticket'
import type { Locale } from '@/i18n'
import type { TicketMappingException } from '@/types'

const { t, locale } = useI18n()

const loading = ref(true)
const error = ref(false)
const items = ref<TicketMappingException[]>([])

const tableData = computed(() => items.value as unknown as Record<string, unknown>[])

async function load(): Promise<void> {
  loading.value = true
  error.value = false
  try {
    items.value = await getMappingExceptions()
  } catch {
    error.value = true
  } finally {
    loading.value = false
  }
}

// 在 setup 阶段直接拉取（NTabs animated 下惰性激活面板的 onMounted 钩子不稳定）。
void load()

const columns = computed<DataTableColumns<Record<string, unknown>>>(() => {
  const lang = locale.value as Locale
  return [
    {
      title: t('ticket.exceptions.ticketName'),
      key: 'ticketName',
      render: (row) => pickText((row as unknown as TicketMappingException).ticketName, lang),
    },
    {
      title: t('ticket.exceptions.supplierCode'),
      key: 'supplierTicketCode',
      width: 150,
      render: (row) => {
        const code = (row as unknown as TicketMappingException).supplierTicketCode
        return code
          ? code
          : h(NTag, { size: 'small', type: 'warning', bordered: false }, () =>
              t('ticket.exceptions.missing'),
            )
      },
    },
    {
      title: t('ticket.exceptions.reason'),
      key: 'reason',
      render: (row) => pickText((row as unknown as TicketMappingException).reason, lang),
    },
    {
      title: t('ticket.exceptions.occurredAt'),
      key: 'occurredAt',
      width: 160,
      render: (row) => (row as unknown as TicketMappingException).occurredAt,
    },
    {
      title: t('ticket.exceptions.status'),
      key: 'status',
      width: 110,
      render: (row) => {
        const resolved = (row as unknown as TicketMappingException).resolved
        return h(
          NTag,
          { size: 'small', type: resolved ? 'success' : 'error', bordered: false },
          () => (resolved ? t('ticket.exceptions.resolved') : t('ticket.exceptions.pending')),
        )
      },
    },
  ]
})
</script>

<template>
  <ContentSkeleton :loading="loading" :rows="5">
    <ErrorState v-if="error" @retry="load" />
    <div v-else class="ticket-exceptions">
      <span class="ticket-exceptions__hint">{{ t('ticket.exceptions.hint') }}</span>
      <DataTable
        :columns="columns"
        :data="tableData"
        :remote="false"
        :show-pagination="false"
        row-key-field="id"
      />
    </div>
  </ContentSkeleton>
</template>

<style scoped>
.ticket-exceptions {
  display: flex;
  flex-direction: column;
  gap: var(--space-4);
}

.ticket-exceptions__hint {
  color: var(--text-secondary);
  font-size: 13px;
}
</style>
