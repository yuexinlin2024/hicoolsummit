<!--
  HICOOL 2026 · LegalContent —— 法律协议正文渲染（US-021）
  接收结构化章节（LegalSection[]，{zh,en}），按当前语言 pickText 渲染为 标题 + 段落。
  注册协议 / 隐私政策两页共用本组件（1:1 还原 terms.html / privacy.html 的内容区）。
  样式只引 token、无裸值；段落行高走 $lh-body 保证长文可读。
-->
<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { pickText } from '@/utils/lang'
import type { LegalSection } from '@/data/legal'
import type { Lang } from '@/types'

interface Props {
  sections: LegalSection[]
}
const props = defineProps<Props>()

const { locale } = useI18n()
const lang = computed<Lang>(() => (locale.value === 'en' ? 'en' : 'zh'))

const resolved = computed(() =>
  props.sections.map((section) => ({
    heading: pickText(section.heading, lang.value),
    paragraphs: section.paragraphs.map((p) => pickText(p, lang.value)),
  })),
)
</script>

<template>
  <view class="legal">
    <view v-for="(section, si) in resolved" :key="si" class="legal__section">
      <text class="legal__heading">{{ section.heading }}</text>
      <text v-for="(para, pi) in section.paragraphs" :key="pi" class="legal__para">{{ para }}</text>
    </view>
  </view>
</template>

<style lang="scss" scoped>
.legal {
  padding: $space-5 $space-4 $space-10;

  &__section {
    margin-bottom: $space-4;

    &:last-child {
      margin-bottom: 0;
    }
  }

  &__heading {
    display: block;
    margin-bottom: $space-2;
    @include text($fs-h3, $lh-h3, $fw-bold, $color-text-title);
  }

  &__para {
    display: block;
    margin-bottom: $space-2;
    @include text($fs-body, $lh-body, $fw-regular, $color-text-secondary);

    &:last-child {
      margin-bottom: 0;
    }
  }
}
</style>
