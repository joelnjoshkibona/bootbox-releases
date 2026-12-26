<script setup lang="ts">
import { defineAsyncComponent, onMounted, shallowRef } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { data, type ParentScope } from '@/app/data'
import { useMe } from '@/app/lib/session'
import { usePagedList } from '@/app/lib/usePagedList'
import type { ChildTabOn } from '@/app/modules'
import { Icon } from '@/components/ui/icon'
import Btn from '@/components/ui/Btn.vue'
import ListState from '@/components/ui/ListState.vue'
import LoadMore from '@/components/ui/LoadMore.vue'
import RowsCard from '@/components/ui/RowsCard.vue'

/*
 * a child module's rows as a tab on its parent's record page, in every data mode: connected through the
 * parent's child routes, on the phone and in sync from the phone's copy by the `via` link. A row opens the child's own
 * record page; Add opens the child's form with the parent set and locked.
 */
const props = defineProps<{ module: string; tab: ChildTabOn; parent: ParentScope }>()
const { t } = useI18n()
const { can } = useMe()
const route = useRoute()
const router = useRouter()
type Row = Record<string, unknown> & { uuid: string }
const L = usePagedList<Row>(props.module, { sort: 'updated_at', order: 'desc', fetcher: (module, query, signal) => data.list<Row>(module, query, signal, props.parent) })
onMounted(() => void L.load())
const name = (r: Row) => String(r[props.tab.labelColumn ?? 'name'] ?? r.uuid)
const open = (r: Row) => void router.push(`/${String(route.params.org)}${props.tab.path}/${r.uuid}`)

const Sheet = shallowRef(defineAsyncComponent(props.tab.sheet))
const adding = shallowRef(false)
</script>

<template>
  <div class="space-y-3" :data-testid="`child-tab-${tab.key}`">
    <ListState :loading="L.loading.value" :failed="L.failed.value" :empty="!L.rows.value.length" empty-icon="ListChecks" :empty-title="t('phone.record.noChildren')" :failed-text="t('phone.common.loadFailed')" @retry="L.refresh">
      <RowsCard>
        <button v-for="r in L.rows.value" :key="r.uuid" type="button" class="press flex w-full items-center gap-3 px-3.5 py-2.5 text-left" @click="open(r)">
          <span class="min-w-0 flex-1 break-words text-sm font-medium">{{ name(r) }}</span>
          <Icon name="ChevronRight" :size="16" class="shrink-0 text-muted-foreground" />
        </button>
      </RowsCard>
      <div class="mt-3"><LoadMore :show="L.hasMore()" :loading="L.loadingMore.value" @more="L.more" /></div>
    </ListState>
    <Btn v-if="can(`${module}.create`)" v="outline" full @click="adding = true"><Icon name="Plus" :size="16" />{{ t('phone.record.add') }}</Btn>
    <component :is="Sheet" :open="adding" :row="null" :parent="parent" @close="adding = false" @changed="L.refresh" />
  </div>
</template>
