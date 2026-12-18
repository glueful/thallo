<script setup lang="ts">
// On every page while the live theme cannot bring a block, for whoever can solve it: no close button,
// gone once it is solved. The request is refused to anyone else, so they never see it.
import { computed, watch } from 'vue'
import { useRoute } from 'vue-router'
import { useThemeBlockWarning } from '@/queries/blockTypes'

const route = useRoute()
const warning = useThemeBlockWarning()
const conflicts = computed(() => warning.data.value ?? [])

// Solving it happens on another page: while it shows, look again on each page change. With nothing to warn
// of, at most once a minute, so that every page of every site does not pay for a request.
let asked = Date.now()
watch(
  () => route.path,
  () => {
    if (warning.data.value === null) return
    if (conflicts.value.length === 0 && Date.now() - asked < 60_000) return
    asked = Date.now()
    void warning.refetch()
  },
)
</script>

<template>
  <div
    v-if="conflicts.length > 0"
    class="flex flex-wrap items-start gap-3 border-b border-default bg-warning/10 px-4 py-3 text-sm"
    role="alert"
    data-test="theme-block-warning"
  >
    <UIcon name="i-lucide-triangle-alert" class="mt-0.5 size-5 shrink-0 text-warning" />
    <div class="min-w-0 flex-1 space-y-1">
      <p class="font-medium">The live theme cannot bring every one of its blocks.</p>
      <p v-for="(c, i) in conflicts" :key="`${c.block}:${i}`" data-test="theme-block-conflict">
        <template v-if="c.site === false">{{ c.with }}: {{ c.why }} {{ c.solve }}</template>
        <template v-else>
          Its block “{{ c.block }}” clashes with {{ c.with }}. {{ c.why }} {{ c.solve }}
        </template>
      </p>
    </div>
    <div class="flex shrink-0 gap-2">
      <UButton
        size="sm"
        color="neutral"
        variant="outline"
        to="/settings/block-types"
        label="Block types"
      />
      <UButton size="sm" color="neutral" variant="outline" to="/appearance" label="Appearance" />
    </div>
  </div>
</template>
