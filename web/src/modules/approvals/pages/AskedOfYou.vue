<script setup lang="ts">
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Icon } from '@/components/ui/icon'
import { toast } from '@/components/app/toast'
import { ApiError } from '@/app/lib/api'
import { useAuthStore } from '@/app/stores/auth'
import { onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { fmtDay } from '@/modules/approvals/pages/ago'
import { approvalsApi, type Delegation } from '@/modules/approvals/pages/approvals'
import { NotSavedYet } from '@/app/lib/held'

/*
 * the delegations asked of the signed-in user (requested, not over): who asks, when, why; Accept or Decline.
 * On Home, the approvals inbox and the delegations page, since being asked needs no delegations permission. Hidden when
 * nothing is asked; `answered` tells the page to read its list again.
 */
const emit = defineEmits<{ answered: [d: Delegation] }>()
const { t, locale } = useI18n()
const auth = useAuthStore()
const rows = ref<Delegation[]>([])
const busy = ref<string | null>(null)
const day = (iso: string) => fmtDay(iso, locale.value)

async function load() {
  try {
    rows.value = (await approvalsApi.mine()).data.filter((d) => d.can_answer)
  } catch {
    rows.value = []
  }
}
onMounted(load)

async function answer(d: Delegation, accept: boolean) {
  busy.value = d.uuid
  try {
    const done = await approvalsApi.answerDelegation(d.uuid, accept)
    toast(t(accept ? 'delegations.asked.accepted' : 'delegations.asked.declined', { from: d.from.name }), '', accept ? 'Check' : 'X')
    rows.value = rows.value.filter((r) => r.uuid !== d.uuid)
    emit('answered', done)
  } catch (e) {
    if (!(e instanceof NotSavedYet)) toast(e instanceof ApiError ? e.message : t('delegations.failed'), { tone: 'danger', icon: 'CircleAlert' })
  } finally {
    busy.value = null
  }
}
</script>

<template>
  <Card v-if="rows.length" class="kpi border-c3/40" data-testid="asked-of-you">
    <div class="p-4">
      <div class="flex items-center gap-2"><Icon name="Forward" :size="16" class="text-c3" /><h3 class="text-sm font-semibold">{{ t('delegations.asked.title') }}</h3><span class="rounded-full bg-c3/15 px-2 text-xs font-medium tnum">{{ rows.length }}</span></div>
      <ul class="mt-2 grid gap-1">
        <li v-for="d in rows" :key="d.uuid" class="flex flex-wrap items-center gap-x-3 gap-y-2 rounded-lg p-2 hover:bg-muted/40">
          <span class="min-w-0 flex-1">
            <span class="block text-sm font-medium">{{ t('delegations.asked.line', { from: d.from.name }) }}</span>
            <span class="block text-xs text-muted-foreground">{{ day(d.starts) }} → {{ day(d.ends) }}<template v-if="d.reason"> · {{ d.reason }}</template><template v-if="d.acting_as"> · {{ t('delegations.asked.actingAs') }}</template></span>
          </span>
          <span class="flex gap-2">
            <Button size="sm" :disabled="busy === d.uuid || !!auth.viewAs" @click="answer(d, true)">{{ t('delegations.asked.accept') }}</Button>
            <Button size="sm" variant="outline" :disabled="busy === d.uuid || !!auth.viewAs" @click="answer(d, false)">{{ t('delegations.asked.decline') }}</Button>
          </span>
        </li>
      </ul>
    </div>
  </Card>
</template>
