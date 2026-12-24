<script setup lang="ts">
import { toast } from '@/components/app/toast'
import { Button } from '@/components/ui/button'
import { Icon } from '@/components/ui/icon'
import { Sheet } from '@/components/ui/sheet'
import { useDraftsClient, type DraftsClient, type DraftSummary } from '@/app/composables/useDraft'
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useDraftTime } from '@/components/app/drafts/time'

// "My drafts" from the user menu: every draft across modules, newest first, with Resume and Delete.
// Resuming is the shell's job (it opens the form): listen to `resume`.
const props = withDefaults(defineProps<{ open?: boolean; organization?: string; client?: DraftsClient }>(), { open: false })
const emit = defineEmits<{ 'update:open': [value: boolean]; resume: [draft: DraftSummary] }>()

const { t } = useI18n()
const { ago } = useDraftTime()
const injected = useDraftsClient()
const client = computed(() => props.client ?? injected)
const drafts = ref<DraftSummary[]>([])
const loading = ref(false)
const failed = ref(false)

const list = computed(() => [...drafts.value].sort((a, b) => Date.parse(b.updated_at) - Date.parse(a.updated_at)))
const title = (d: DraftSummary) => d.title || d.module

async function load() {
  loading.value = true
  failed.value = false
  try {
    drafts.value = await client.value.mine()
  } catch {
    failed.value = true
  } finally {
    loading.value = false
  }
}
watch(
  () => props.open,
  (v) => v && load(),
  { immediate: true },
)

function resume(d: DraftSummary) {
  emit('update:open', false)
  emit('resume', d)
}

async function remove(d: DraftSummary) {
  drafts.value = drafts.value.filter((x) => x.uuid !== d.uuid)
  try {
    await client.value.discard(d.uuid)
    toast(t('drafts.deleted'), title(d), 'Trash2')
  } catch {
    drafts.value = [...drafts.value, d]
    toast(t('drafts.deleteFailed'), { tone: 'danger', icon: 'CircleAlert' })
  }
}
</script>

<template>
  <Sheet :open="open" :title="t('drafts.myDrafts')" @update:open="emit('update:open', $event)">
    <div class="border-b p-4 pr-12">
      <h2 class="font-semibold">{{ t('drafts.myDrafts') }}</h2>
      <p class="text-sm text-muted-foreground">{{ organization ? t('drafts.myDraftsHelpOrg', { org: organization }) : t('drafts.myDraftsHelp') }}</p>
    </div>
    <div class="flex-1 overflow-y-auto p-3">
      <div v-if="loading && !drafts.length" class="grid gap-2"><div v-for="n in 3" :key="n" class="h-[62px] animate-pulse rounded-lg bg-muted/70"></div></div>
      <div v-else-if="failed" class="flex h-40 flex-col items-center justify-center gap-2 text-center">
        <Icon name="WifiOff" :size="24" class="text-muted-foreground/60" />
        <p class="text-sm text-muted-foreground">{{ t('drafts.loadFailed') }}</p>
        <Button size="sm" variant="outline" @click="load"><Icon name="RotateCw" :size="13" />{{ t('drafts.retry') }}</Button>
      </div>
      <ul v-else-if="list.length" class="grid grid-cols-[minmax(0,1fr)] gap-2">
        <li v-for="d in list" :key="d.uuid" class="flex items-center gap-3 rounded-lg border p-3">
          <span class="grid h-9 w-9 shrink-0 place-items-center rounded-md bg-primary/10 text-primary"><Icon :name="d.form_type === 'edit' ? 'FilePen' : 'FilePlus'" :size="16" /></span>
          <div class="min-w-0 flex-1">
            <p class="truncate text-sm font-medium">{{ title(d) }}</p>
            <p class="text-xs text-muted-foreground">{{ d.module }} · {{ d.form_type === 'edit' ? t('drafts.edit') : t('drafts.new') }} · {{ t('drafts.savedAgoLower', { ago: ago(d.updated_at) }) }}</p>
          </div>
          <Button size="sm" variant="outline" class="h-7" @click="resume(d)">{{ t('drafts.resume') }}</Button>
          <Button size="icon-sm" variant="ghost" class="text-destructive" :aria-label="t('drafts.deleteNamed', { title: title(d) })" @click="remove(d)"><Icon name="Trash2" :size="14" /></Button>
        </li>
      </ul>
      <div v-else class="flex h-40 flex-col items-center justify-center gap-1 text-center"><Icon name="FileCheck" :size="24" class="text-muted-foreground/60" /><p class="text-sm text-muted-foreground">{{ t('drafts.none') }}</p></div>
    </div>
  </Sheet>
</template>
