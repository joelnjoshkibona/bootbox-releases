<script setup lang="ts">
import type { Change } from '@/app/lib/held'
import { useI18n } from 'vue-i18n'

/** What a request would save (prototype RequestChanges): each field by its name on the form, its value now and the new one; for a new record, its values. */
defineProps<{ changes: Change[]; creates?: boolean; card?: boolean }>()
const { t } = useI18n()
</script>

<template>
  <section :class="card ? 'kpi rounded-xl border bg-card p-4 shadow-sm' : 'rounded-lg border p-3'" data-testid="request-changes">
    <h3 class="text-sm font-semibold">{{ creates ? t('approvals.changes.created') : t('approvals.changes.title') }}</h3>
    <dl class="mt-2 grid gap-2 text-sm">
      <div v-for="(c, i) in changes" :key="i" class="grid grid-cols-[6.5rem_minmax(0,1fr)] gap-x-3">
        <dt class="text-muted-foreground">{{ c.label }}</dt>
        <dd class="min-w-0 break-words">
          <template v-if="!creates"><span class="text-muted-foreground line-through">{{ c.was ?? t('approvals.changes.empty') }}</span><span class="sr-only"> {{ t('approvals.changes.becomes') }} </span><span aria-hidden="true"> → </span></template><span class="font-medium">{{ c.now ?? t('approvals.changes.empty') }}</span>
        </dd>
      </div>
    </dl>
  </section>
</template>
