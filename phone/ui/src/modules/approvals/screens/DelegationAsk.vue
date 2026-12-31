<script setup lang="ts">
import { ApiError } from '@/app/lib/api'
import { fmtDay } from '@/app/lib/format'
import { useMe } from '@/app/lib/session'
import { toast } from '@/components/app/toast'
import { approvalsApi, type Delegation } from '@/modules/approvals/pages/approvals'
import { avatarOf } from '@/components/ui/avatar'
import { ref } from 'vue'
import { useI18n } from 'vue-i18n'
import Av from '@/components/ui/Av.vue'
import Btn from '@/components/ui/Btn.vue'
import Pill from '@/components/ui/Pill.vue'
import { NotSavedYet } from '@/app/lib/held'

/**
 * A delegation asked of the user (prototype DelegAsk), decided on the spot: who asks, from when until when, why; Decline
 * and Accept. On Waiting for you and on Delegations. POST /approval-delegations/{uuid}/accept | decline; the one who
 * asked is told. `answered` gives the delegation as it is now.
 */
const props = defineProps<{ d: Delegation }>()
const emit = defineEmits<{ answered: [d: Delegation] }>()
const { t, locale } = useI18n()
const { auth } = useMe()
const busy = ref(false)
const day = (iso: string) => fmtDay(iso, locale.value)

async function answer(accept: boolean) {
  if (busy.value) return
  busy.value = true
  try {
    const done = await approvalsApi.answerDelegation(props.d.uuid, accept)
    toast(accept ? t('phone.usersAndApprovals.delegations.accepted', { name: props.d.from.name, day: day(props.d.starts) }) : t('phone.usersAndApprovals.delegations.declined', { name: props.d.from.name }), '', accept ? 'Check' : 'X')
    emit('answered', done)
  } catch (e) {
    if (!(e instanceof NotSavedYet)) toast(e instanceof ApiError ? e.message : t('phone.usersAndApprovals.delegations.failed'), { tone: 'danger', icon: 'CircleAlert' })
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <div class="rise rounded-xl border bg-card p-4" data-testid="delegation-asked">
    <div class="flex items-start gap-3">
      <Av :c="avatarOf(d.from)" :size="36" />
      <div class="min-w-0 flex-1">
        <Pill tone="primary">{{ t('phone.usersAndApprovals.delegations.pill') }}</Pill>
        <p class="mt-1.5 text-sm font-semibold leading-snug">{{ t('phone.usersAndApprovals.delegations.asksYou', { name: d.from.name }) }}</p>
        <p class="mt-0.5 text-sm text-muted-foreground">{{ t('phone.usersAndApprovals.delegations.fromTo', { from: day(d.starts), to: day(d.ends) }) }}<template v-if="d.reason"> · “{{ d.reason }}”</template></p>
        <p class="mt-1 text-xs text-muted-foreground">{{ t('phone.usersAndApprovals.delegations.ownName') }}</p>
      </div>
    </div>
    <div class="mt-4 grid grid-cols-2 gap-2">
      <Btn v="outline" size="md" :disabled="busy || !!auth.viewAs" @click="answer(false)">{{ t('phone.waiting.decline') }}</Btn>
      <Btn size="md" :disabled="busy || !!auth.viewAs" @click="answer(true)">{{ t('phone.usersAndApprovals.delegations.accept') }}</Btn>
    </div>
  </div>
</template>
