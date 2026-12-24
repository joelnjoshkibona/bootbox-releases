<script setup lang="ts">
import { Button } from '@/components/ui/button'
import { Icon } from '@/components/ui/icon'
import { Sheet } from '@/components/ui/sheet'
import { Tooltip } from '@/components/ui/tooltip'
import { ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { fetchHelpList, type HelpSummary } from './help'

/*
 * "How do I…": the top-bar button on every screen. It opens a sheet listing the articles whose `screens:` include
 * this screen (`route`, the route's name), and a link to all of Help and guides. The list is asked for when the sheet
 * opens, in the user's language. `fetchList` stands in for GET /help where there is no API (the Design page's demo).
 */
const props = defineProps<{ route: string; lang: string; fetchList?: typeof fetchHelpList }>()
const emit = defineEmits<{ open: [id: string]; all: [] }>()
const { t } = useI18n()

const open = ref(false)
const list = ref<HelpSummary[] | null>(null)
const failed = ref(false)
let ctrl: AbortController | null = null

async function load() {
  ctrl?.abort()
  const c = (ctrl = new AbortController())
  failed.value = false
  try {
    const rows = await (props.fetchList ?? fetchHelpList)(props.lang, { screen: props.route, signal: c.signal })
    if (!c.signal.aborted) list.value = rows
  } catch {
    if (!c.signal.aborted) failed.value = true
  }
}
watch(open, (v) => v && void load())
watch(() => [props.route, props.lang], () => {
  list.value = null
  if (open.value) void load()
})

function pick(id: string) {
  open.value = false
  emit('open', id)
}
function all() {
  open.value = false
  emit('all')
}
</script>

<template>
  <Tooltip :content="t('help.howDoI')" side="bottom">
    <Button variant="ghost" size="icon" :aria-label="t('help.howDoIAria')" data-testid="how-do-i-button" @click="open = true"><Icon name="CircleHelp" /></Button>
  </Tooltip>
  <Sheet :open="open" :title="t('help.howDoI')" :description="t('help.forThisScreen')" @update:open="open = $event">
    <div class="flex h-full min-h-0 flex-col" data-testid="how-do-i">
      <div class="border-b p-4 pr-12">
        <h2 class="font-semibold">{{ t('help.howDoI') }}</h2>
        <p class="text-sm text-muted-foreground">{{ t('help.forThisScreen') }}</p>
      </div>
      <div class="min-h-0 flex-1 overflow-y-auto p-3">
        <p v-if="failed" class="p-3 text-sm text-destructive">{{ t('help.loadFailed') }}</p>
        <p v-else-if="list === null" class="p-3 text-sm text-muted-foreground" role="status">{{ t('help.loading') }}</p>
        <p v-else-if="!list.length" class="p-3 text-sm text-muted-foreground">{{ t('help.noneHere') }}</p>
        <button v-for="a in list ?? []" :key="a.id" type="button" class="flex w-full items-start gap-3 rounded-lg px-3 py-2.5 text-left hover:bg-accent" :data-help-row="a.id" @click="pick(a.id)">
          <Icon name="BookOpen" :size="15" class="mt-1 shrink-0 text-primary" />
          <span class="min-w-0"><span class="block text-sm font-medium">{{ a.title }}</span><span class="line-clamp-2 block text-xs text-muted-foreground">{{ a.summary }}</span></span>
        </button>
      </div>
      <div class="border-t p-3"><Button variant="outline" class="w-full" @click="all"><Icon name="LifeBuoy" :size="15" />{{ t('help.all') }}</Button></div>
    </div>
  </Sheet>
</template>
