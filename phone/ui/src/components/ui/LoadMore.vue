<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

/**
 * The end of a list that keeps going: when it comes within reach of the screen the next page loads by itself, and
 * again after each page while it is still in reach (a short page leaves it on screen). The button is there for when
 * that cannot happen (a failed page, or no IntersectionObserver).
 *
 * One element is watched for the life of the list: swapping it (a placeholder while loading, then the button) used to
 * leave the observer on the old one, so nothing loaded by itself.
 */
/** `auto: false` after a page failed: the button retries, so a failing page is not asked for again and again. */
const props = withDefaults(defineProps<{ show: boolean; loading: boolean; auto?: boolean }>(), { auto: true })
const emit = defineEmits<{ more: [] }>()
const { t } = useI18n()
const el = ref<HTMLElement | null>(null)
const near = ref(false)
let io: IntersectionObserver | null = null

function ask() {
  if (near.value && props.auto && props.show && !props.loading) emit('more')
}

onMounted(() => {
  if (typeof IntersectionObserver === 'undefined' || !el.value) return
  io = new IntersectionObserver((entries) => {
    near.value = entries.some((e) => e.isIntersecting)
    ask()
  }, { rootMargin: '400px' })
  io.observe(el.value)
})
onBeforeUnmount(() => io?.disconnect())

// a page arrived and the end is still in reach, or the list grew more pages: keep going
watch(() => [props.loading, props.show, props.auto], () => queueMicrotask(ask))
</script>

<template>
  <div ref="el" data-testid="load-more">
    <button v-if="show" type="button" class="press h-9 w-full rounded-md border bg-card text-sm font-semibold" :disabled="loading" @click="emit('more')">
      {{ loading ? t('phone.common.loading') : t('phone.common.showMore') }}
    </button>
  </div>
</template>
