<script setup lang="ts">
import { Button } from '@/components/ui/button'
import { DropdownMenu, type MenuItem } from '@/components/ui/dropdown-menu'
import { Icon } from '@/components/ui/icon'
import { Input } from '@/components/ui/input'
import { Switch } from '@/components/ui/switch'
import { ref } from 'vue'
import { useI18n } from 'vue-i18n'
import type { ReportView } from '@/modules/reports/pages/report'

/*
 * The panel's Saved views part: what to do with a changed view (save it, when it is the user's own, or undo), every view
 * the user can open, what can be done to their own (rename, share, open the report with it, delete), and saving what is on
 * the screen as a new one. Someone else's view is never changed here: it can only be undone or saved under a new name.
 */
export interface ViewMeta { name: string; shared: boolean; is_default: boolean }
const props = defineProps<{ views: ReportView[]; current: ReportView | null; changed: boolean; saving: boolean; /** Saves; the answer is '' or why not. */ save: (meta: ViewMeta, onto: ReportView | null, keepState?: boolean) => Promise<string> }>()
const emit = defineEmits<{ pick: [view: ReportView | null]; undo: []; remove: [view: ReportView] }>()
const { t } = useI18n()

const metaOf = (v: ReportView): ViewMeta => ({ name: v.name, shared: v.shared, is_default: v.is_default })
const menu = (v: ReportView): MenuItem[] => [
  { id: 'first', label: t(v.is_default ? 'reports.views.notFirst' : 'reports.views.first'), icon: 'Star' },
  { id: 'rename', label: t('reports.views.rename'), icon: 'Pencil' },
  { id: 'share', label: t(v.shared ? 'reports.views.unshare' : 'reports.views.everyone'), icon: v.shared ? 'Lock' : 'Users' },
  { separator: true },
  { id: 'delete', label: t('reports.views.delete'), icon: 'Trash2', destructive: true },
]
const renaming = ref('')
const newName = ref('')
const renameError = ref('')
function onMenu(v: ReportView, it: MenuItem) {
  if (it.id === 'first') void props.save({ ...metaOf(v), is_default: !v.is_default }, v, true)
  else if (it.id === 'share') void props.save({ ...metaOf(v), shared: !v.shared }, v, true)
  else if (it.id === 'delete') emit('remove', v)
  else if (it.id === 'rename') {
    renaming.value = v.uuid
    newName.value = v.name
    renameError.value = ''
  }
}
async function rename(v: ReportView) {
  const name = newName.value.trim()
  if (name && name !== v.name) {
    renameError.value = await props.save({ ...metaOf(v), name }, v, true)
    if (renameError.value) return
  }
  renaming.value = ''
}

const name = ref('')
const shared = ref(false)
const first = ref(false)
const error = ref('')
async function saveNew() {
  if (!name.value.trim()) return
  error.value = await props.save({ name: name.value.trim(), shared: shared.value, is_default: first.value }, null)
  if (error.value) return
  name.value = ''
  shared.value = false
  first.value = false
}
const about = (v: ReportView) => [t(v.shared ? 'reports.views.everyoneSees' : 'reports.views.justMe'), v.mine ? '' : v.owner].filter(Boolean).join(' · ')
</script>

<template>
  <div class="grid content-start gap-4" data-testid="views-settings">
    <div v-if="changed" class="grid gap-2 rounded-lg border bg-muted/40 p-3">
      <p>{{ current ? t('reports.views.youChanged', { name: current.name }) : t('reports.views.youChangedReport') }}<template v-if="current && !current.mine"> {{ t('reports.views.notYours', { owner: current.owner ?? '' }) }}</template></p>
      <div class="flex flex-wrap gap-2">
        <Button v-if="current?.mine" size="sm" :disabled="saving" data-testid="view-keep" @click="save(metaOf(current), current)">{{ t('reports.views.saveChanges') }}</Button>
        <Button size="sm" variant="ghost" data-testid="view-undo" @click="emit('undo')">{{ t('reports.views.undo') }}</Button>
      </div>
    </div>
    <ul class="grid gap-1.5" data-testid="views-list">
      <li :class="['rounded-lg border', !current && 'border-primary bg-primary/5']"><button type="button" class="w-full px-3 py-2 text-left font-medium" :aria-pressed="!current" @click="emit('pick', null)">{{ t('reports.views.reportDefault') }}</button></li>
      <li v-for="v in views" :key="v.uuid" :class="['flex min-w-0 items-center gap-1 rounded-lg border pr-1', current?.uuid === v.uuid && 'border-primary bg-primary/5']">
        <form v-if="renaming === v.uuid" class="grid min-w-0 flex-1 gap-1 p-1.5" @submit.prevent="rename(v)">
          <div class="flex gap-1"><Input v-model="newName" maxlength="80" class="h-8" :aria-label="t('reports.views.newName')" :aria-invalid="!!renameError" /><Button size="sm" type="submit" :disabled="saving">{{ t('reports.views.update') }}</Button></div>
          <p v-if="renameError" class="text-destructive" role="alert">{{ renameError }}</p>
        </form>
        <template v-else>
          <button type="button" class="min-w-0 flex-1 px-3 py-2 text-left" :aria-pressed="current?.uuid === v.uuid" @click="emit('pick', v)">
            <span class="flex items-center gap-1.5 font-medium"><span class="min-w-0 break-words">{{ v.name }}</span><Icon v-if="v.is_default" name="Star" :size="12" class="shrink-0 text-primary" :aria-label="t('reports.views.opensWithIt')" /></span>
            <span class="block text-xs text-muted-foreground">{{ about(v) }}</span>
          </button>
          <DropdownMenu v-if="v.mine" :items="menu(v)" @select="(it) => onMenu(v, it)">
            <template #trigger><Button variant="ghost" size="icon-sm" :aria-label="t('reports.views.moreFor', { name: v.name })"><Icon name="Ellipsis" :size="15" /></Button></template>
          </DropdownMenu>
        </template>
      </li>
    </ul>
    <form class="grid gap-2 border-t pt-4" @submit.prevent="saveNew">
      <div><p class="font-medium">{{ t('reports.views.saveTitle') }}</p><p class="text-xs text-muted-foreground">{{ t('reports.views.saveText') }}</p></div>
      <Input v-model="name" maxlength="80" :placeholder="t('reports.views.namePlaceholder')" :aria-label="t('reports.views.name')" :aria-invalid="!!error" />
      <p v-if="error" class="text-destructive" role="alert">{{ error }}</p>
      <label class="flex items-center justify-between gap-3"><span>{{ t('reports.views.everyone') }}</span><Switch v-model="shared" :aria-label="t('reports.views.everyone')" /></label>
      <label class="flex items-center justify-between gap-3"><span>{{ t('reports.views.first') }}</span><Switch v-model="first" :aria-label="t('reports.views.first')" /></label>
      <Button type="submit" size="sm" class="justify-self-start" :disabled="!name.trim() || saving" data-testid="save-view"><Icon :name="saving ? 'LoaderCircle' : 'Bookmark'" :size="15" :class="saving && 'animate-spin'" />{{ t('reports.views.save') }}</Button>
    </form>
  </div>
</template>
