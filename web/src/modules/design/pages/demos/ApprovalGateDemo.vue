<script setup lang="ts">
import { DeliveryChips, NotificationChannels, useApprovalGate, type ApprovalRequest, type Channel, type GateCheck } from '@/components/app/approvals'
import { toast } from '@/components/app/toast'
import { Button } from '@/components/ui/button'
import { Icon } from '@/components/ui/icon'
import { ref } from 'vue'

// Demo backend: Responses.export has an active workflow (prototype rt_exp, Zone manager step).
const check = async (): Promise<GateCheck> => ({
  needed: true,
  preview: { typeName: 'Export responses', icon: 'FileSpreadsheet', effect: 'The export is generated and the requester gets a download link valid for 24 hours.', location: 'Arusha Branch', steps: [{ name: 'Zone manager', users: ['Baraka Mushi'] }] },
})
const send = async (): Promise<ApprovalRequest> => ({ id: 'rq15', number: 'RQ-2026-0015', status: 'submitted', currentStep: 0, steps: [] })
const { gate } = useApprovalGate({ check, send })
const exportNow = () => gate('Responses.export', { type: 'form', id: 'f1', label: 'Customer Service Assessment Q4', meta: 'Excel · 142 rows' }, () => toast('Export started', '', 'FileSpreadsheet'))

const channels = ref<Channel[]>(['in_app', 'email'])
const stepChannels = ref<Channel[]>(['in_app', 'email', 'sms'])
const required = ref(true)
</script>

<template>
  <div class="grid gap-4">
    <div class="flex flex-wrap items-center gap-2"><Button variant="outline" @click="exportNow"><Icon name="Download" :size="14" />Export</Button><span class="text-xs text-muted-foreground">An active workflow turns the action into “This needs approval”.</span></div>
    <div class="grid gap-3 rounded-lg border p-3">
      <div><h3 class="text-sm font-semibold">Notifications</h3><p class="text-xs text-muted-foreground">Default channels for every step. A step can override them below. Emails link to the request; approvers sign in to decide.</p></div>
      <NotificationChannels v-model:channels="channels" label="Default channels" />
      <div class="grid gap-2 rounded-md border border-dashed p-2.5"><NotificationChannels v-model:channels="stepChannels" v-model:required="required" size="sm" show-required label="Step 1 channels" /></div>
    </div>
    <DeliveryChips :items="[{ channel: 'in_app', status: 'sent' }, { channel: 'email', status: 'sent' }, { channel: 'sms', status: 'skipped', why: 'turned off by them' }, { channel: 'push', status: 'held', why: 'quiet hours, sends at 07:00' }]" />
  </div>
</template>
