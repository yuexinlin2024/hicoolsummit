<script setup lang="ts">
/**
 * 列表表格：包 NDataTable，统一分页/排序/筛选/loading/空态（§8.2 交互一致）。
 * 行类型用 Record<string, unknown>，列定义由父组件按域传入 DataTableColumns。
 * 排序/筛选默认 remote（由父组件请求后端），通过 @update:sorter / @update:filters 上抛。
 */
import { computed } from 'vue'
import { NDataTable, type DataTableColumns, type PaginationProps } from 'naive-ui'
import EmptyState from './EmptyState.vue'

type Row = Record<string, unknown>

const props = withDefaults(
  defineProps<{
    columns: DataTableColumns<Row>
    data: Row[]
    loading?: boolean
    /** 总条数（remote 分页） */
    itemCount?: number
    page?: number
    pageSize?: number
    pageSizes?: number[]
    /** 是否远端排序/筛选/分页（默认 true） */
    remote?: boolean
    /** 行 key 取值字段名 */
    rowKeyField?: string
    /** 是否展示分页器 */
    showPagination?: boolean
  }>(),
  {
    loading: false,
    itemCount: 0,
    page: 1,
    pageSize: 10,
    pageSizes: () => [10, 20, 50],
    remote: true,
    rowKeyField: 'id',
    showPagination: true,
  },
)

const emit = defineEmits<{
  (e: 'update:page', page: number): void
  (e: 'update:pageSize', pageSize: number): void
  (e: 'update:sorter', sorter: unknown): void
  (e: 'update:filters', filters: unknown): void
}>()

const pagination = computed<PaginationProps | false>(() => {
  if (!props.showPagination) return false
  return {
    page: props.page,
    pageSize: props.pageSize,
    itemCount: props.itemCount,
    pageSizes: props.pageSizes,
    showSizePicker: true,
    showQuickJumper: true,
    prefix: ({ itemCount }) => `共 ${itemCount ?? 0} 条`,
  }
})

function rowKey(row: Row): string | number {
  const value = row[props.rowKeyField]
  return typeof value === 'number' || typeof value === 'string' ? value : JSON.stringify(value)
}
</script>

<template>
  <div class="data-table">
    <NDataTable
      :columns="columns"
      :data="data"
      :loading="loading"
      :remote="remote"
      :pagination="pagination"
      :row-key="rowKey"
      :bordered="false"
      @update:page="(value: number) => emit('update:page', value)"
      @update:page-size="(value: number) => emit('update:pageSize', value)"
      @update:sorter="(value: unknown) => emit('update:sorter', value)"
      @update:filters="(value: unknown) => emit('update:filters', value)"
    >
      <template #empty>
        <EmptyState />
      </template>
    </NDataTable>
  </div>
</template>

<style scoped>
.data-table {
  background: var(--surface);
  border-radius: var(--radius-md);
  padding: var(--space-4);
  box-shadow: var(--shadow-elev-1);
}
</style>
