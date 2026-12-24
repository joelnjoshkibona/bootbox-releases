<script setup lang="ts">
import { ApprovalSteps, type ApprovalRequest } from '@/components/app/approvals'

const h = (n: number) => Date.now() - n * 3600e3
// Prototype REQS[0] (RQ-2026-0014), as the request view endpoint returns it: steps resolved on the server.
const req: ApprovalRequest = {
  id: 'rq14',
  number: 'RQ-2026-0014',
  status: 'in_review',
  currentStep: 1,
  typeName: 'Publish a form',
  subjectLabel: 'Branch Opening Checklist: Arusha',
  steps: [
    { name: 'Location head', rule: 'Any 1: Branch supervisor or Zone manager at Arusha Branch or above', state: 'done', need: 1, got: 1, users: [], decisions: [{ by: 'Hamisi Swai', decision: 'approved', comment: 'Went through it with the team. Good to go.', at: h(2) }] },
    {
      name: 'Admin sign-off',
      rule: 'Any 1: Admin (main role) or Owner (main role)',
      state: 'current',
      need: 1,
      got: 0,
      users: [
        { id: 'amina', name: 'Amina Juma', why: 'Owner (main role)' },
        { id: 'neema', name: 'Neema Kimaro', why: 'Admin (main role)' },
      ],
      decisions: [],
    },
  ],
}
</script>

<template>
  <div class="grid gap-4"><ApprovalSteps :request="req" compact /><ApprovalSteps :request="req" /></div>
</template>
