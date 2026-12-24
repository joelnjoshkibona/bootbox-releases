<script setup lang="ts">
import { SidebarItem } from '@/components/app/sidebar'
</script>

<template>
  <div class="w-60 rounded-xl border bg-background p-2">
    <SidebarItem class="w-full" icon="ClipboardList" label="Forms" active :count="8" />
    <SidebarItem class="w-full" variant="dropdown" icon="ShieldCheck" label="Users and access" expanded />
    <div class="ml-[18px] border-l pl-2">
      <SidebarItem variant="sub" icon="Users" label="Users" />
      <SidebarItem variant="sub" icon="Shield" label="Roles" />
    </div>
    <SidebarItem class="w-full" variant="push" icon="Server" label="System" />
  </div>
</template>
