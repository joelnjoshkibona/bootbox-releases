<script setup lang="ts">
import { KpiTile } from '@/components/app/kpi-tile'
</script>

<template>
  <div class="grid max-w-md grid-cols-2 gap-2">
    <KpiTile label="Sold today" :value="140" icon="ShoppingCart" hint="Since 08:00" />
    <KpiTile label="Permissions" :value="15" unit="/37" icon="KeyRound" />
    <KpiTile label="Average time" :value="735" icon="Clock" hint="Limit 15 min total" :format="(n) => `${Math.floor(Math.round(n) / 60)}m ${String(Math.round(n) % 60).padStart(2, '0')}s`" />
    <KpiTile label="Completed" :value="92.1" suffix="%" icon="CircleCheck" />
    <KpiTile label="Owed to us" :value="123456789012" icon="Wallet" :format="(n) => Math.round(n).toLocaleString()" />
  </div>
</template>
